<?php

namespace App\Services\Recipes;

use App\Models\EventTemplateMapping;
use App\Models\ExternalEventTemplateMapping;
use App\Models\OverlayControl;
use App\Models\OverlayRevision;
use App\Models\OverlayTemplate;
use App\Models\ProductInstall;
use App\Models\ProductVersion;
use App\Models\Recipe;
use App\Models\RecipeInstance;
use App\Services\Revisions\OverlayRevisions;
use App\Services\Revisions\RevisionRestore;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Moves a product install to a newer version, deciding per overlay.
 *
 * An UNEDITED overlay is rewritten in place: same row, same slug, so the OBS
 * browser source keeps working. A snapshot comes first ("Before the upgrade
 * to version N"), then the new version's source, its control list (added,
 * removed, redefined), and the streamer's style: a value carries over only
 * when its key exists in both versions, with the same type, and is still
 * allowed. Expressions are recipe logic and never carry. Section 5.
 *
 * An EDITED overlay is left exactly as it is, still on its OBS link. The new
 * version installs next to it, clean, with the product's defaults; the old
 * one leaves the install (an uninstall never takes it), renamed "<name> (your
 * edited version N)", and keeps its alert mappings, so what fires on stream
 * does not change. The new alert arrives unassigned. Section 6.
 *
 * Either way the install then points at the new version. Left alone, always:
 * Lists, integration settings, live data (a live-state control keeps its value
 * and is never deleted), ingredient answers and alert trigger mappings. See
 * docs/private/product-versioning.md.
 */
class ProductUpgrade
{
    /** The value fell back to the new version's default because... */
    public const REASON_REMOVED = 'removed';

    public const REASON_TYPE_CHANGED = 'type_changed';

    public const REASON_NOT_ALLOWED = 'not_allowed';

    public function __construct(
        private readonly OverlayRevisions $revisions,
        private readonly RevisionRestore $restore,
    ) {}

    /** The snapshot an upgrade keeps of each overlay it rewrites. "Back to version N" finds them by it. */
    public static function snapshotNote(int $to): string
    {
        return "Before the upgrade to version {$to}";
    }

    /** What an edited overlay is renamed to when the new version installs next to it. */
    public static function editedName(string $name, int $version): string
    {
        return "{$name} (your edited version {$version})";
    }

    /**
     * What an upgrade would do, for the confirm dialog. Writes nothing.
     *
     * @return array{from: int, to: int, entry: array<string, mixed>|null, overlays: list<array{ref: string, name: string, type: string, edited: bool, added: bool, new_name: string, kept_as: string|null, carried: list<string>, reset: list<array{label: string, reason: string}>}>}
     */
    public function plan(RecipeInstance $instance, Recipe $to): array
    {
        $from = $instance->recipe->version;
        $overlays = [];

        foreach ($this->overlayPairs($instance, $to) as $ref => [$template, $shipped]) {
            $newName = (string) ($shipped['fields']['name'] ?? $ref);
            $edited = $template !== null && self::isEdited($template);
            $diff = $template !== null && ! $edited
                ? self::controlDiff($this->currentControls($template), $shipped['controls'])
                : [];

            $overlays[] = [
                'ref' => $ref,
                'name' => $template->name ?? $newName,
                'type' => (string) ($template->type ?? $shipped['fields']['type'] ?? 'static'),
                'edited' => $edited,
                // A version can add an overlay the install never had.
                'added' => $template === null,
                'new_name' => $newName,
                'kept_as' => $edited ? self::editedName($template->name, $from) : null,
                'carried' => array_values(array_map(fn (array $c) => $c['label'], array_filter($diff, fn (array $c) => $c['action'] === 'carry'))),
                'reset' => array_values(array_map(
                    fn (array $c) => ['label' => $c['label'], 'reason' => $c['reason']],
                    array_filter($diff, fn (array $c) => $c['reason'] !== null),
                )),
            ];
        }

        $entry = collect($to->manifest['changelog'] ?? [])->firstWhere('version', $to->version);

        return [
            'from' => $from,
            'to' => $to->version,
            'entry' => $entry,
            'overlays' => $overlays,
        ];
    }

