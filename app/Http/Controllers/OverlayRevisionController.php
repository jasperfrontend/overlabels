<?php

namespace App\Http\Controllers;

use App\Events\TemplateUpdated;
use App\Models\OverlayRevision;
use App\Models\OverlayTemplate;
use App\Services\HtmlSanitizationService;
use App\Services\Revisions\OverlayRevisions;
use App\Services\Revisions\RevisionRestore;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * The History tab in the overlay editor: the list, one revision's source for
 * its preview, and Restore. Owner only, like the editor itself.
 */
class OverlayRevisionController extends Controller
{
    public function index(Request $request, OverlayTemplate $template, OverlayRevisions $revisions): JsonResponse
    {
        abort_unless($template->owner_id === $request->user()->id, 403);

        $now = hash('sha256', json_encode($revisions->stateOf($template), JSON_THROW_ON_ERROR));

        $rows = $template->revisions()
            ->with('productVersion:id,version')
            ->select(['id', 'overlay_template_id', 'author', 'edited', 'product_version_id', 'note', 'state_hash', 'created_at'])
            ->selectRaw('jsonb_array_length(controls) as controls_count')
            ->orderByDesc('id')
            ->get()
            ->map(fn (OverlayRevision $revision) => [
                'id' => $revision->id,
                'author' => $revision->author,
                'note' => $revision->note,
                'edited' => $revision->edited,
                'version' => $revision->productVersion?->version,
                'controls_count' => (int) $revision->getAttribute('controls_count'),
                'created_at' => $revision->created_at?->timestamp,
                'is_current' => $revision->state_hash === $now,
            ]);

        return response()->json(['revisions' => $rows]);
    }

    public function show(Request $request, OverlayTemplate $template, OverlayRevision $revision): JsonResponse
    {
        abort_unless($template->owner_id === $request->user()->id, 403);

        return response()->json([
            'head' => $revision->head ?? '',
            'html' => $revision->html ?? '',
            'css' => $revision->css ?? '',
            'controls' => $revision->controls,
        ]);
    }

    public function restore(Request $request, OverlayTemplate $template, OverlayRevision $revision, RevisionRestore $restore): RedirectResponse|JsonResponse
    {
        abort_unless($template->owner_id === $request->user()->id, 403);

        $validated = $request->validate(['compiled_css' => 'nullable|string']);
        $compiledCss = HtmlSanitizationService::sanitizeTemplateFields(['compiled_css' => $validated['compiled_css'] ?? null])['compiled_css'];

        $restored = $restore->restore($template, $revision, $compiledCss);

        // Open overlays reload, as after a save.
        if ($request->user()->twitch_id) {
            TemplateUpdated::dispatch($template->slug, $request->user()->twitch_id);
        }

        // The History tab asks over JSON and reloads the editor itself, so it
        // can come back to #tab-history, which a redirect would drop.
        if ($request->wantsJson()) {
            return response()->json(['revision' => $restored->id]);
        }

        return redirect()->route('templates.edit', $template);
    }
}
