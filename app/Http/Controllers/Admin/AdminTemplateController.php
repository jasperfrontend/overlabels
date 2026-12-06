<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\OverlayTemplate;
use App\Notifications\RemovalNotices;
use App\Services\AdminAuditService;
use App\Services\OverlayShareService;
use App\Support\ProductDesigner;
use Exception;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class AdminTemplateController extends Controller
{
    public function __construct(private readonly AdminAuditService $audit) {}

    public function index(Request $request): Response
    {
        $query = OverlayTemplate::with('owner:id,name,twitch_id');

        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('slug', 'like', "%{$search}%");
            });
        }

        if ($type = $request->input('type')) {
            $query->where('type', $type);
        }

        if ($request->has('is_public')) {
            $query->where('is_public', $request->boolean('is_public'));
        }

        if ($owner = $request->input('owner')) {
            $query->whereHas('owner', function ($q) use ($owner) {
                $q->where('name', 'like', "%{$owner}%")
                    ->orWhere('twitch_id', 'like', "%{$owner}%");
            });
        }

        $templates = $query->latest()->paginate(25)->withQueryString();

        $loads = $this->streamLoads($templates->getCollection()->pluck('slug')->all());
        $templates->through(fn (OverlayTemplate $template) => $template->setAttribute('stream_loads', $loads[$template->slug] ?? 0));

        return Inertia::render('admin/templates/index', [
            'templates' => $templates,
            'filters' => $request->only(['search', 'type', 'is_public', 'owner']),
        ]);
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

        return DB::table('overlay_access_logs')
            ->join('overlay_access_tokens', 'overlay_access_tokens.id', '=', 'overlay_access_logs.token_id')
            ->whereIn('overlay_access_logs.template_slug', $slugs)
            ->where(fn ($query) => $query
                ->whereNull('overlay_access_tokens.metadata->purpose')
                ->orWhere('overlay_access_tokens.metadata->purpose', '!=', ProductDesigner::TOKEN_PURPOSE))
            ->groupBy('overlay_access_logs.template_slug')
            ->selectRaw('overlay_access_logs.template_slug, count(*) as loads')
            ->pluck('loads', 'template_slug')
            ->map(fn ($count) => (int) $count)
            ->all();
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

        return Inertia::render('admin/templates/show', [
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