    public function upgrade(RecipeInstance $instance, Recipe $to): RecipeInstance
    {
        if ($to->slug !== $instance->recipe->slug || $to->version <= $instance->recipe->version) {
            throw new RuntimeException("Cannot move '{$instance->recipe->slug}' v{$instance->recipe->version} to '{$to->slug}' v{$to->version}.");
        }

        $from = $instance->recipe->version;
        $pairs = $this->overlayPairs($instance, $to);
        // Decided before anything is written: writing changes what is latest.
        $edited = array_map(fn (array $pair) => $pair[0] !== null && self::isEdited($pair[0]), $pairs);

        return DB::transaction(function () use ($instance, $to, $from, $pairs, $edited): RecipeInstance {
            $map = $instance->primitive_map ?? [];
            $installed = [];

            foreach ($pairs as $ref => [$template, $shipped]) {
                $versionId = $this->versionId($to->slug, $to->version, $ref);

                if ($template !== null && ! $edited[$ref]) {
                    // Named after the version it captures, even for an overlay
                    // with no history before it, so restoring it is the way back.
                    // Always written: an overlay unchanged since its install is
                    // a duplicate of that revision, and still the state to go
                    // back to ("Back to version N" looks for this note).
                    $this->revisions->record($template, 'snapshot', self::snapshotNote($to->version), null, $this->versionId($to->slug, $from, $ref), always: true);

                    $this->revisions->as('upgrade', function () use ($template, $shipped, $versionId): void {
                        $this->writeInPlace($template, $shipped);
                        $this->revisions->basedOn($template->id, $versionId);
                    }, "Overlabels update: version {$to->version}", false);

                    continue;
                }

                $new = $this->revisions->as('upgrade', function () use ($instance, $shipped, $versionId): OverlayTemplate {
                    $new = RecipeInstaller::createOverlay($instance->user, $shipped);
                    $this->revisions->basedOn($new->id, $versionId);

                    return $new;
                }, "Overlabels update: version {$to->version}", false);

                if ($template !== null) {
                    $map = $this->release($template, $from, $map);
                }

                $map['overlays'][$ref] = $new->id;
                $installed[$ref] = $new;
            }

            $this->targetNewOverlays($to->manifest, $map, $installed);
            $this->countLoads($instance, $installed);

            $instance->primitive_map = $map;
            $instance->recipe_id = $to->id;
            $instance->save();

            return $instance->refresh();
        });
    }

    /**
     * "Back to version N" for a product with several overlays: restores every
     * overlay's "Before the upgrade" revision together and points the install
     * back. Null when there is nothing to go back to: a one-overlay product
     * goes back from its overlay's history, and an install where an overlay
     * took the edited path has no pre-upgrade state for the new one (the
     * streamer's own version is still in their overlay list).
     *
     * @return array{to: int, snapshots: array<int, OverlayRevision>, recipe: Recipe}|null
     */
    public function backPlan(RecipeInstance $instance): ?array
    {
        $overlayIds = array_map('intval', array_values($instance->primitive_map['overlays'] ?? []));
        if (count($overlayIds) < 2) {
            return null;
        }

        $snapshots = [];
        $recipeId = null;

        foreach ($overlayIds as $id) {
            $snapshot = OverlayRevision::where('overlay_template_id', $id)
                ->where('author', 'snapshot')
                ->where('note', self::snapshotNote($instance->recipe->version))
                ->latest('id')
                ->first();
            $snapshotRecipe = $snapshot?->productVersion?->recipe_id;

            if ($snapshotRecipe === null || ($recipeId !== null && $snapshotRecipe !== $recipeId)) {
                return null;
            }

            $snapshots[$id] = $snapshot;
            $recipeId = $snapshotRecipe;
        }

        $recipe = Recipe::find($recipeId);

        return $recipe === null || $recipe->version >= $instance->recipe->version
            ? null
            : ['to' => $recipe->version, 'snapshots' => $snapshots, 'recipe' => $recipe];
    }

    public function back(RecipeInstance $instance): RecipeInstance
    {
        $plan = $this->backPlan($instance);
        if ($plan === null) {
            throw new RuntimeException('There is no earlier version of every overlay to go back to.');
        }

        return DB::transaction(function () use ($instance, $plan): RecipeInstance {
            foreach ($plan['snapshots'] as $templateId => $snapshot) {
                // A product overlay is installed with no compiled Tailwind CSS,
                // so its restore has none either.
                $this->restore->restore(OverlayTemplate::findOrFail($templateId), $snapshot, null);
            }

            $instance->recipe_id = $plan['recipe']->id;
            $instance->save();

            return $instance->refresh();
        });
    }

    /**
     * The edited overlay leaves the install: out of its ledger, renamed, and
     * its trigger mappings out of the ledger with it, so an uninstall never
     * takes the overlay or what fires it.
     *
     * @param  array<string, mixed>  $map
     * @return array<string, mixed>
     */
    private function release(OverlayTemplate $template, int $from, array $map): array
    {
        $template->name = self::editedName($template->name, $from);
        $template->save();

        $twitch = EventTemplateMapping::where('template_id', $template->id)->pluck('id')->all();
        $external = ExternalEventTemplateMapping::where('overlay_template_id', $template->id)->pluck('id')->all();

        foreach (['twitch' => $twitch, 'external' => $external] as $kind => $ids) {
            if (isset($map['alert_triggers'][$kind])) {
                $map['alert_triggers'][$kind] = array_filter(
                    $map['alert_triggers'][$kind],
                    fn ($id) => ! in_array((int) $id, $ids, true),
                );
            }
        }

        return $map;
    }

