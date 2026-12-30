<?php

namespace App\Support;

use App\Models\SignupJourney;
use App\Models\SignupJourneyEvent;
use App\Models\User;
use App\Services\Recipes\RecipeCatalog;
use Illuminate\Http\Request;
use Illuminate\Routing\Route as MatchedRoute;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * What a new account does in the dashboard before it installs anything, so
 * a "void" signup - in, look around, gone - is measured instead of only
 * being erased by the idle sweep two days later.
 *
 * Scope, deliberately narrow (Jasper, 2026-12-13): logged-in accounts only,
 * the app only (never an overlay), the first WINDOW_HOURS after signup only,
 * and only until the first install. First-party: the browser reports to our
 * own endpoint and nowhere else. Coarse events, never a recording: a page
 * view, a click on something clickable, how far a page was scrolled, the tab
 * hidden or back, the page closed. No mouse movement, no typing.
 *
 * A click is stored by name only when that name is one of our own button
 * texts (LABELS), and a link by its route rather than its address. Both can
 * otherwise hold an overlay token, a viewer's name or something the streamer
 * typed, in a row that outlives the account.
 *
 * Independent of IdleAccountSweep on purpose. The journey row is keyed to
 * the account but nulled on delete, so an erased account leaves its journey
 * behind with nothing on it that says whose it was. Nothing here waits for
 * the sweep: a journey is "void" as soon as it has gone quiet with nothing
 * to show for it, neither an install nor an overlay of their own making.
 */
final class SignupJourneys
{
    /** How long after signup an account is followed at all. */
    public const int WINDOW_HOURS = 48;

    /** No page load and no event for this long, and nothing installed or built = left. */
    public const int QUIET_MINUTES = 30;

    /** The only click labels ever stored, shared with the browser (utils/signupJourney.ts). */
    private const string LABELS = 'resources/js/utils/journeyLabels.json';

    /** Hard ceiling per journey, so a tab left open cannot grow a table. */
    public const int MAX_EVENTS = 1000;

    public const int MAX_BATCH = 100;

    public const array KINDS = ['view', 'click', 'scroll', 'hidden', 'visible', 'leave'];

    /** Funnel steps in order; a journey only ever moves forward. */
    public const array STEPS = ['listing', 'product'];

    /** Events older than this are deleted; the journey row stays (see KEEP_JOURNEY_DAYS). */
    public const int KEEP_EVENTS_DAYS = 90;

    public const int KEEP_JOURNEY_DAYS = 365;

    /** @var array<string, int>|null */
    private static ?array $labels = null;

    /**
     * The open journey for this request's account, created on first sight,
     * or null when the account is not one we follow: a visitor, an admin
     * looking through someone else's account, a Duck Designer viewer, an
     * account past its window, or one that has installed.
     */
    public static function trackingFor(Request $request): ?SignupJourney
    {
        $user = $request->user();

        if (! $user instanceof User || $request->session()->has('impersonating_user_id')) {
            return null;
        }

        $journey = self::forUser($user);

        return $journey !== null && $journey->installed_at === null ? $journey : null;
    }

    /**
     * The account's journey, created on first sight while it is inside its
     * window. Older accounts cost nothing: the window is checked before any
     * query runs.
     */
    public static function forUser(User $user): ?SignupJourney
    {
        if (! self::followed($user)) {
            return null;
        }

        return SignupJourney::query()->firstOrCreate(
            ['user_id' => $user->id],
            [
                'signed_up_at' => $user->created_at,
                // Installed before we first saw them (an install made on
                // the very first request): nothing to follow.
                'installed_at' => self::funnelInstalledAt($user),
            ],
        );
    }

    /**
     * A new account's first login, and the page of ours it is being sent to:
     * the install page of the product it came for, or the dashboard. Called
     * once, by the Twitch callback. Stored as a route name and, for a product
     * we have, its slug - never the address, which can hold a name.
     */
    public static function signedUp(User $user, string $path): void
    {
        $journey = self::forUser($user);
        $route = $journey !== null ? self::routeFor($path) : null;

        if ($route === null) {
            return;
        }

        $slug = str_starts_with($route->uri(), 'products/') ? $route->parameter('slug') : null;

        $journey->update([
            'entry_route' => self::clip($route->getName() ?? '/'.ltrim($route->uri(), '/'), 120),
            'entry_slug' => is_string($slug) && app(RecipeCatalog::class)->find($slug) !== null ? $slug : null,
        ]);
    }

