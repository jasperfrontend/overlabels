<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SignupJourney;
use App\Models\SignupJourneyEvent;
use App\Services\AdminAuditService;
use App\Support\AdminTable\AdminTable;
use App\Support\AdminTable\Column;
use App\Support\SignupJourneys;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Void users: new accounts that looked around and left without installing
 * a product or building an overlay (App\Support\SignupJourneys). On top,
 * what the last SUMMARY_DAYS of them have in common; below, every followed
 * signup, and per signup the timeline of what it did.
 *
 * A deleted account leaves its journey behind for a year (KEEP_JOURNEY_DAYS),
 * so the list leaves those out unless asked and prune() removes them sooner.
 * The numbers on top, and the funnel, count them for as long as they are kept.
 */
class AdminVoidUserController extends Controller
{
    private const int SUMMARY_DAYS = 30;

    private const int TOP_LAST_ACTIONS = 8;

    public const array PRUNE_PERIODS = ['30', '60', '90', 'all'];

    public function __construct(private readonly AdminAuditService $audit) {}

    public function index(Request $request): Response
    {
        $query = SignupJourney::query()->select('signup_journeys.*');

        return Inertia::render('admin/void-users/index', [
            ...AdminTable::for($query)
                ->columns([
                    Column::user('user', 'Account', 'signup_journeys.user_id')->searchable(),
                    Column::choice('status', 'Status', ['void' => 'Void', 'active' => 'Still here', 'built' => 'Built an overlay', 'installed' => 'Installed'])
                        ->field(SignupJourneys::statusSql())
                        ->defaultChoice('void'),
                    Column::choice('furthest', 'Got as far as', ['dashboard' => 'Dashboard only', 'listing' => 'Products listing', 'product' => 'A product page', 'install_page' => 'An install page'])
                        ->field(SignupJourneys::furthestSql()),
                    Column::number('active_seconds', 'Attention (s)')->field('signup_journeys.active_ms')->sortable(),
                    Column::number('event_count', 'Events')->field('signup_journeys.event_count')->sortable(),
                    Column::date('signed_up_at', 'Signed up')->field('signup_journeys.signed_up_at')->range()->sortable(),
                    Column::date('last_seen_at', 'Last seen')->field('signup_journeys.last_seen_at')->sortable(),
                ])
                ->toggle('include_deleted', 'Include deleted', fn ($q, bool $on) => $on ? $q : $q->whereNotNull('signup_journeys.user_id'))
                ->searchPlaceholder('Account name or Twitch ID')
                ->defaultSort('signed_up_at')
                ->primaryKey('signup_journeys.id')
                ->project(fn (SignupJourney $journey) => [
                    'id' => $journey->id,
                    'user_id' => $journey->getAttribute('user_user_id'),
                    'user_name' => $journey->getAttribute('user_user_name'),
                    'status' => SignupJourneys::status($journey),
                    'furthest' => SignupJourneys::furthest($journey),
                    'product_slug' => $journey->product_slug ?? $journey->dialog_card_slug,
                    'active_seconds' => intdiv($journey->active_ms, 1000),
                    'event_count' => $journey->event_count,
                    'signed_up_at' => $journey->signed_up_at,
                    'last_seen_at' => $journey->last_seen_at,
                ])
                ->resolve($request),
            'summary' => $this->summary(),
            'quietMinutes' => SignupJourneys::QUIET_MINUTES,
            'windowHours' => SignupJourneys::WINDOW_HOURS,
        ]);
    }

    /** Remove what deleted accounts left behind. A journey whose account still exists is never touched. */
    public function prune(Request $request): RedirectResponse
    {
        $period = $request->validate(['period' => ['required', 'string', Rule::in(self::PRUNE_PERIODS)]])['period'];

        $count = SignupJourney::query()
            ->whereNull('user_id')
            ->when($period !== 'all', fn ($query) => $query->where('signed_up_at', '<', now()->subDays((int) $period)))
            ->delete();

        $this->audit->log($request->user(), 'signup_journeys.pruned', null, null, [
            'period' => $period,
            'deleted_count' => $count,
        ], $request);

        return back()->with('message', "Pruned {$count} deleted account".($count === 1 ? '' : 's').'.');
    }

