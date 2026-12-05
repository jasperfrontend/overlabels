<?php

namespace App\Services\Ducks\Extension;

use App\Models\DuckDesign;
use App\Models\User;
use App\Services\Ducks\DuckNumbers;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Turns a verified Bits receipt into a minted duck (Part D, E2).
 *
 * - The receipt must be Twitch's (`ExtensionJwt`), for the mint product, and
 *   bought by the viewer whose token sent it.
 * - Idempotent on the transaction id: a receipt sent twice mints once and
 *   answers the same both times.
 * - Bits spent are never kept without a duck when there is a duck to give:
 *   a hold that expired between the panel's offer and the purchase still
 *   mints, on its number if nobody took it meanwhile, else on a drawn one.
 *   Only when there is truly nothing to mint (no pending mint, the design
 *   gone) is the transaction stored as `unfulfilled` and logged loudly.
 */
final class ExtensionMints
{
    public const string TOPIC = 'bits_transaction_receipt';

    /**
     * @param  array<string, mixed>  $viewer  verified extension token claims
     * @return array{outcome: string, number: ?int, design_id: ?string}
     *
     * @throws ValidationException for a receipt that is not a valid mint purchase by this viewer
     */
    public static function fulfil(array $viewer, ?string $receiptJwt): array
    {
        $receipt = ExtensionJwt::verify($receiptJwt);
        $data = is_array($receipt['data'] ?? null) ? $receipt['data'] : [];
        // The docs show the product's fields beside the receipt's, not its
        // exact nesting: read it nested first, flat second.
        $product = is_array($data['product'] ?? null) ? $data['product'] : $data;
        $transactionId = (string) ($data['transactionId'] ?? '');
        $twitchUserId = (string) ($viewer['user_id'] ?? '');
        $sku = (string) ($product['sku'] ?? '');
        $bits = isset($product['cost']['amount']) ? (int) $product['cost']['amount'] : null;
        $inDevelopment = filter_var($product['inDevelopment'] ?? false, FILTER_VALIDATE_BOOLEAN);

        $problem = match (true) {
            $receipt === null => 'The receipt is not one Twitch signed.',
            ($receipt['topic'] ?? null) !== self::TOPIC => 'That is not a Bits receipt.',
            $transactionId === '' => 'The receipt has no transaction.',
            $twitchUserId === '' || (string) ($data['userId'] ?? '') !== $twitchUserId => 'The receipt belongs to someone else.',
            $sku !== config('services.twitch_extension.mint_sku') => 'That is not the mint product.',
            $bits !== null && $bits !== (int) config('services.twitch_extension.mint_bits') => 'That is not the mint price.',
            $inDevelopment && ! config('services.twitch_extension.allow_in_development') => 'A test purchase cannot mint a duck here.',
            default => null,
        };

        if ($problem !== null) {
            throw ValidationException::withMessages(['receipt' => $problem]);
        }

        $fresh = null;
        $answer = DB::transaction(function () use ($viewer, $transactionId, $twitchUserId, $sku, $bits, $inDevelopment, &$fresh) {
            // The viewer's row first: two copies of one receipt arriving at
            // once queue here, and the second then finds the first's row.
            $user = User::where('twitch_id', $twitchUserId)->lockForUpdate()->first();

            $done = DB::table('extension_transactions')->where('transaction_id', $transactionId)->first();
            if ($done !== null) {
                return self::answer($done->outcome, $done->number, $done->duck_design_id);
            }

            // The viewer's latest hold, closed or not: a hold that expired can
            // have been closed by someone else claiming its number, and the
            // Bits are spent all the same. A hold the viewer replaced is never
            // the latest, and one already minted fails the number check below.
            $pending = $user === null ? null : DB::table('pending_mints')
                ->where('user_id', $user->id)
                ->orderByDesc('id')
                ->first();
            $design = $pending === null ? null : DuckDesign::find($pending->duck_design_id);

            $row = [
                'transaction_id' => $transactionId,
                'user_id' => $user?->id,
                'twitch_user_id' => $twitchUserId,
                'channel_id' => isset($viewer['channel_id']) ? (string) $viewer['channel_id'] : null,
                'sku' => $sku,
                'bits' => $bits,
                'in_development' => $inDevelopment,
                'created_at' => now(),
            ];

            if ($user === null || $design === null || $design->number !== null) {
                DB::table('extension_transactions')->insert([...$row, 'outcome' => 'unfulfilled']);
                Log::error('Bits spent on a duck mint with nothing to mint', ['transaction_id' => $transactionId, 'user_id' => $user?->id]);

                return self::answer('unfulfilled', null, null);
            }

            $number = DuckNumbers::availableFor((int) $pending->number, $user) ? (int) $pending->number : DuckNumbers::randomFor($user);

            // What the duck wears, as picked with "Mint it"; a hold from before sheens has none.
            $design->markMinted($number, $pending->sheen ?? null, $pending->outline_color ?? null);
            $user->forceFill(['active_duck_design_id' => $design->id])->save();
            DB::table('pending_mints')->where('id', $pending->id)->update(['closed_at' => now()]);
            DB::table('extension_transactions')->insert([...$row, 'duck_design_id' => $design->id, 'number' => $number, 'outcome' => 'minted']);
            $fresh = ['user' => $user, 'number' => $number, 'channel_id' => $row['channel_id']];

            return self::answer('minted', $number, $design->id);
        });

        // After the commit, and only for this receipt's own mint: a replayed
        // receipt answers the same but announces nothing a second time.
        if ($fresh !== null) {
            MintAnnouncement::send($fresh['channel_id'], $fresh['user'], $fresh['number'], (int) ($bits ?? config('services.twitch_extension.mint_bits')));
        }

        return $answer;
    }

    /**
     * @return array{outcome: string, number: ?int, design_id: ?string}
     */
    private static function answer(string $outcome, mixed $number, mixed $designId): array
    {
        return [
            'outcome' => $outcome,
            'number' => $number === null ? null : (int) $number,
            'design_id' => $designId === null ? null : DuckDesign::whereKey($designId)->value('public_id'),
        ];
    }
}
