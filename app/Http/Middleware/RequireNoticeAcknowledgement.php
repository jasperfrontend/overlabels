<?php

namespace App\Http\Middleware;

use App\Http\Controllers\NoticeController;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A removal notice blocks the app until its owner has acknowledged it: every
 * logged-in page sends them to the notice first.
 *
 * Page visits only (GET, an HTML or Inertia request). Never overlays, the API,
 * webhooks or the bot's routes: those are not session pages, and a pending
 * notice must not take a streamer's other overlays off stream. Open while a
 * notice is pending: the notice page, /notifications, logout and account
 * deletion (the right to erase never depends on acknowledging anything).
 *
 * An admin impersonating the user is not blocked; the shared `pendingNotice`
 * prop shows them a banner instead.
 */
class RequireNoticeAcknowledgement
{
    /** @var list<string> */
    public const array OPEN_ROUTES = [
        'notices.*',
        'notifications.*',
        'logout',
        'settings.account',
        'settings.account.destroy',
        'impersonate.*',
        'admin.impersonate.*',
        'overlay.*',
        'api.*',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user
            || ! $request->isMethod('GET')
            || ($request->expectsJson() && ! $request->header('X-Inertia'))
            || $request->session()->has('impersonating_user_id')
            || $request->routeIs(...self::OPEN_ROUTES)
        ) {
            return $next($request);
        }

        $pending = NoticeController::pendingFor($user);

        return $pending
            ? redirect()->route('notices.show', ['id' => $pending])
            : $next($request);
    }
}
