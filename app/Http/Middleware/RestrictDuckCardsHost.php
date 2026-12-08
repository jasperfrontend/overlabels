<?php

namespace App\Http\Middleware;

use App\Services\Ducks\MintedDucks;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keeps the short card host (ducks.cards) to one thing: `ducks.cards/<n>`,
 * a duck's card. Every other path there is a 404, as if the route did not
 * exist, so the host never becomes a second copy of overlabels.com.
 * `ducks.cards/@<slug>` is reserved for a viewer's cabinet and 404s until
 * that exists.
 *
 * The same shape as RestrictOverlayHost, and in the same groups for the
 * same reason: group middleware runs after the route is matched, so the
 * allowlist is a route name. Static files never reach PHP, so `/build/*`
 * and the card's share picture need no entry.
 */
class RestrictDuckCardsHost
{
    public const ALLOWED_ROUTE = 'ducks.cards.show';

    public function handle(Request $request, Closure $next): Response
    {
        if (strcasecmp($request->getHost(), MintedDucks::CARDS_HOST) !== 0) {
            return $next($request);
        }

        if ($request->route()?->getName() !== self::ALLOWED_ROUTE) {
            abort(404);
        }

        return $next($request);
    }
}
