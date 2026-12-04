<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A duck_designer account (a viewer who logged in only to design their duck)
 * reaches the duck pages and logout, and no page that needs a login. Default
 * deny: a route counts as "needs a login" by its middleware, so a route added
 * tomorrow behind auth.redirect is closed to viewers without anyone
 * remembering this file. Public pages (the homepage, products, help) stay as
 * open to a viewer as to a guest.
 *
 * 404 rather than 403, like the admin panel: there is nothing here for them.
 * DuckDesignerRoleTest walks every registered route to hold this.
 */
class RestrictDuckDesigners
{
    /** Middleware that means "logged in only". */
    public const LOGIN_MIDDLEWARE = ['auth', 'auth.redirect', 'admin.role', 'twitch.token', 'verified'];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User && $user->isDuckDesigner() && self::closedToViewers($request)) {
            abort(404);
        }

        return $next($request);
    }

    public static function closedToViewers(Request $request): bool
    {
        $route = $request->route();
        if ($route === null) {
            return false;
        }

        $name = (string) $route->getName();
        // notices.*: a removal notice about a viewer's duck design blocks /ducks
        // until it is acknowledged, so the viewer must be able to read it.
        if (str_starts_with($name, 'ducks.') || str_starts_with($name, 'notices.') || $name === 'logout') {
            return false;
        }

        foreach ($route->gatherMiddleware() as $middleware) {
            if (! is_string($middleware)) {
                continue;
            }
            if (in_array($middleware, self::LOGIN_MIDDLEWARE, true) || str_starts_with($middleware, 'auth:')
                || is_a($middleware, RedirectIfUnauthenticated::class, true)
                || is_a($middleware, Authenticate::class, true)) {
                return true;
            }
        }

        return false;
    }
}