    /** A product's install page opened before the first install. */
    public static function openedInstallPage(User $user): void
    {
        $journey = self::forUser($user);

        if ($journey !== null && $journey->installed_at === null && $journey->install_page_at === null) {
            $journey->update(['install_page_at' => now()]);
        }
    }

    /**
     * What they did with the welcome dialog, before the first install: the
     * product card they clicked, on to all products, or closed it. Each is
     * kept the first time only.
     *
     * @param  'card'|'all'|'dismissed'  $choice
     */
    public static function choseInDialog(User $user, string $choice, ?string $slug = null): void
    {
        $journey = self::forUser($user);
        $column = "dialog_{$choice}_at";

        if ($journey !== null && $journey->installed_at === null && $journey->getAttribute($column) === null) {
            $journey->update([$column => now(), ...($slug !== null ? ['dialog_card_slug' => $slug] : [])]);
        }
    }

    /**
     * How far a journey got before an install: an install page counts beyond
     * the listing and a product page, because a card in the welcome dialog
     * leads straight to it.
     */
    public static function furthest(SignupJourney $journey): string
    {
        return $journey->install_page_at !== null ? 'install_page' : ($journey->furthest_step ?? 'dashboard');
    }

    /** SQL for the same, for the admin table's filter. */
    public static function furthestSql(): string
    {
        return "CASE WHEN signup_journeys.install_page_at IS NOT NULL THEN 'install_page' "
            ."ELSE COALESCE(signup_journeys.furthest_step, 'dashboard') END";
    }

    /**
     * The product that goes with furthest(). `product_slug` is the product
     * page they opened, or the product they installed. Before an install, the
     * only install page a journey knows by name is the one picked in the dialog.
     */
    public static function furthestSlug(SignupJourney $journey): ?string
    {
        return $journey->install_page_at !== null && $journey->installed_at === null
            ? $journey->dialog_card_slug
            : $journey->product_slug;
    }

    /** A WelcomeFunnel step reached: moves the journey forward, never back. */
    public static function reached(User $user, string $step, ?string $slug = null): void
    {
        $journey = self::forUser($user);

        if ($journey === null || $journey->installed_at !== null) {
            return;
        }

        if ($step === 'installed') {
            $journey->installed_at = now();
            $journey->product_slug = $slug ?? $journey->product_slug;
            $journey->save();

            return;
        }

        $current = array_search($journey->furthest_step, self::STEPS, true);
        $next = array_search($step, self::STEPS, true);

        if ($next === false || ($current !== false && $next <= $current)) {
            return;
        }

        $journey->furthest_step = $step;
        if ($slug !== null) {
            $journey->product_slug = $slug;
        }
        $journey->save();
    }

    /**
     * They made an overlay themselves: published one from the editor or the
     * Builder, or imported a .md file. A copy, an install and the Alerts
     * overlay are made for them and do not come through here. Following goes
     * on: this says they were not void, not that they got to a product.
     */
    public static function builtOverlay(Request $request): void
    {
        $journey = self::trackingFor($request);

        if ($journey !== null && $journey->overlay_built_at === null) {
            $journey->update(['overlay_built_at' => now()]);
        }
    }

    /**
     * Store one batch from the browser.
     *
     * Each event carries how long ago it happened (`ago_ms`) rather than a
     * clock time, so a wrong clock on the viewer's machine cannot misplace
     * it. Events past MAX_EVENTS are counted as seen but not stored.
     *
     * @param  array<int, array{kind:string, ago_ms?:int|null, route?:string|null, target?:string|null, href?:string|null, value?:int|null}>  $events
     */
    public static function record(SignupJourney $journey, array $events, int $activeMs): void
    {
        $now = now();
        $room = max(0, self::MAX_EVENTS - $journey->event_count);

        $rows = [];
        $lastKind = null;
        $lastAt = null;

        foreach ($events as $event) {
            $ago = max(0, min((int) ($event['ago_ms'] ?? 0), 10 * 60 * 1000));
            $at = $now->copy()->subMilliseconds($ago);
            $lastKind = $event['kind'];
            $lastAt = $at;

            if (count($rows) < $room) {
                $rows[] = [
                    'signup_journey_id' => $journey->id,
                    'at' => $at,
                    'kind' => $event['kind'],
                    'route' => self::clip($event['route'] ?? null, 120),
                    'target' => self::ownLabel($event['target'] ?? null),
                    'href' => self::clip(self::destination($event['href'] ?? null), 160),
                    'value' => isset($event['value']) ? (int) $event['value'] : null,
                ];
            }
        }

        DB::transaction(function () use ($journey, $rows, $activeMs, $now, $lastKind, $lastAt) {
            if ($rows !== []) {
                SignupJourneyEvent::query()->insert($rows);
            }

            $journey->first_seen_at ??= $now;
            $journey->last_seen_at = $now;
            $journey->active_ms += max(0, min($activeMs, 10 * 60 * 1000));
            $journey->event_count += count($rows);

            if ($lastKind !== null) {
                // Ending on hidden or leave = they walked away at that moment.
                // Anything after it means they came back.
                $journey->left_at = in_array($lastKind, ['hidden', 'leave'], true) ? $lastAt : null;
            }

            $journey->save();
        });
    }

