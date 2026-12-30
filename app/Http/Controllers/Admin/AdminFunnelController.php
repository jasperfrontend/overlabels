<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\OverlayAccessToken;
use App\Models\OverlayTemplate;
use App\Models\ProductInstall;
use App\Models\RecipeInstance;
use App\Models\SignupJourney;
use App\Models\SignupJourneyEvent;
use App\Models\User;
use App\Services\Recipes\RecipeCatalog;
use App\Support\ProductDesigner;
use App\Support\WelcomeFunnel;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Does a signup make it to a product on stream? One row per account that
 * signed up in the window, with the first time it reached each step of
 * the welcome path (see WelcomeFunnel), and the totals per step on top.
 *
 * The totals are split by the door someone came in through, because the two
 * walk different paths. Most people read a public product page logged out,
 * press its button and land on the install page straight from the Twitch
 * login: they never see the dashboard, so one list of steps showed them
 * skipping most of it. Within a path a step counts only when it was reached
 * before the first install; looking around afterwards is not how they got there.
 *
 * Since PICKER_SINCE the welcome dialog offers products and a card goes
 * straight to an install page, so the listing and a product page are steps
 * people may skip. They never carry a loss.
 *
 * Accounts erased since (IdleAccountSweep, or by their owner) are counted
 * from the journey they leave behind (SignupJourney). Without them the page
 * only knew the people who stayed.
 *
 * Below it, every product install in the window (see ProductInstall):
 * installed, first shown by an overlay link, uninstalled. Whether a live
 * install is broken - its overlay deleted by hand, or no overlay link left
 * on the account - is worked out here on every visit, never logged.
 */
class AdminFunnelController extends Controller
{
    /** Window choices in days; 0 is every account. */
    private const array WINDOWS = [7, 30, 90, 0];

    private const int DEFAULT_WINDOW = 30;

    /** Enough for every signup this project has had, several times over. */
    private const int ROW_LIMIT = 500;

    /** Signup rows per page. The totals still count every row in the window. */
    public const int ROWS_PER_PAGE = 50;

    /** Product installs per page, on a page parameter of their own. */
    public const int INSTALLS_PER_PAGE = 15;

    public const string INSTALLS_PAGE = 'installs_page';

    /** The day the steps between signup and install started being recorded. */
    private const string STEPS_SINCE = '2026-10-23';

    /**
     * The day the welcome dialog became a product picker. Signups from this
     * day on count as after it.
     */
    public const string PICKER_SINCE = '2026-12-31';

    /**
     * Where "before the picker" starts: the first whole day that accounts
     * deleted since are counted. Earlier signups only show who stayed.
     */
    public const string BEFORE_PICKER_FROM = '2026-12-14';

    /** The two window choices besides the days. */
    private const array PICKER_WINDOWS = ['before', 'since'];

    /** Came to install a product: from a product page, through the login, to its install page. */
    public const string PATH_INSTALL = 'install';

    /** Came in through the dashboard, or any other page that is not an install page. */
    public const string PATH_DASHBOARD = 'dashboard';

    /** No entrance recorded and no steps to work it out from. */
    public const string PATH_UNKNOWN = 'unknown';