    public function show(SignupJourney $journey): Response
    {
        $start = $journey->first_seen_at ?? $journey->signed_up_at;

        return Inertia::render('admin/void-users/show', [
            'journey' => [
                'id' => $journey->id,
                'user' => $journey->user ? ['id' => $journey->user->id, 'name' => $journey->user->name] : null,
                'status' => SignupJourneys::status($journey),
                'furthest' => SignupJourneys::furthest($journey),
                'product_slug' => $journey->product_slug ?? $journey->dialog_card_slug,
                'signed_up_at' => $journey->signed_up_at,
                'installed_at' => $journey->installed_at,
                'last_seen_at' => $journey->last_seen_at,
                'left_at' => $journey->left_at,
                'active_seconds' => intdiv($journey->active_ms, 1000),
                'event_count' => $journey->event_count,
                'capped' => $journey->event_count >= SignupJourneys::MAX_EVENTS,
            ],
            'events' => $journey->events()->get()->map(fn (SignupJourneyEvent $event) => [
                'id' => $event->id,
                'at' => $event->at,
                // Seconds since they first showed up, which is how a timeline reads.
                'offset' => max(0, (int) $start->diffInSeconds($event->at)),
                'kind' => $event->kind,
                'route' => $event->route,
                'target' => $event->target,
                'href' => $event->href,
                'value' => $event->value,
            ])->all(),
        ]);
    }

    /**
     * What the void signups of the last SUMMARY_DAYS have in common.
     *
     * @return array<string, mixed>
     */
    private function summary(): array
    {
        $journeys = SignupJourney::query()
            ->where('signed_up_at', '>=', now()->subDays(self::SUMMARY_DAYS))
            ->get();

        $byStatus = $journeys->groupBy(fn (SignupJourney $j) => SignupJourneys::status($j));
        $void = $byStatus->get('void', collect());
        $byFurthest = $void->countBy(fn (SignupJourney $j) => SignupJourneys::furthest($j));

        $lastActions = $this->lastActions($void->pluck('id'));

        return [
            'days' => self::SUMMARY_DAYS,
            'followed' => $journeys->count(),
            'installed' => $byStatus->get('installed', collect())->count(),
            'active' => $byStatus->get('active', collect())->count(),
            'void' => $void->count(),
            'void_by_step' => [
                'dashboard' => $byFurthest->get('dashboard', 0),
                'listing' => $byFurthest->get('listing', 0),
                'product' => $byFurthest->get('product', 0),
                'install_page' => $byFurthest->get('install_page', 0),
            ],
            // Seen = at least one beacon arrived. A void that never reported
            // closed the tab before the page finished, or blocks the beacon.
            'void_never_seen' => $void->whereNull('first_seen_at')->count(),
            'void_never_clicked' => $void->whereNotNull('first_seen_at')->count() - $lastActions['clicked'],
            'median_attention_seconds' => $this->median($void->whereNotNull('first_seen_at')->map(fn (SignupJourney $j) => intdiv($j->active_ms, 1000))),
            'median_stay_seconds' => $this->median($void
                ->filter(fn (SignupJourney $j) => $j->first_seen_at !== null)
                ->map(fn (SignupJourney $j) => (int) $j->first_seen_at->diffInSeconds($j->left_at ?? $j->last_seen_at))),
            'last_actions' => $lastActions['top'],
        ];
    }

    /**
     * The last thing each void signup did before going: its final click, or
     * the page it was looking at when it never clicked. Ranked by how many
     * signups ended there.
     *
     * @param  Collection<int, int>  $ids
     * @return array{top: array<int, array{label: string, count: int}>, clicked: int}
     */
    private function lastActions(Collection $ids): array
    {
        if ($ids->isEmpty()) {
            return ['top' => [], 'clicked' => 0];
        }

        $events = SignupJourneyEvent::query()
            ->whereIn('signup_journey_id', $ids)
            ->whereIn('kind', ['view', 'click'])
            ->orderBy('signup_journey_id')
            ->orderByDesc('at')
            ->orderByDesc('id')
            ->get(['signup_journey_id', 'kind', 'route', 'target', 'href']);

        $clicked = $events->where('kind', 'click')->pluck('signup_journey_id')->unique()->count();

        $top = $events
            ->groupBy('signup_journey_id')
            ->map(function (Collection $own) {
                $last = $own->first();

                return $last->kind === 'click'
                    ? 'Clicked "'.($last->target ?? $last->href ?? 'something').'" on '.($last->route ?? 'a page')
                    : 'Looked at '.($last->route ?? 'a page').', clicked nothing more';
            })
            ->countBy()
            ->sortDesc()
            ->take(self::TOP_LAST_ACTIONS)
            ->map(fn (int $count, string $label) => ['label' => $label, 'count' => $count])
            ->values()
            ->all();

        return ['top' => $top, 'clicked' => $clicked];
    }

    /** @param  Collection<int, int>  $values */
    private function median(Collection $values): ?int
    {
        if ($values->isEmpty()) {
            return null;
        }

        return (int) round((float) $values->median());
    }
}
