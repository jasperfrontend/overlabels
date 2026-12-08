<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\DuckDesign;
use App\Models\User;
use App\Services\Ducks\DuckDesigns;
use App\Services\Ducks\Extension\ExtensionJwt;
use App\Services\Ducks\Extension\ExtensionMints;
use App\Services\Ducks\Extension\ExtensionViewers;
use App\Services\Ducks\PendingMints;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The Overlabels extension's backend (Part D, E2; the duck life inside the
 * panel since XP2, docs/private/duck-extension-panel-milestones.md). Every
 * request carries the panel's Twitch-signed token as a Bearer token; anything
 * else is a 401.
 *
 * Answers are data, never markup: the panel draws everything itself. Every
 * write answers with the whole panel state, the same shape GET /state sends,
 * so the panel has one shape to draw from.
 *
 * A viewer is known only by the Twitch id they chose to share with the
 * extension. Until they share it the panel can look, never write.
 */
class ExtensionController extends Controller
{
    public function __construct(private readonly ExtensionViewers $viewers) {}

    /** What is waiting for this viewer, what they saved, and what is for sale. */
    public function state(Request $request): JsonResponse
    {
        $claims = $this->claims($request);

        return response()->json($this->payload($claims, $this->viewers->find($claims)));
    }

    /** Save a new design, as the Duck Designer's Save does. */
    public function storeDesign(Request $request): JsonResponse
    {
        [$claims, $user] = $this->writer($request);
        DuckDesigns::save($user, $request->input('design'));

        return response()->json($this->payload($claims, $user->refresh()), 201);
    }

    public function destroyDesign(Request $request, string $publicId): JsonResponse
    {
        [$claims, $user] = $this->writer($request);
        DuckDesigns::delete($user, $publicId);

        return response()->json($this->payload($claims, $user->refresh()));
    }

    /** Make one of the viewer's own designs the one that swims, or none. */
    public function activate(Request $request): JsonResponse
    {
        [$claims, $user] = $this->writer($request);
        $publicId = $request->input('id');
        DuckDesigns::activate($user, $publicId === null ? null : (string) $publicId);

        return response()->json($this->payload($claims, $user->refresh()));
    }

    /** Fulfil a mint from the Bits receipt the panel was handed by Twitch. */
    public function mint(Request $request): JsonResponse
    {
        $result = ExtensionMints::fulfil($this->claims($request), $request->string('receipt')->toString() ?: null);

        return response()->json($result, $result['outcome'] === 'minted' ? 200 : 409);
    }

    /**
     * @param  array<string, mixed>  $claims
     * @return array<string, mixed>
     */
    private function payload(array $claims, ?User $user): array
    {
        $base = [
            'designer_url' => route('ducks.designer'),
            'products' => [[
                'kind' => 'mint',
                'sku' => (string) config('services.twitch_extension.mint_sku'),
                'bits' => (int) config('services.twitch_extension.mint_bits'),
            ]],
            'max_saved' => DuckDesigns::MAX_SAVED,
        ];

        if (ExtensionViewers::twitchId($claims) === null) {
            return [...$base, 'identity' => false, 'pending' => null, 'ducks' => [], 'saved' => []];
        }

        $pending = $user === null ? null : PendingMints::openFor($user);
        $pendingDesign = $pending === null ? null : DuckDesign::where('public_id', $pending['design_id'])->value('design');

        return [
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
            'saved' => $user === null ? [] : DuckDesigns::saved($user),
        ];
    }

    /**
     * The claims and the account a write acts on, made now if this is the
     * viewer's first write. 403 when they have not shared their identity, or
     * their account is banned or deleted.
     *
     * @return array{0: array<string, mixed>, 1: User}
     */
    private function writer(Request $request): array
    {
        $claims = $this->claims($request);
        $user = $this->viewers->forWrite($claims);

        if ($user === null) {
            abort(response()->json(['error' => ExtensionViewers::twitchId($claims) === null ? 'identity' : 'refused'], 403));
        }

        return [$claims, $user];
    }

    /**
     * The verified claims. Anything else is a 401: a token only an extension
     * frontend holds, with a viewer, moderator or broadcaster role.
     *
     * @return array<string, mixed>
     */
    private function claims(Request $request): array
    {
        $claims = ExtensionJwt::verify($request->bearerToken());

        if ($claims === null || ! in_array($claims['role'] ?? null, ['viewer', 'moderator', 'broadcaster'], true)) {
            abort(response()->json(['error' => 'unauthorized'], 401));
        }

        return $claims;
    }
}