    public function index(Request $request, RecipeCatalog $catalog): Response
    {
        $days = (int) $request->query('days', (string) self::DEFAULT_WINDOW);
        $days = in_array($days, self::WINDOWS, true) ? $days : self::DEFAULT_WINDOW;

        $picker = $request->query('picker');
        $picker = in_array($picker, self::PICKER_WINDOWS, true) ? $picker : null;

        [$from, $to] = match ($picker) {
            'before' => [Carbon::parse(self::BEFORE_PICKER_FROM), Carbon::parse(self::PICKER_SINCE)],
            'since' => [Carbon::parse(self::PICKER_SINCE), null],
            default => [$days > 0 ? now()->subDays($days) : null, null],
        };

        $rows = $this->signups($from, $to);
        $installs = $this->installs($from, $to);

        $deleted = $this->deletedSignups($from, $to);
        $everyone = $rows->concat($deleted);

        return Inertia::render('admin/funnel/index', [
            'rows' => $this->paged($request, $rows, self::ROWS_PER_PAGE, 'page'),
            'totals' => [
                'signed_up' => $everyone->count(),
                'deleted' => $deleted->count(),
                'installed' => $everyone->whereNotNull('installed_at')->count(),
                'on_stream' => $everyone->whereNotNull('on_stream_at')->count(),
            ],
            'paths' => collect([self::PATH_INSTALL, self::PATH_DASHBOARD, self::PATH_UNKNOWN])
                ->mapWithKeys(fn (string $path) => [$path => $this->pathTotals($everyone->where('path', $path))])
                ->all(),
            // What the first path came for, most wanted first.
            'came_for' => $everyone->where('path', self::PATH_INSTALL)
                ->countBy(fn (array $row) => $row['came_for'] ?? '')
                ->sortDesc()
                ->map(fn (int $count, string $slug) => ['slug' => $slug === '' ? null : $slug, 'count' => $count])
                ->values()
                ->all(),
            // What the dashboard path picked in the dialog, most picked first.
            'dialog_cards' => $everyone->where('path', self::PATH_DASHBOARD)
                ->filter(fn (array $row) => $this->beforeInstall($row, 'dialog_card_at'))
                ->countBy('dialog_card_slug')
                ->sortDesc()
                ->map(fn (int $count, string $slug) => ['slug' => $slug, 'count' => $count])
                ->values()
                ->all(),
            'installs' => $this->paged($request, $installs, self::INSTALLS_PER_PAGE, self::INSTALLS_PAGE),
            'install_totals' => [
                'installed' => $installs->count(),
                'on_stream' => $installs->where('state', 'on_stream')->count(),
                'waiting' => $installs->where('state', 'waiting')->count(),
                'broken' => $installs->where('state', 'broken')->count(),
                'uninstalled' => $installs->where('state', 'uninstalled')->count(),
                'uninstalled_after_showing' => $installs->where('state', 'uninstalled')->whereNotNull('first_loaded_at')->count(),
            ],
            'products' => collect($catalog->all())->map(fn (array $manifest) => $manifest['name'] ?? $manifest['slug'])->all(),
            'days' => $days,
            'windows' => self::WINDOWS,
            'picker' => $picker,
            'picker_since' => self::PICKER_SINCE,
            'before_picker_from' => self::BEFORE_PICKER_FROM,
            'limited' => $rows->count() === self::ROW_LIMIT,
        ]);
    }

    /**
     * One page of a list that is already whole, because its totals need it whole.
     *
     * @param  \Illuminate\Support\Collection<int, array<string, mixed>>  $rows
     */
    private function paged(Request $request, \Illuminate\Support\Collection $rows, int $perPage, string $pageName): LengthAwarePaginator
    {
        $page = LengthAwarePaginator::resolveCurrentPage($pageName);

        return new LengthAwarePaginator(
            $rows->forPage($page, $perPage)->values(),
            $rows->count(),
            $perPage,
            $page,
            ['path' => $request->url(), 'query' => $request->query(), 'pageName' => $pageName],
        );
    }

    /**
     * How many of one path's signups reached each step on the way to their
     * first install.
     *
     * @param  \Illuminate\Support\Collection<int, array<string, mixed>>  $rows
     * @return array<string, int>
     */
    private function pathTotals(\Illuminate\Support\Collection $rows): array
    {
        $before = fn (string $key) => $rows->filter(fn (array $row) => $this->beforeInstall($row, $key))->count();

        return [
            'signed_up' => $rows->count(),
            'welcomed' => $before('welcomed_at'),
            'listing' => $before('listing_at'),
            'banner' => $before('banner_at'),
            'dialog' => $before('dialog_at'),
            'dialog_card' => $before('dialog_card_at'),
            'dialog_dismissed' => $before('dialog_dismissed_at'),
            'product' => $before('product_at'),
            // The Install button is on that page and nowhere else, so an
            // install proves the visit for accounts from before it was stamped.
            'install_page' => $rows->filter(fn (array $row) => $row['install_page_at'] !== null || $row['installed_at'] !== null)->count(),
            'installed' => $rows->whereNotNull('installed_at')->count(),
            'on_stream' => $rows->whereNotNull('on_stream_at')->count(),
        ];
    }

    /**
     * Whether a step was reached, and not only after the first install.
     *
     * @param  array<string, mixed>  $row
     */
    private function beforeInstall(array $row, string $key): bool
    {
        return $row[$key] !== null && ($row['installed_at'] === null || $row[$key] <= $row['installed_at']);
    }

    /**
     * Which door a signup came in through. Recorded at the first login since
     * SignupJourneys::signedUp(); before that, worked out from what came
     * first: the install, or anything on the way to it.
     *
     * @param  array<string, mixed>  $row
     */
    private function path(array $row, ?string $entryRoute): string
    {
        if ($entryRoute !== null) {
            return $entryRoute === 'products.manage' ? self::PATH_INSTALL : self::PATH_DASHBOARD;
        }

        // Older than the steps themselves: their absence says nothing.
        if ($row['signed_up_at'] < Carbon::parse(self::STEPS_SINCE)->timestamp) {
            return self::PATH_UNKNOWN;
        }

        $install = collect([$row['install_page_at'], $row['installed_at']])->filter()->min();
        // The card too: the dialog's own time moves when it opens again a month later.
        $other = collect([$row['welcomed_at'], $row['dialog_card_at'], $row['listing_at'], $row['product_at']])->filter()->min();

        return match (true) {
            $install === null && $other === null => self::PATH_UNKNOWN,
            $install !== null && ($other === null || $install < $other) => self::PATH_INSTALL,
            default => self::PATH_DASHBOARD,
        };
    }