    /**
     * The manifest's alert targets, for the overlays this upgrade installed.
     * Only ever adds: an alert that fired on the streamer's edited overlay
     * keeps firing there too, because that is still what OBS shows.
     *
     * @param  array<string, mixed>  $manifest
     * @param  array<string, mixed>  $map
     * @param  array<string, OverlayTemplate>  $installed
     */
    private function targetNewOverlays(array $manifest, array $map, array $installed): void
    {
        if ($installed === []) {
            return;
        }

        foreach ($manifest['installs']['alert_targets'] ?? [] as $target) {
            $refs = [$target['alert'], ...$target['overlays']];
            if (array_intersect($refs, array_keys($installed)) === []) {
                continue;
            }

            $alert = OverlayTemplate::find($map['overlays'][$target['alert']] ?? null);
            $ids = array_values(array_filter(array_map(fn (string $ref) => $map['overlays'][$ref] ?? null, $target['overlays'])));

            $alert?->targetStaticOverlays()->syncWithoutDetaching(array_map('intval', $ids));
        }
    }

    /**
     * "Active" counts a load of any static overlay the install made: the new
     * one, and the edited one OBS may still show.
     *
     * @param  array<string, OverlayTemplate>  $installed
     */
    private function countLoads(RecipeInstance $instance, array $installed): void
    {
        $static = array_values(array_map(fn (OverlayTemplate $t) => $t->id, array_filter($installed, fn (OverlayTemplate $t) => $t->type === 'static')));
        if ($static === []) {
            return;
        }

        foreach (ProductInstall::where('recipe_instance_id', $instance->id)->whereNull('uninstalled_at')->get() as $row) {
            $row->static_overlay_ids = array_values(array_unique([...($row->static_overlay_ids ?? []), ...$static]));
            $row->save();
        }
    }

    private function versionId(string $slug, int $version, string $ref): ?int
    {
        return ProductVersion::where('slug', $slug)->where('version', $version)->where('overlay_ref', $ref)->value('id');
    }

    /**
     * Each overlay of the new version, paired with the install's overlay of
     * the same ref (null when this version adds one) and what it ships,
     * filled with the install's ingredient answers.
     *
     * @return array<string, array{0: OverlayTemplate|null, 1: array{fields: array<string, mixed>, controls: list<array<string, mixed>>}}>
     */
    private function overlayPairs(RecipeInstance $instance, Recipe $to): array
    {
        $answers = $instance->ingredients ?? [];
        $pairs = [];

        foreach ($to->manifest['installs']['overlays'] ?? [] as $overlay) {
            $ref = $overlay['ref'];
            $document = ProductVersion::where('slug', $to->slug)
                ->where('version', $to->version)
                ->where('overlay_ref', $ref)
                ->value('document');

            if ($document === null) {
                throw new RuntimeException("Version {$to->version} of '{$to->slug}' has no stored document for '{$ref}'. Run recipes:sync.");
            }

            $templateId = $instance->primitive_map['overlays'][$ref] ?? null;
            $template = $templateId ? OverlayTemplate::find($templateId) : null;

            $pairs[$ref] = [$template, RecipeInstaller::overlayFromDocument($document, $answers)];
        }

        return $pairs;
    }

