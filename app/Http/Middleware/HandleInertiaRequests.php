<?php

namespace App\Http\Middleware;

use App\Http\Controllers\NoticeController;
use App\Http\Controllers\NotificationController;
use App\Models\StreamState;
use App\Models\User;
use App\Services\LivingTitleService;
use App\Services\LockdownService;
use App\Services\Recipes\RecipeCatalog;
use App\Services\TwitchScopeService;
use App\Support\HelpContext;
use App\Support\ProductSetup;
use App\Support\SignupJourneys;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'name' => config('app.name'),

            'auth' => [
                'user' => $request->user() ? $request->user()->only([
                    'id',
                    'name',
                    'twitch_id',
                    'avatar',
                    'icon',
                    'onboarded_at',
                    'role',
                    'locale',
                    'foreach_caps',
                ]) : null,
            ],
            // One toast, rendered once in AppLayout. Controllers flash under three
            // spellings (`message` + `type`, bare `success`, bare `error`); all
            // three land here as message + type so no page reads the session itself.
            'flash' => [
                'message' => fn () => $request->session()->get('message')
                    ?? $request->session()->get('success')
                    ?? $request->session()->get('error'),
                'type' => fn () => $request->session()->get('type')
                    ?? ($request->session()->has('success') ? 'success' : null)
                    ?? ($request->session()->has('error') ? 'error' : null),
                'fork_wizard' => fn () => $request->session()->get('fork_wizard'),
            ],
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
            // Help pages relevant to wherever the user is standing, best first.
            // Declared by the pages themselves in `context:` frontmatter, so
            // this stays empty until a page claims the route.
            'help' => fn () => HelpContext::forRequest($request),
            'isAdmin' => fn () => $request->user()?->isAdmin() ?? false,
            // Whether this browser should report what it does (the void-user
            // tracker, utils/signupJourney.ts). True only for a new account in
            // its first 48 hours that has not installed anything.
            'journey' => fn () => SignupJourneys::trackingFor($request) !== null,
            // Our /discord page, for the "Got questions?" links. Only that page links
            // the invite itself (config/services.php), so a stray click never opens Discord.
            'discordUrl' => route('discord'),
            // The origin "Add to OBS" mints hosted-overlay URLs on
            // (https://overlabels.net on prod). Null = use the current origin.
            // Only the OBS dialog reads it; the events-feed link stays on the
            // app's own origin. See config/app.php `overlay_url`.
            'overlayOrigin' => fn () => is_string(config('app.overlay_url')) && config('app.overlay_url') !== ''
                ? rtrim(config('app.overlay_url'), '/')
                : null,
            // One-off nudges this user has already clicked away. Shared rather
            // than passed per page, because a NudgeBar can sit on any of them.
            'dismissedNudges' => fn () => $request->user()?->preference('dismissed_nudges', []) ?? [],
            'lockdown' => fn () => app(LockdownService::class)->getStatus(),
            'streamState' => function () use ($request) {
                $user = $request->user();
                if (! $user) {
                    return null;
                }

                $state = StreamState::where('user_id', $user->id)->with('currentSession')->first();
                if (! $state) {
                    return ['state' => 'offline', 'confidence' => 0, 'startedAt' => null];
                }

                return [
                    'state' => $state->state,
                    'confidence' => $state->confidence,
                    'startedAt' => $state->isConfidentlyLive() && $state->currentSession
                        ? $state->currentSession->started_at->toISOString()
                        : null,
                ];
            },
            // The living title's paused/enabled slice, so the header can say
            // "Title paused" on first paint; LivingTitleChanged keeps it true
            // after that without a reload.
            'livingTitle' => function () use ($request) {
                $user = $request->user();

                return $user ? LivingTitleService::sharedState($user) : null;
            },
            'twitchScope' => function () use ($request) {
                $user = $request->user();
                if (! $user || ! $user->twitch_id) {
                    return null;
                }

                $missing = app(TwitchScopeService::class)->getMissingScopes($user);
                if (empty($missing)) {
                    return null;
                }

                return ['missing' => $missing];
            },
            // The product setup banner. Null for everyone not mid-install, so
            // the wiring queries behind it only run while a flow is active.
            'productSetup' => function () use ($request) {
                $user = $request->user();
                if (! $user || ProductSetup::activeSlug($user) === null) {
                    return null;
                }

                return ProductSetup::banner($user, app(RecipeCatalog::class));
            },
            // The bell's unread count on first paint; the bell keeps it current
            // from then on over App.Models.User.{id}.
            'notificationsUnread' => fn () => $request->user()
                ? NotificationController::unreadCount($request->user())
                : 0,
            'impersonating' => function () use ($request) {
                $targetId = $request->session()->get('impersonating_user_id');
                if (! $targetId) {
                    return null;
                }
                $target = User::find($targetId);

                return [
                    'real_admin_id' => $request->session()->get('real_admin_id'),
                    'target_user_id' => $targetId,
                    'target_name' => $target?->name,
                    // The notice block lets an impersonating admin through; this
                    // tells them the account has one waiting.
                    'pending_notice' => $target ? NoticeController::pendingFor($target) : null,
                ];
            },
        ];
    }
}