    /**
     * Signups in the window whose account is gone, in the shape of the live
     * rows. Counted, never listed: nothing on a journey says whose it was.
     *
     * @return \Illuminate\Support\Collection<int, array<string, mixed>>
     */
    private function deletedSignups(?Carbon $from, ?Carbon $to): \Illuminate\Support\Collection
    {
        // The first time each page was seen, for the steps the journey row
        // itself does not keep a time for.
        $seen = fn (string $route) => SignupJourneyEvent::query()
            ->selectRaw('min(at)')
            ->whereColumn('signup_journey_id', 'signup_journeys.id')
            ->where('kind', 'view')
            ->where('route', $route);

        return SignupJourney::query()
            ->select('signup_journeys.*')
            ->selectSub($seen('dashboard.index'), 'dashboard_seen_at')
            ->selectSub($seen('products.index'), 'listing_seen_at')
            ->whereDoesntHave('user')
            ->when($from, fn ($query) => $query->where('signed_up_at', '>=', $from))
            ->when($to, fn ($query) => $query->where('signed_up_at', '<', $to))
            ->get()
            ->map(function (SignupJourney $journey) {
                $signedUpAt = $journey->signed_up_at->timestamp;
                $at = fn (string $key) => $journey->getAttribute($key) ? Carbon::parse($journey->getAttribute($key))->timestamp : null;

                $row = [
                    'signed_up_at' => $signedUpAt,
                    'welcomed_at' => $at('dashboard_seen_at'),
                    // A step without a time of its own still counts as reached.
                    'listing_at' => $at('listing_seen_at') ?? ($journey->furthest_step === 'listing' ? $signedUpAt : null),
                    'banner_at' => null,
                    'dialog_at' => $at('dialog_all_at'),
                    'dialog_card_at' => $at('dialog_card_at'),
                    'dialog_card_slug' => $journey->dialog_card_slug,
                    'dialog_dismissed_at' => $at('dialog_dismissed_at'),
                    'product_at' => $journey->furthest_step === 'product' ? $signedUpAt : null,
                    'install_page_at' => $at('install_page_at'),
                    'installed_at' => $at('installed_at'),
                    'on_stream_at' => null,
                ];

                return $row + [
                    'path' => $this->path($row, $journey->entry_route),
                    'came_for' => $journey->entry_slug ?? $journey->product_slug,
                ];
            })
            ->toBase();
    }

    /**
     * @return \Illuminate\Support\Collection<int, array<string, mixed>>
     */
    private function signups(?Carbon $from, ?Carbon $to): \Illuminate\Support\Collection
    {
        // Installs made before the funnel existed have no stamp, or a later
        // one; the install history fills that in.
        $firstInstall = DB::table('product_installs')
            ->selectRaw('min(installed_at)')
            ->whereColumn('product_installs.user_id', 'users.id');

        $firstShown = DB::table('product_installs')
            ->selectRaw('min(first_loaded_at)')
            ->whereColumn('product_installs.user_id', 'users.id');

        $liveInstalls = DB::table('product_installs')
            ->selectRaw('count(*)')
            ->whereColumn('product_installs.user_id', 'users.id')
            ->whereNotNull('recipe_instance_id');

        $allInstalls = DB::table('product_installs')
            ->selectRaw('count(*)')
            ->whereColumn('product_installs.user_id', 'users.id');

        $users = User::query()
            ->where('is_system_user', false)
            ->when($from, fn ($query) => $query->where('created_at', '>=', $from))
            ->when($to, fn ($query) => $query->where('created_at', '<', $to))
            ->select(['id', 'name', 'avatar', 'created_at', 'preferences'])
            ->selectSub($firstInstall, 'first_install_at')
            ->selectSub($firstShown, 'first_shown_at')
            ->selectSub($liveInstalls, 'live_installs')
            ->selectSub($allInstalls, 'all_installs')
            ->latest()
            ->limit(self::ROW_LIMIT)
            ->get();

        $journeys = SignupJourney::whereIn('user_id', $users->modelKeys())->get()->keyBy('user_id');

        return $users
            ->map(function (User $user) use ($journeys) {
                $journey = $journeys->get($user->id);
                $step = fn (string $key) => $user->preference(WelcomeFunnel::PREFERENCE.'.'.$key);
                // The stamp postdates installs made before the funnel existed,
                // so the earlier of the two is the first install.
                $installedAt = collect([
                    $step('installed_at'),
                    $user->first_install_at ? Carbon::parse($user->first_install_at)->timestamp : null,
                ])->filter()->min();

                $row = [
                    'id' => $user->id,
                    'name' => $user->name,
                    'avatar' => $user->avatar,
                    'signed_up_at' => $user->created_at->timestamp,
                    'welcomed_at' => $user->preference('welcome_shown_at'),
                    'listing_at' => $step('listing_at'),
                    'listing_from' => $step('listing_from'),
                    'banner_at' => $step('banner_at'),
                    // The dialog's choices are on the journey too, which a
                    // deleted account leaves behind; either one will do.
                    'dialog_at' => $step('dialog_at') ?? $journey?->dialog_all_at?->timestamp,
                    'dialog_card_at' => $step('dialog_card_at') ?? $journey?->dialog_card_at?->timestamp,
                    'dialog_card_slug' => $step('dialog_card_slug') ?? $journey?->dialog_card_slug,
                    'dialog_dismissed_at' => $step('dialog_dismissed_at') ?? $journey?->dialog_dismissed_at?->timestamp,
                    'product_at' => $step('product_at'),
                    'product_slug' => $step('product_slug'),
                    'install_page_at' => $step('install_page_at') ?? $journey?->install_page_at?->timestamp,
                    'install_page_slug' => $step('install_page_slug'),
                    'installed_at' => $installedAt,
                    'installed_slug' => $step('installed_slug'),
                    'on_stream_at' => $user->first_shown_at ? Carbon::parse($user->first_shown_at)->timestamp : null,
                    // Installed something once and has nothing installed now.
                    'all_removed' => (int) $user->all_installs > 0 && (int) $user->live_installs === 0,
                ];

                // An install page opened after the first install is a later
                // look around, not what they signed up for.
                $openedFirst = $installedAt === null || $row['install_page_at'] <= $installedAt;

                return $row + [
                    'path' => $this->path($row, $journey?->entry_route),
                    'came_for' => $journey?->entry_slug ?? ($openedFirst ? $row['install_page_slug'] : null) ?? $row['installed_slug'],
                ];
            })
            ->toBase()
            ->values();
    }