    /**
     * @param  array{fields: array<string, mixed>, controls: list<array<string, mixed>>}  $shipped
     */
    private function writeInPlace(OverlayTemplate $template, array $shipped): void
    {
        // The source and the alert's own settings. Name, description and
        // whether it is public stay the streamer's.
        // A field the document leaves out gets what a fresh install gets: the
        // column default (0 for the TTS delay, null for the rest).
        foreach (['head', 'html', 'css', 'tts_message', 'chat_message', 'alert_sound_url'] as $field) {
            $template->setAttribute($field, $shipped['fields'][$field] ?? null);
        }
        $template->tts_delay_ms = $shipped['fields']['tts_delay_ms'] ?? 0;
        $template->template_tags = $template->extractTemplateTags($template->owner?->foreachCaps() ?? []);
        $template->save();

        $current = $this->currentControls($template);
        $diff = self::controlDiff($current, $shipped['controls']);

        foreach ($diff as $change) {
            /** @var OverlayControl|null $control */
            $control = $change['control'];

            if ($change['action'] === 'remove') {
                $control?->delete();

                continue;
            }

            if ($change['action'] === 'keep_live_unused') {
                continue;
            }

            $row = $change['shipped'];
            $isNew = $control === null;
            $control ??= new OverlayControl;

            $config = is_array($row['config'] ?? null) ? $row['config'] : null;
            if (! $isNew && $row['type'] === 'timer' && is_array($control->config)) {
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
            ]);

            if ($isNew) {
                $control->source = null;
                $control->source_managed = false;
            }

            if ($change['action'] !== 'carry') {
                $control->value = isset($row['value']) ? OverlayControl::sanitizeValue($row['type'], $row['value']) : null;
            }

            $control->save();
        }
    }

    /**
     * What happens to every control, old and new. Pure, so the dialog and the
     * write cannot disagree.
     *
     * - carry: same key, same type, value still allowed (a live-state control
     *   of the same type always keeps its value).
     * - default: the new version's default, with the reason when the streamer
     *   had a value of their own that could not come along.
     * - remove: the new version dropped it (reason `removed`).
     * - keep_live_unused: dropped, but it holds live data, which is never deleted.
     *
     * @param  array<string, OverlayControl>  $current  keyed by control key
     * @param  list<array<string, mixed>>  $shipped
     * @return list<array{action: string, label: string, reason: string|null, control: OverlayControl|null, shipped: array<string, mixed>|null}>
     */
    public static function controlDiff(array $current, array $shipped): array
    {
        $changes = [];
        $shippedKeys = [];

        foreach ($shipped as $row) {
            $shippedKeys[$row['key']] = true;
            $control = $current[$row['key']] ?? null;
            $label = (string) ($row['label'] ?? $row['key']);

            if ($control === null || $row['type'] === 'expression') {
                $changes[] = ['action' => 'default', 'label' => $label, 'reason' => null, 'control' => $control, 'shipped' => $row];

                continue;
            }

            if ($control->type !== $row['type']) {
                $changes[] = ['action' => 'default', 'label' => $label, 'reason' => self::REASON_TYPE_CHANGED, 'control' => $control, 'shipped' => $row];

                continue;
            }

            $allowed = OverlayRevisions::isLiveState($control)
                || self::valueAllowed($row['type'], $control->value, is_array($row['config'] ?? null) ? $row['config'] : []);

            $changes[] = $allowed
                ? ['action' => 'carry', 'label' => $label, 'reason' => null, 'control' => $control, 'shipped' => $row]
                : ['action' => 'default', 'label' => $label, 'reason' => self::REASON_NOT_ALLOWED, 'control' => $control, 'shipped' => $row];
        }

        foreach ($current as $key => $control) {
            if (isset($shippedKeys[$key])) {
                continue;
            }

            $changes[] = OverlayRevisions::isLiveState($control)
                ? ['action' => 'keep_live_unused', 'label' => (string) ($control->label ?? $key), 'reason' => null, 'control' => $control, 'shipped' => null]
                : ['action' => 'remove', 'label' => (string) ($control->label ?? $key), 'reason' => self::REASON_REMOVED, 'control' => $control, 'shipped' => null];
        }

        return $changes;
    }

    /**
     * Is this value still one the new version's control accepts: one of its
     * choices, inside its min and max.
     *
     * @param  array<string, mixed>  $config
     */
    public static function valueAllowed(string $type, ?string $value, array $config): bool
    {
        if ($value === null) {
            return true;
        }

        if (is_array($config['choices'] ?? null) && $config['choices'] !== []) {
            $choices = array_map(fn ($choice) => is_array($choice) ? (string) ($choice['value'] ?? '') : (string) $choice, $config['choices']);

            return in_array($value, $choices, true);
        }

        if (in_array($type, ['number', 'counter'], true) && is_numeric($value)) {
            if (isset($config['min']) && is_numeric($config['min']) && (float) $value < (float) $config['min']) {
                return false;
            }
            if (isset($config['max']) && is_numeric($config['max']) && (float) $value > (float) $config['max']) {
                return false;
            }
        }

        return true;
    }

    /** By authorship, never by comparing text: its latest revision says. */
    public static function isEdited(OverlayTemplate $template): bool
    {
        return (bool) OverlayRevision::where('overlay_template_id', $template->id)->latest('id')->value('edited');
    }

    /**
     * @return array<string, OverlayControl>
     */
    private function currentControls(OverlayTemplate $template): array
    {
        return OverlayControl::where('overlay_template_id', $template->id)
            ->whereNull('source')
            ->get()
            ->keyBy('key')
            ->all();
    }
}
