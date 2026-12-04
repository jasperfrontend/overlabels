<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Mchev\Banhammer\IP;
use Symfony\Component\HttpFoundation\Response;

class CheckBanned
{
    /** What a banned account may still reach. Nothing else, ever. */
    public const array BANNED_ROUTES = ['notices.banned', 'logout'];

    public function handle(Request $request, Closure $next): Response
    {
        // Inbound machine endpoints only. These carry their own secret/signature
        // checks and are called by Twitch, Ko-fi and friends, so an IP ban must
        // not take webhook delivery down for everyone sharing that egress.
        if ($request->is('api/twitch/webhook', 'api/webhooks/*')) {
            return $next($request);
        }

        // Admins are never blocked (defense-in-depth)
        if ($request->user()?->isAdmin()) {
            return $next($request);
        }

        // Check IP ban (covers both guests and authenticated users)
        if ($request->ip() && IP::isBanned($request->ip())) {
            return $this->blocked($request);
        }

        // A banned account sees exactly one page: the ban, its reason and the
        // redress routes (Part N, N4), plus the way out. It stays logged in so
        // that page stays reachable; every other page is the bare 404 it always
        // was. Overlays and the API included.
        if ($request->user()?->isBanned()) {
            if ($request->routeIs(...self::BANNED_ROUTES)) {
                return $next($request);
            }

            // An admin looking in through impersonation sees what the banned
            // account sees, and keeps the way back to their own account.
            if ($request->routeIs('admin.impersonate.stop') && $request->hasSession() && $request->session()->has('impersonating_user_id')) {
                return $next($request);
            }

            return $this->blocked($request);
        }

        return $next($request);
    }

    /**
     * A banned requester gets a hard 404 on everything, not a redirect and not
     * a 403. 403 confirms the resource exists; 404 says nothing at all, which
     * is the intended posture. An IP ban gets it everywhere (there is no
     * account, so nobody to tell anything to); a user ban everywhere but the
     * ban page.
     */
    private function blocked(Request $request): Response
    {
        if ($request->expectsJson() || $request->is('api/*')) {
            return response()->json(['message' => 'Not Found.'], 404);
        }

        return response()->view('errors.404', [], 404);
    }
}
