<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ExternalEvent;
use App\Models\TwitchEvent;
use App\Services\AdminAuditService;
use App\Support\AdminTable\AdminTable;
use App\Support\AdminTable\Column;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AdminTwitchEventController extends Controller
{
    public function __construct(private readonly AdminAuditService $audit) {}

    public function index(Request $request): Response
    {
        if ($request->input('source') === 'external') {
            $services = ExternalEvent::query()->distinct()->orderBy('service')->pluck('service')->all();
            $types = ExternalEvent::query()->distinct()->orderBy('event_type')->pluck('event_type')->all();

            // Projected, not serialized whole. Paginating full models put fifty
            // raw payloads into the page HTML on every load, where the list only
            // ever renders these fields. The detail page is where a payload is
            // meant to be looked at, one at a time and on purpose.
            return Inertia::render('admin/events/index', [
                'source' => 'external',
                ...AdminTable::for(ExternalEvent::query())
                    ->columns([
                        Column::choice('service', 'Service', array_combine($services, $services))->field('external_events.service')->sortable(),
                        Column::choice('event_type', 'Type', array_combine($types, $types))->field('external_events.event_type')->sortable(),
                        Column::user('user', 'User', 'external_events.user_id')->searchable()->sortable(),
                        Column::boolean('controls_updated', 'Controls')->field('external_events.controls_updated'),
                        Column::boolean('alert_dispatched', 'Alert')->field('external_events.alert_dispatched'),
                        Column::date('created_at', 'Created')->field('external_events.created_at')->sortable()->range(),
                    ])
                    ->keep(['source' => 'external'])
                    ->defaultSort('created_at', 'desc')
                    ->perPage(50)
                    ->searchPlaceholder('User name or Twitch ID')
                    ->project(fn (ExternalEvent $event) => [
                        'id' => $event->id,
                        'service' => $event->service,
                        'event_type' => $event->event_type,
                        'controls_updated' => (bool) $event->controls_updated,
                        'alert_dispatched' => (bool) $event->alert_dispatched,
                        'created_at' => $event->created_at,
                        'user_id' => $event->user_user_id,
                        'user_name' => $event->user_user_name,
                    ])
                    ->resolve($request),
            ]);
        }

        $types = TwitchEvent::query()->distinct()->orderBy('event_type')->pluck('event_type')->all();

        // Same reason as the external branch above: fifty verbatim EventSub
        // payloads per page load, to render these fields. The user is not
        // sortable here: twitch_events is the one big table (a raid flood is
        // tens of thousands of rows), and sorting it by a joined name means
        // sorting all of it. Type and processed are indexed.
        return Inertia::render('admin/events/index', [
            'source' => 'twitch',
            ...AdminTable::for(TwitchEvent::query())
                ->columns([
                    Column::choice('event_type', 'Type', array_combine($types, $types))->field('twitch_events.event_type')->sortable(),
                    Column::user('user', 'User', 'twitch_events.user_id')->searchable(),
                    // Never wired to anything: every event reads pending (kept on purpose).
                    Column::choice('processed', 'Status', ['1' => 'processed', '0' => 'pending'])->field('twitch_events.processed')->sortable(),
                    Column::date('created_at', 'Created')->field('twitch_events.created_at')->sortable()->range(),
                ])
                ->keep(['source' => 'twitch'])
                ->defaultSort('created_at', 'desc')
                ->perPage(50)
                ->searchPlaceholder('User name or Twitch ID')
                ->project(fn (TwitchEvent $event) => [
                    'id' => $event->id,
                    'event_type' => $event->event_type,
                    'processed' => (bool) $event->processed,
                    'created_at' => $event->created_at,
                    'user_id' => $event->user_user_id,
                    'user_name' => $event->user_user_name,
                ])
                ->resolve($request),
        ]);
    }

    public function showExternal(ExternalEvent $externalEvent): Response
    {
        $externalEvent->load('user:id,name,twitch_id');

        return Inertia::render('admin/events/show-external', [
            'event' => $externalEvent,
        ]);
    }

    public function show(TwitchEvent $event): Response
    {
        $event->load('user:id,name,twitch_id');

        return Inertia::render('admin/events/show', [
            'event' => $event,
        ]);
    }

    public function update(Request $request, TwitchEvent $event): RedirectResponse
    {
        $request->validate(['processed' => 'required|boolean']);

        $event->update(['processed' => $request->boolean('processed')]);

        return back()->with('message', 'Event updated.');
    }

    public function prune(Request $request): RedirectResponse
    {
        $period = $request->input('period', '90');
        $source = $request->input('source', 'twitch');
        $model = $source === 'external' ? ExternalEvent::class : TwitchEvent::class;

        $query = $model::query();
        if ($period !== 'all') {
            $query->where('created_at', '<', now()->subDays((int) $period));
        }

        $count = $query->count();
        $query->delete();

        $this->audit->log($request->user(), "{$source}_events.pruned", null, null, [
            'period' => $period,
            'deleted_count' => $count,
        ], $request);

        return back()->with('message', "Pruned {$count} {$source} event".($count === 1 ? '' : 's').'.');
    }

    public function destroy(Request $request, TwitchEvent $event): RedirectResponse
    {
        $this->audit->log($request->user(), 'event.deleted', 'TwitchEvent', $event->id, [
            'event_type' => $event->event_type,
            'user_id' => $event->user_id,
        ], $request);

        $event->delete();

        return redirect()->route('admin.events.index')->with('message', 'Event deleted.');
    }
}
