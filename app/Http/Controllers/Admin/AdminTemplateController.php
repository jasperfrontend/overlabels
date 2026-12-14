<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\OverlayTemplate;
use App\Notifications\RemovalNotices;
use App\Services\AdminAuditService;
use App\Services\OverlayShareService;
use App\Support\AdminTable\AdminTable;
use App\Support\AdminTable\Column;
use App\Support\ProductDesigner;
use Exception;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class AdminTemplateController extends Controller
{
    public function __construct(private readonly AdminAuditService $audit) {}

    public function index(Request $request): Response
    {
        $types = OverlayTemplate::query()->distinct()->orderBy('type')->pluck('type')->all();

        return Inertia::render('admin/templates/index', AdminTable::for(OverlayTemplate::query())
            ->columns([
                Column::text('name', 'Name')->field('overlay_templates.name')->searchable()->sortable(),
                Column::user('owner', 'Owner', 'overlay_templates.owner_id')->searchable()->sortable(),
                Column::choice('type', 'Type', array_combine($types, $types))->field('overlay_templates.type')->sortable(),
                Column::choice('is_public', 'Visibility', ['1' => 'public', '0' => 'private'])->field('overlay_templates.is_public')->sortable(),
                // "Copies", never "Forks", in anything a person reads.
                Column::number('fork_count', 'Copies')->field('overlay_templates.fork_count')->sortable(),
                Column::number('view_count', 'Views')->field('overlay_templates.view_count')->sortable(),
                // Counted per page by after(), so it cannot be sorted or searched.
                Column::number('stream_loads', 'Stream loads (90d)')->hint('Times an overlay link loaded it in the last 90 days'),
                Column::date('created_at', 'Created')->field('overlay_templates.created_at')->sortable()->range(),
            ])
            ->alsoSearch('overlay_templates.slug')
            ->defaultSort('created_at', 'desc')
            ->perPage(25)
            ->searchPlaceholder('Name, slug or owner')
            ->project(fn (OverlayTemplate $template) => [
                'id' => $template->id,
                'name' => $template->name,
                'slug' => $template->slug,
                'type' => $template->type,
                'is_public' => (bool) $template->is_public,
                'fork_count' => $template->fork_count,
                'view_count' => $template->view_count,
                'created_at' => $template->created_at,
                'owner_id' => $template->owner_user_id,
                'owner_name' => $template->owner_user_name,
            ])
            ->after(function (array $rows) {
                $loads = $this->streamLoads(array_column($rows, 'slug'));

                return array_map(fn (array $row) => [...$row, 'stream_loads' => $loads[$row['slug']] ?? 0], $rows);
            })
            ->resolve($request));
    }

    /**
     * How many times an overlay link loaded each of these overlays, keyed by
     * slug. This is what says an overlay is used on stream: view_count only
     * counts the public preview page, which a private overlay (every product
     * install) never has.
     *
     * One load is one render call, so an OBS browser source refresh or a
     * scene switch that reloads it counts again. The designer's preview token
     * is left out: its frame renders through the same path every time the
     * designer opens (see ProductDesigner::TOKEN_PURPOSE). The log is pruned
     * at 90 days, so this is loads in the last 90 days.
     *
     * @param  list<string>  $slugs
     * @return array<string, int>
     */
    private function streamLoads(array $slugs): array
    {
        if ($slugs === []) {
            return [];
        }

        return $this->streamLoadLogs($slugs)
            ->groupBy('overlay_access_logs.template_slug')
            ->selectRaw('overlay_access_logs.template_slug, count(*) as loads')
            ->pluck('loads', 'template_slug')
            ->map(fn ($count) => (int) $count)
            ->all();
    }

    /**
     * The access log rows that count as stream loads: loads through an overlay
     * link, never the designer's preview token. See streamLoads().
     *
     * @param  list<string>  $slugs
     */
    private function streamLoadLogs(array $slugs): Builder
    {
        return DB::table('overlay_access_logs')
            ->join('overlay_access_tokens', 'overlay_access_tokens.id', '=', 'overlay_access_logs.token_id')
            ->whereIn('overlay_access_logs.template_slug', $slugs)
            ->where(fn ($query) => $query
                ->whereNull('overlay_access_tokens.metadata->purpose')
                ->orWhere('overlay_access_tokens.metadata->purpose', '!=', ProductDesigner::TOKEN_PURPOSE));
    }

    /**
     * Everything the public preview shows, for any template, public or not.
     * Admins see private overlays too; the privacy policy says so (section 4).
     * No view is recorded: view_count is a public-interest metric.
     */
    public function show(OverlayTemplate $template, OverlayShareService $share): Response
    {
        $template->load('owner:id,name,twitch_id');

        $forksCount = $template->forks()->count();
        $controlsCount = $template->controls()->count();
        $eventMappingsCount = $template->eventMappings()->count();
        $revisionsCount = $template->revisions()->count();

        $loads = $this->streamLoadLogs([$template->slug])
            ->selectRaw('count(*) as loads, max(overlay_access_logs.accessed_at) as last_load')
            ->first();

        return Inertia::render('admin/templates/show', [
            'streamLoads' => (int) $loads->loads,
            'lastStreamLoad' => $loads->last_load ? Carbon::parse($loads->last_load)->toISOString() : null,
            'template' => $template,
            'share' => $share->document($template),
            'forksCount' => $forksCount,
            'controlsCount' => $controlsCount,
            'eventMappingsCount' => $eventMappingsCount,
            'revisionsCount' => $revisionsCount,
        ]);
    }

    public function update(Request $request, OverlayTemplate $template): RedirectResponse
    {
        $request->validate(['is_public' => 'required|boolean']);

        // Hiding a shared overlay is a moderation decision and comes with a
        // removal notice to its owner; making one public does not.
        $oldValue = $template->is_public;
        $hiding = $oldValue && ! $request->boolean('is_public');
        $reason = $hiding ? RemovalNotices::validateReason($request) : null;

        DB::transaction(function () use ($request, $template, $oldValue, $hiding, $reason) {
            $template->update(['is_public' => $request->boolean('is_public')]);

            if ($hiding && $template->owner) {
                RemovalNotices::send($template->owner, 'hidden', self::subject($template), $reason['rule'], $reason['facts']);
            }

            $this->audit->log($request->user(), 'template.visibility_changed', 'OverlayTemplate', $template->id, [
                'slug' => $template->slug,
                'from' => $oldValue,
                'to' => $request->boolean('is_public'),
                'rule' => $reason['rule'] ?? null,
            ], $request);
        });

        return back()->with('message', 'Template updated.');
    }

    public function destroy(Request $request, OverlayTemplate $template): RedirectResponse
    {
        $reason = RemovalNotices::validateReason($request);

        try {
            DB::transaction(function () use ($request, $template, $reason) {
                $this->audit->log($request->user(), 'template.deleted', 'OverlayTemplate', $template->id, [
                    'slug' => $template->slug,
                    'name' => $template->name,
                    'owner_id' => $template->owner_id,
                    'rule' => $reason['rule'],
                ], $request);

                if ($template->owner) {
                    RemovalNotices::send($template->owner, 'removed', self::subject($template), $reason['rule'], $reason['facts']);
                }

                $template->delete();
            });
        } catch (Exception $e) {
            return back()->withErrors(['template' => $e->getMessage()]);
        }

        return redirect()->route('admin.templates.index')->with('message', 'Template deleted.');
    }

    /**
     * What the owner calls it: 'your alert "Neon Follow"'.
     */
    private static function subject(OverlayTemplate $template): string
    {
        $noun = match ($template->type) {
            'alert' => 'alert',
            'block' => 'block',
            default => 'overlay',
        };

        return 'your '.$noun.' "'.$template->name.'"';
    }
}
