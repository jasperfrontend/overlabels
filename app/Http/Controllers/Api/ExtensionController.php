<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\DuckDesign;
use App\Models\User;
use App\Services\Ducks\Extension\ExtensionJwt;
use App\Services\Ducks\Extension\ExtensionMints;
use App\Services\Ducks\PendingMints;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The Overlabels extension's backend (Part D, E2). Every request carries the
 * panel's Twitch-signed token as a Bearer token; anything else is a 401.
 *
 * Answers are data, never markup: the panel draws everything itself, so new
 * prices and products that fit its screens need no new extension version.
 *
 * A viewer is known only by the Twitch id they chose to share with the
 * extension. Until they share it the panel can only ask them to.
 */
class ExtensionController extends Controller
{
    /** What is waiting for this viewer, and what is for sale. */
    public function state(Request $request): JsonResponse
    {
        $claims = $this->claims($request);
        if ($claims === null) {
            return response()->json(['error' => 'unauthorized'], 401);
        }

        $base = [
            'designer_url' => route('ducks.designer'),
            'products' => [[
                'kind' => 'mint',
                'sku' => (string) config('services.twitch_extension.mint_sku'),
                'bits' => (int) config('services.twitch_extension.mint_bits'),
            ]],
        ];

        $twitchId = (string) ($claims['user_id'] ?? '');
        if ($twitchId === '') {
            return response()->json([...$base, 'identity' => false, 'pending' => null, 'ducks' => []]);
        }

        $user = User::where('twitch_id', $twitchId)->first();
        $pending = $user === null ? null : PendingMints::openFor($user);
        $pendingDesign = $pending === null ? null : DuckDesign::where('public_id', $pending['design_id'])->value('design');

        return response()->json([
            ...$base,
            'identity' => true,
            'pending' => $pending === null ? null : [
                'number' => $pending['number'],
                'design' => $pendingDesign,
                'expires_at' => $pending['expires_at']->toIso8601String(),
            ],
            'ducks' => $user === null ? [] : $user->duckDesigns()
                ->whereNotNull('number')
                ->orderBy('minted_at')
                ->get(['number', 'design', 'id'])
                ->map(fn (DuckDesign $duck) => [
                    'number' => $duck->number,
                    'design' => $duck->design,
                    'swimming' => $duck->id === $user->active_duck_design_id,
                    'card_url' => route('ducks.minted.show', $duck->number),
                ])->values(),
        ]);
    }

    /** Fulfil a mint from the Bits receipt the panel was handed by Twitch. */
    public function mint(Request $request): JsonResponse
    {
        $claims = $this->claims($request);
        if ($claims === null) {
            return response()->json(['error' => 'unauthorized'], 401);
        }

        $result = ExtensionMints::fulfil($claims, $request->string('receipt')->toString() ?: null);

        return response()->json($result, $result['outcome'] === 'minted' ? 200 : 409);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function claims(Request $request): ?array
    {
        $claims = ExtensionJwt::verify($request->bearerToken());

        // A token only an extension frontend holds: a viewer, moderator or broadcaster role.
        return $claims !== null && in_array($claims['role'] ?? null, ['viewer', 'moderator', 'broadcaster'], true) ? $claims : null;
    }
}
