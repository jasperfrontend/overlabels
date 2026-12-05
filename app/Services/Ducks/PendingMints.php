<?php

namespace App\Services\Ducks;

use App\Models\DuckDesign;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The website half of a mint (Part D, E1): picking a number, then "Mint it",
 * which holds that number for an hour as a pending mint until the extension
 * turns it into a real mint with Bits.
 *
 * Picks, counted here so a reload changes nothing: checking a number that is
 * not available costs nothing; choosing an available number costs nothing;
 * passing on a chosen number for another costs one of PICKS. Passing on the
 * last one draws a random free number, which is then the number. "Mint it"
 * with no number chosen also draws one. A new pending mint starts the picks
 * over.
 *
 * One open pending mint per viewer: a new one replaces it and frees its
 * number. An expired one frees its number by itself and the design stays
 * saved. DAILY_LIMIT caps how many a viewer can open in a day, so holding
 * numbers cannot become a way to fence them off.
 */
final class PendingMints
{
    public const int PICKS = 3;

    public const int HOLD_MINUTES = 60;

    public const int DAILY_LIMIT = 5;

    /**
     * @return array{number: ?int, random: bool, picks_left: int}
     */
    public static function picks(User $viewer): array
    {
        $row = DB::table('duck_number_picks')->where('user_id', $viewer->id)->first();

        return [
            'number' => $row?->number !== null ? (int) $row->number : null,
            'random' => (bool) ($row->random ?? false),
            'picks_left' => self::PICKS - (int) ($row->passes ?? 0),
        ];
    }

    /**
     * Choose a number for the next mint.
     *
     * @return array{number: ?int, random: bool, picks_left: int}
     *
     * @throws ValidationException when the number is not available, or the picks are used up
     */
    public static function pick(User $viewer, int $number): array
    {
        return DB::transaction(function () use ($viewer, $number) {
            $row = DB::table('duck_number_picks')->where('user_id', $viewer->id)->lockForUpdate()->first();
            $passes = (int) ($row->passes ?? 0);
            $current = $row?->number !== null ? (int) $row->number : null;

            if ($row !== null && $row->random) {
                throw ValidationException::withMessages(['number' => 'Your picks are used up, so your number was drawn for you.']);
            }

            if ($current === $number) {
                return self::picks($viewer);
            }

            if (! DuckNumbers::availableFor($number, $viewer)) {
                throw ValidationException::withMessages(['number' => 'Number '.number_format($number).' is not available.']);
            }

            $random = false;

            if ($current !== null && DuckNumbers::availableFor($current, $viewer)) {
                $passes++;

                if ($passes >= self::PICKS) {
                    $number = DuckNumbers::randomFor($viewer);
                    $random = true;
                }
            }

            DB::table('duck_number_picks')->upsert(
                [['user_id' => $viewer->id, 'passes' => $passes, 'number' => $number, 'random' => $random, 'updated_at' => now()]],
                ['user_id'],
                ['passes', 'number', 'random', 'updated_at'],
            );

            return self::picks($viewer);
        });
    }

    /**
     * The viewer's open, unexpired pending mint, or null.
     *
     * @return array{design_id: string, number: int, sheen: ?string, outline_color: ?string, expires_at: Carbon}|null
     */
    public static function openFor(User $viewer): ?array
    {
        $row = DB::table('pending_mints')
            ->join('duck_designs', 'duck_designs.id', '=', 'pending_mints.duck_design_id')
            ->where('pending_mints.user_id', $viewer->id)
            ->whereNull('pending_mints.closed_at')
            ->where('pending_mints.expires_at', '>', now())
            ->first(['duck_designs.public_id', 'pending_mints.number', 'pending_mints.sheen', 'pending_mints.outline_color', 'pending_mints.expires_at']);

        return $row === null ? null : [
            'design_id' => $row->public_id,
            'number' => (int) $row->number,
            'sheen' => $row->sheen,
            'outline_color' => $row->outline_color,
            'expires_at' => Carbon::parse($row->expires_at),
        ];
    }