    /**
     * Every install in the window, newest first, with the state it is in now.
     *
     * @return \Illuminate\Support\Collection<int, array<string, mixed>>
     */
    private function installs(?Carbon $from, ?Carbon $to): \Illuminate\Support\Collection
    {
        /** @var Collection<int, ProductInstall> $installs */
        $installs = ProductInstall::query()
            ->with('user:id,name,avatar,is_system_user')
            ->when($from, fn ($query) => $query->where('installed_at', '>=', $from))
            ->when($to, fn ($query) => $query->where('installed_at', '<', $to))
            ->orderByDesc('installed_at')
            ->limit(self::ROW_LIMIT)
            ->get()
            ->filter(fn (ProductInstall $install) => $install->user && ! $install->user->is_system_user);

        // What a live install created, and which of it still exists.
        $maps = RecipeInstance::whereIn('id', $installs->pluck('recipe_instance_id')->filter())
            ->pluck('primitive_map', 'id');
        $overlayIds = $maps->flatMap(fn ($map) => array_values($map['overlays'] ?? []))->unique();
        $existing = OverlayTemplate::whereIn('id', $overlayIds)->pluck('id')->flip();

        // Accounts that still hold an overlay link that works. The designer's
        // preview link does not put anything on stream.
        $linked = OverlayAccessToken::whereIn('user_id', $installs->pluck('user_id')->unique())
            ->where('is_active', true)
            ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->where(fn ($query) => $query->whereNull('metadata->purpose')->orWhere('metadata->purpose', '!=', ProductDesigner::TOKEN_PURPOSE))
            ->distinct()
            ->pluck('user_id')
            ->flip();

        return $installs->map(function (ProductInstall $install) use ($maps, $existing, $linked) {
            $live = $install->recipe_instance_id !== null;
            $map = $live ? ($maps[$install->recipe_instance_id] ?? []) : [];

            $overlayDeleted = $live && collect($map['overlays'] ?? [])->contains(fn ($id) => ! $existing->has($id));
            $noLinks = $live && ! $linked->has($install->user_id);

            $state = match (true) {
                ! $live => 'uninstalled',
                $overlayDeleted || $noLinks => 'broken',
                $install->first_loaded_at !== null => 'on_stream',
                default => 'waiting',
            };

            return [
                'id' => $install->id,
                'user_id' => $install->user_id,
                'name' => $install->user->name,
                'avatar' => $install->user->avatar,
                'product_slug' => $install->product_slug,
                'installed_at' => $install->installed_at->timestamp,
                'first_loaded_at' => $install->first_loaded_at?->timestamp,
                'uninstalled_at' => $install->uninstalled_at?->timestamp,
                'state' => $state,
                'overlay_deleted' => $overlayDeleted,
                'no_links' => $noLinks,
            ];
        })->values();
    }
}