    /**
     * The status the admin page reads: installed, built, still here, or void.
     */
    public static function status(SignupJourney $journey, ?Carbon $now = null): string
    {
        $now ??= now();

        if ($journey->installed_at !== null) {
            return 'installed';
        }

        if ($journey->overlay_built_at !== null) {
            return 'built';
        }

        $lastSeen = $journey->last_seen_at ?? $journey->signed_up_at;

        return $journey->user_id !== null && $lastSeen->gt($now->copy()->subMinutes(self::QUIET_MINUTES))
            ? 'active'
            : 'void';
    }

    /** SQL for the same status, for the admin table's filter and sort. */
    public static function statusSql(): string
    {
        $quiet = self::QUIET_MINUTES;

        return "CASE WHEN signup_journeys.installed_at IS NOT NULL THEN 'installed' "
            ."WHEN signup_journeys.overlay_built_at IS NOT NULL THEN 'built' "
            ."WHEN signup_journeys.user_id IS NOT NULL AND COALESCE(signup_journeys.last_seen_at, signup_journeys.signed_up_at) > NOW() - INTERVAL '{$quiet} minutes' THEN 'active' "
            ."ELSE 'void' END";
    }

    public static function prune(): void
    {
        SignupJourneyEvent::query()->where('at', '<', now()->subDays(self::KEEP_EVENTS_DAYS))->delete();
        SignupJourney::query()->where('signed_up_at', '<', now()->subDays(self::KEEP_JOURNEY_DAYS))->delete();
    }

    private static function followed(User $user): bool
    {
        return $user->created_at !== null
            && $user->created_at->gt(now()->subHours(self::WINDOW_HOURS))
            && ! $user->is_system_user
            && $user->role !== User::ROLE_DUCK_DESIGNER
            && ! $user->isAdmin();
    }

    private static function funnelInstalledAt(User $user): ?Carbon
    {
        $stamp = $user->preference(WelcomeFunnel::PREFERENCE.'.installed_at');

        return is_numeric($stamp) ? Carbon::createFromTimestamp((int) $stamp) : null;
    }

    /** The label when it is one of our own button texts, else null. */
    private static function ownLabel(?string $label): ?string
    {
        self::$labels ??= array_flip(json_decode((string) file_get_contents(base_path(self::LABELS)), true, flags: JSON_THROW_ON_ERROR));

        return $label !== null && isset(self::$labels[$label]) ? $label : null;
    }

    /**
     * Where a link goes: another site's host, or our own route with its
     * parameters left out, because a list's address is the name its owner
     * gave it. A product's address is ours and stays whole.
     */
    private static function destination(?string $href): ?string
    {
        if ($href === null || preg_match('/^external:[a-z0-9.-]+$/i', $href)) {
            return $href;
        }

        if (! preg_match('#^/(?!/)#', $href)) {
            return null;
        }

        $route = self::routeFor($href);

        return match (true) {
            $route === null => null,
            str_starts_with($route->uri(), 'products/') => $href,
            default => '/'.ltrim($route->uri(), '/'),
        };
    }

    /** The page of ours a path opens, or null when it opens none. */
    private static function routeFor(string $path): ?MatchedRoute
    {
        try {
            $route = Route::getRoutes()->match(Request::create(rtrim((string) config('app.url'), '/').$path));
        } catch (HttpExceptionInterface) {
            return null;
        }

        return $route->isFallback ? null : $route;
    }

    private static function clip(?string $value, int $max): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim(preg_replace('/\s+/', ' ', $value) ?? '');

        return $value === '' ? null : mb_substr($value, 0, $max);
    }
}