    /** How many more pending mints the viewer can open today. */
    public static function leftToday(User $viewer): int
    {
        $opened = DB::table('pending_mints')
            ->where('user_id', $viewer->id)
            ->where('created_at', '>', now()->subDay())
            ->count();

        return max(0, self::DAILY_LIMIT - $opened);
    }

    /**
     * "Mint it": hold the chosen number (or a drawn one) for this design.
     *
     * @return array{design_id: string, number: int, expires_at: Carbon}
     *
     * @throws ValidationException
     */
    public static function open(User $viewer, DuckDesign $design, ?string $sheen = null, ?string $outlineColor = null): array
    {
        // What the duck will wear (Part D, E6): a sheen from the viewer's
        // closet and any border colour, held with the number until the mint.
        $sheen ??= DuckSheens::DEFAULT;
        $outlineColor = strtolower($outlineColor ?? DuckSheens::DEFAULT_COLOR);
        if (! in_array($sheen, DuckSheens::closetFor($viewer), true)) {
            throw ValidationException::withMessages(['sheen' => 'That sheen is not in your closet.']);
        }
        if (! DuckSheens::isColor($outlineColor)) {
            throw ValidationException::withMessages(['outline_color' => 'Pick a border colour.']);
        }

        if ($design->user_id !== $viewer->id) {
            throw ValidationException::withMessages(['design' => 'That is not one of your ducks.']);
        }

        if ($design->number !== null) {
            throw ValidationException::withMessages(['design' => 'This duck is already minted. Change it and save it to mint a new duck.']);
        }

        // Outside the transaction, so dropping the lost pick survives the refusal.
        $picked = self::picks($viewer)['number'];
        if ($picked !== null && ! DuckNumbers::availableFor($picked, $viewer)) {
            DB::table('duck_number_picks')->where('user_id', $viewer->id)->update(['number' => null, 'random' => false]);
            throw ValidationException::withMessages(['number' => 'Number '.number_format($picked).' was just taken. Pick another one.']);
        }

        try {
            return DB::transaction(function () use ($viewer, $design, $sheen, $outlineColor) {
                // One open hold per viewer, and the limit counted, under one lock.
                DB::table('users')->where('id', $viewer->id)->lockForUpdate()->first();

                if (self::leftToday($viewer) === 0) {
                    throw ValidationException::withMessages(['design' => 'That is as many ducks as you can get ready to mint in one day. Try again tomorrow.']);
                }

                $picked = self::picks($viewer)['number'];

                if ($picked !== null && ! DuckNumbers::availableFor($picked, $viewer)) {
                    throw ValidationException::withMessages(['number' => 'Number '.number_format($picked).' was just taken. Pick another one.']);
                }

                $number = $picked ?? DuckNumbers::randomFor($viewer);

                // Replaced, or expired: either way the number goes back.
                DB::table('pending_mints')
                    ->whereNull('closed_at')
                    ->where(fn ($query) => $query
                        ->where('user_id', $viewer->id)
                        ->orWhere(fn ($query) => $query->where('number', $number)->where('expires_at', '<=', now())))
                    ->update(['closed_at' => now()]);

                $expires = now()->addMinutes(self::HOLD_MINUTES);
                DB::table('pending_mints')->insert([
                    'user_id' => $viewer->id,
                    'duck_design_id' => $design->id,
                    'number' => $number,
                    'sheen' => $sheen,
                    'outline_color' => $outlineColor,
                    'expires_at' => $expires,
                    'created_at' => now(),
                ]);

                DB::table('duck_number_picks')->where('user_id', $viewer->id)->delete();

                return ['design_id' => $design->public_id, 'number' => $number, 'expires_at' => $expires];
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['number' => 'That number was just taken. Pick another one.']);
        }
    }
}
