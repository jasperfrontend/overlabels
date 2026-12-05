<?php

namespace App\Http\Controllers\Ducks;

use App\Http\Controllers\Controller;
use App\Models\DuckDesign;
use App\Models\User;
use App\Services\Ducks\DuckDesignRules;
use App\Services\Ducks\DuckSheens;
use App\Services\Ducks\MintedDucks;
use App\Services\Ducks\PendingMints;
use App\Services\OgImageService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The Duck Designer page (/ducks): a viewer designs their own duck, saves up
 * to MAX_SAVED and picks the one that swims when they type !duck in any
 * channel running Duck'n Quack ("Use this duck"). Saving never activates.
 * Public: a guest can design; saving needs a login (/ducks/login).
 *
 * Designs are immutable rows: there is no "update", only save a new one.
 */
class DuckDesignController extends Controller
{
    public const MAX_SAVED = 10;

    public function show(Request $request, OgImageService $og): Response
    {
        /** @var User|null $user */
        $user = $request->user();
        $shared = $this->sharedDuck($request->query('duck'));

        // The species links (?from=pintail), design links (?d=) and shared
        // ducks (?duck=) all open this one page with a different starting
        // duck; they are not pages of their own.
        view()->share('canonical', route('ducks.designer'));
        view()->share('og', $shared !== null ? [
            // og:url keeps the duck, so a share of a share is still this duck.
            'url' => route('ducks.designer', ['duck' => $shared->public_id]),
            'title' => 'Designed in the Overlabels Duck Designer',
            'description' => 'Open this duck, make it yours, and save it. Type !duck in a channel that plays Duck\'n Quack and your duck swims in.',
            'image' => url($og->urlForDuck($shared->design)),
            'image_alt' => 'A pixel-art duck designed in the Overlabels Duck Designer',
            'image_type' => 'image/png',
        ] : [
            'url' => route('ducks.designer'),
            'title' => 'Duck Designer - design your own duck for Duck\'n Quack',
            'description' => 'Type !duck in a channel that plays Duck\'n Quack and the duck you design here swims in. Start from one of the 27 ducks, make it yours, and save it.',
            'image' => url('/products/duckn-quack-hero.jpg'),
            'image_alt' => 'Duck\'n Quack on stream: pixel-art ducks floating on a pond',
            'image_width' => 1280,
            'image_height' => 720,
        ]);

        return Inertia::render('ducks/Designer', [
            'loggedIn' => $user !== null,
            'viewer' => $user ? ['name' => $user->name, 'avatar' => $user->avatar] : null,
            // Only a viewer account deletes itself here; a streamer does it in settings.
            'canDeleteAccount' => $user?->isDuckDesigner() ?? false,
            'designs' => $user ? $user->duckDesigns()->latest('id')->get()->map(fn (DuckDesign $d) => [
                'id' => $d->public_id,
                'design' => $d->design,
                'active' => $d->id === $user->active_duck_design_id,
                'number' => $d->number,
            ])->values() : [],
            'maxSaved' => self::MAX_SAVED,
            // After the switch-over (E7) only a minted duck swims.
            'mintRequired' => MintedDucks::required(),
            'sharedDesign' => $shared?->design,
            // Minting (Part D, E1): the viewer's picks and their pending mint.
            'mint' => $user ? [
                'picks' => PendingMints::picks($user),
                'pending' => ($pending = PendingMints::openFor($user)) === null ? null : [
                    ...$pending,
                    'expires_at' => $pending['expires_at']->toIso8601String(),
                ],
                'left_today' => PendingMints::leftToday($user),
                // What a duck can wear (E6): the sheens in the viewer's closet, and the border colour to start from.
                'closet' => DuckSheens::closetList($user),
                'default_color' => DuckSheens::DEFAULT_COLOR,
            ] : null,
        ]);
    }

    /**
     * The saved duck a share link (?duck=<public id>) names, or null. Only a
     * saved duck gets a share card: there are at most MAX_SAVED per Twitch
     * account, while ?d= codes are unbounded and each would be one more
     * render and one more stored image. Gone or banned is the same as never
     * shared, as on the pond (fetch()).
     */
    private function sharedDuck(mixed $publicId): ?DuckDesign
    {
        if (! is_string($publicId) || preg_match('/^[a-z0-9]{'.DuckDesign::PUBLIC_ID_LENGTH.'}$/', $publicId) !== 1) {
            return null;
        }

        $design = DuckDesign::with('user')->where('public_id', $publicId)->first();

        return $design === null || $design->user === null || $design->user->isBanned() ? null : $design;
    }

    public function store(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $design = $request->input('design');

        if (! is_array($design) || ($problems = DuckDesignRules::problems($design)) !== []) {
            throw ValidationException::withMessages(['design' => $problems ?? ['That is not a duck design.']]);
        }

        if ($user->duckDesigns()->count() >= self::MAX_SAVED) {
            throw ValidationException::withMessages([
                'design' => ['You have '.self::MAX_SAVED.' saved ducks, which is the most there is room for. Delete one to save another.'],
            ]);
        }

        $user->duckDesigns()->create(['design' => $design]);
        $user->touch();

        return back();
    }

    public function destroy(Request $request, string $publicId): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $user->duckDesigns()->where('public_id', $publicId)->firstOrFail()->delete();

        return back();
    }

    /**
     * One design by its public id, for every pond that draws a viewer's duck
     * (api.overlay.duck-design, allowed on the overlay host). Public: a design
     * swims on public streams anyway. Designs are immutable, so it may be
     * cached forever. A banned author's design is gone (404): the pond then
     * draws that duck's random species.
     */
    public function fetch(string $publicId): JsonResponse
    {
        $design = DuckDesign::with('user')->where('public_id', $publicId)->firstOrFail();
        if ($design->user === null || $design->user->isBanned()) {
            abort(404);
        }

        // A minted duck never changes again, sheen included, so it may be kept
        // for good. An unminted one can still be minted and gain a sheen
        // (Part D, E6): a pond that loads it again later must see that.
        return response()
            ->json(['id' => $design->public_id, 'design' => $design->design, 'sheen' => DuckSheens::worn($design)])
            ->header('Cache-Control', $design->number === null ? 'public, max-age=300' : 'public, max-age=31536000, immutable');
    }

    /** "Use this duck": make one of your own designs the one that swims, or none (null). */
    public function activate(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $publicId = $request->input('id');

        $design = $publicId === null ? null : $user->duckDesigns()->where('public_id', $publicId)->firstOrFail();
        if ($design !== null && $design->number === null && MintedDucks::required()) {
            throw ValidationException::withMessages(['id' => 'Only a minted duck swims. Mint this one first.']);
        }
        $user->forceFill(['active_duck_design_id' => $design?->id])->save();

        return back();
    }
}
