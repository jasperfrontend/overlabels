<?php

namespace App\Http\Controllers\Ducks;

use App\Http\Controllers\Controller;
use App\Models\DuckDesign;
use App\Models\User;
use App\Services\Ducks\DuckDesignRules;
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

    public function show(Request $request): Response
    {
        /** @var User|null $user */
        $user = $request->user();

        // The species links (?from=pintail and so on) all open this one page
        // with a different starting duck; they are not pages of their own.
        view()->share('canonical', route('ducks.designer'));
        view()->share('og', [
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
            'designs' => $user ? $user->duckDesigns()->latest('id')->get()->map(fn (DuckDesign $d) => [
                'id' => $d->public_id,
                'design' => $d->design,
                'active' => $d->id === $user->active_duck_design_id,
            ])->values() : [],
            'maxSaved' => self::MAX_SAVED,
        ]);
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

        return response()
            ->json(['id' => $design->public_id, 'design' => $design->design])
            ->header('Cache-Control', 'public, max-age=31536000, immutable');
    }

    /** "Use this duck": make one of your own designs the one that swims, or none (null). */
    public function activate(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $publicId = $request->input('id');

        $design = $publicId === null ? null : $user->duckDesigns()->where('public_id', $publicId)->firstOrFail();
        $user->forceFill(['active_duck_design_id' => $design?->id])->save();

        return back();
    }
}
