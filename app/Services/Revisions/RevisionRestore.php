<?php

namespace App\Services\Revisions;

use App\Models\OverlayControl;
use App\Models\OverlayRevision;
use App\Models\OverlayTemplate;
use App\Models\RecipeInstance;
use Illuminate\Support\Facades\DB;

/**
 * Puts an overlay back the way one of its revisions has it, WordPress style:
 * everything the streamer made comes back, no exceptions. The source, the
 * metadata (a Builder overlay's layout), the values the streamer sets, and
 * the control list itself: a control deleted since comes back, one added
 * since goes.
 *
 * Live data is not something the streamer made, so a restore never touches
 * it: a live-state control keeps its value (and a running timer keeps
 * running), one the restored state lacks is never deleted, and one it has
 * that is gone now comes back with its default, never an old value.
 *
 * A `snapshot` of the current state is written first (when anything changed
 * since the latest revision, values included), and the restore is a revision
 * of its own, so a restore is undone by restoring the revision before it.
 * See docs/private/product-versioning.md, section 8.
 *
 * Restoring a state based on an older version of its product is the
 * downgrade: a one-overlay install points back at that version.
 */
class RevisionRestore
{
    public const SNAPSHOT_NOTE = 'Before a restore';

    public const RESTORE_NOTE = 'Restored an earlier version';

    public function __construct(private readonly OverlayRevisions $revisions) {}

    /**
     * @param  string|null  $compiledCss  The Tailwind CSS for the restored source. It
     *                                    is compiled in the browser, as on every save, so the caller sends it.
     */
    public function restore(OverlayTemplate $template, OverlayRevision $revision, ?string $compiledCss): OverlayRevision
    {
        return DB::transaction(function () use ($template, $revision, $compiledCss): OverlayRevision {
            $this->revisions->record($template, 'snapshot', self::SNAPSHOT_NOTE);

            $this->revisions->as('restore', function () use ($template, $revision, $compiledCss): void {
                $this->restoreSource($template, $revision, $compiledCss);
                $this->restoreControls($template, $revision);

                // Always a revision, even when nothing differed: the history
                // should say a restore happened.
                $this->revisions->basedOn($template->id, $revision->product_version_id);
            }, self::RESTORE_NOTE, $revision->edited);

            $this->pointInstallAt($template, $revision);

            return $template->revisions()->latest('id')->firstOrFail();
        });
    }

    private function restoreSource(OverlayTemplate $template, OverlayRevision $revision, ?string $compiledCss): void
    {
        foreach (OverlayRevisions::SOURCE_FIELDS as $field) {
            $template->setAttribute($field, $revision->getAttribute($field));
        }

        $template->metadata = $revision->metadata;
        $template->compiled_css = $compiledCss;
        $template->template_tags = $template->extractTemplateTags($template->owner?->foreachCaps() ?? []);
        $template->save();
    }

    private function restoreControls(OverlayTemplate $template, OverlayRevision $revision): void
    {
        $current = OverlayControl::where('overlay_template_id', $template->id)->get()
            ->keyBy(fn (OverlayControl $control) => self::identity($control->key, $control->source));

        $wanted = collect($revision->controls)
            ->keyBy(fn (array $row) => self::identity($row['key'], $row['source'] ?? null));

        // Removals first, so a control coming back can never collide with one leaving.
        foreach ($current as $identity => $control) {
            if (! $wanted->has($identity) && ! OverlayRevisions::isLiveState($control)) {
                $control->delete();
            }
        }

        foreach ($wanted as $identity => $row) {
            $this->restoreControl($template, $current->get($identity), $row);
        }
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function restoreControl(OverlayTemplate $template, ?OverlayControl $control, array $row): void
    {
        $isNew = $control === null;
        $control ??= new OverlayControl;

        $config = is_array($row['config'] ?? null) ? $row['config'] : null;

        // A timer's run state lives in its config. It is live, so it stays.
        if (! $isNew && is_array($control->config)) {
            $runtime = array_intersect_key($control->config, array_flip(OverlayRevisions::TIMER_RUNTIME_KEYS));
            if ($runtime !== []) {
                $config = ($config ?? []) + $runtime;
            }
        }

        $control->forceFill([
            'overlay_template_id' => $template->id,
            'user_id' => $isNew ? $template->owner_id : $control->user_id,
            'key' => $row['key'],
            'label' => $row['label'] ?? null,
            'description' => $row['description'] ?? null,
            'type' => $row['type'],
            'config' => $config,
            'sort_order' => $row['sort_order'] ?? 0,
            'source' => $row['source'] ?? null,
            'source_managed' => (bool) ($row['source_managed'] ?? false),
        ]);

        if (array_key_exists('value', $row)) {
            $control->value = $row['value'];
        } elseif ($isNew) {
            $control->value = self::defaultValue($row);
        }

        $control->save();
    }

    /**
     * What a live-state control starts at when a restore brings it back.
     *
     * @param  array<string, mixed>  $row
     */
    private static function defaultValue(array $row): ?string
    {
        if ($row['type'] === 'counter') {
            return (string) ($row['config']['reset_value'] ?? 0);
        }

        return null;
    }

    /**
     * The downgrade: restoring a state based on another version of its
     * product (the "Before the upgrade" revision) points the install back at
     * that version. Only for a product with one overlay: with several,
     * restoring one does not move the install (the product page's "Back to
     * version N" restores them together).
     */
    private function pointInstallAt(OverlayTemplate $template, OverlayRevision $revision): void
    {
        $recipeId = $revision->productVersion?->recipe_id;
        if ($recipeId === null) {
            return;
        }

        $instance = RecipeInstance::where('user_id', $template->owner_id)->get()
            ->first(fn (RecipeInstance $instance) => in_array($template->id, array_map('intval', array_values($instance->primitive_map['overlays'] ?? [])), true));

        if ($instance === null || count($instance->primitive_map['overlays'] ?? []) !== 1 || $instance->recipe_id === $recipeId) {
            return;
        }

        $instance->recipe_id = $recipeId;
        $instance->save();
    }

    private static function identity(string $key, ?string $source): string
    {
        return ($source ?? '').'|'.$key;
    }
}
