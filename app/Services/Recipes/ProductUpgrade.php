<?php

namespace App\Services\Recipes;

use App\Models\OverlayControl;
use App\Models\OverlayRevision;
use App\Models\OverlayTemplate;
use App\Models\ProductVersion;
use App\Models\Recipe;
use App\Models\RecipeInstance;
use App\Services\Revisions\OverlayRevisions;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Moves a product install to a newer version. An UNEDITED overlay is
 * rewritten in place: same row, same slug, so the OBS browser source keeps
 * working. A snapshot comes first ("Before the upgrade to version N"), then
 * the new version's source, its control list (added, removed, redefined),
 * and the streamer's style: a value carries over only when its key exists in
 * both versions, with the same type, and is still allowed. Expressions are
 * recipe logic and never carry. The install then points at the new version.
 *
 * Left alone, always: Lists, integration settings, live data (a live-state
 * control keeps its value and is never deleted), ingredient answers and
 * alert trigger mappings (they point at template ids, which writing in place
 * keeps). See docs/private/product-versioning.md, section 5.
 *
 * An EDITED overlay is section 6 and not built yet: plan() reports it and
 * upgrade() refuses it.
 */
class ProductUpgrade
{
    /** The value fell back to the new version's default because... */
    public const REASON_REMOVED = 'removed';

    public const REASON_TYPE_CHANGED = 'type_changed';

    public const REASON_NOT_ALLOWED = 'not_allowed';

    public function __construct(private readonly OverlayRevisions $revisions) {}

    /**
     * What an upgrade would do, for the confirm dialog. Writes nothing.
     *
     * @return array{from: int, to: int, entry: array<string, mixed>|null, overlays: list<array{ref: string, name: string, edited: bool, carried: list<string>, reset: list<array{label: string, reason: string}>}>}
     */
    public function plan(RecipeInstance $instance, Recipe $to): array
    {
        $overlays = [];

        foreach ($this->overlayPairs($instance, $to) as $ref => [$template, $shipped]) {
            if ($template === null) {
                continue;
            }

            $diff = self::controlDiff($this->currentControls($template), $shipped['controls']);

            $overlays[] = [
                'ref' => $ref,
                'name' => $template->name,
                'edited' => self::isEdited($template),
                'carried' => array_values(array_map(fn (array $c) => $c['label'], array_filter($diff, fn (array $c) => $c['action'] === 'carry'))),
                'reset' => array_values(array_map(
                    fn (array $c) => ['label' => $c['label'], 'reason' => $c['reason']],
                    array_filter($diff, fn (array $c) => $c['reason'] !== null),
                )),
            ];
        }

        $entry = collect($to->manifest['changelog'] ?? [])->firstWhere('version', $to->version);

        return [
            'from' => $instance->recipe->version,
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

        $pairs = $this->overlayPairs($instance, $to);

        foreach ($pairs as [$template]) {
            if ($template !== null && self::isEdited($template)) {
                throw new RuntimeException('An edited overlay installs the new version next to it. Not built yet (V7).');
            }
        }

        return DB::transaction(function () use ($instance, $to, $pairs): RecipeInstance {
            foreach ($pairs as $ref => [$template, $shipped]) {
                if ($template === null) {
                    continue;
                }

                // Named after the version it captures, even for an overlay
                // with no history before it, so restoring it is the way back.
                $this->revisions->record($template, 'snapshot', "Before the upgrade to version {$to->version}", null, ProductVersion::where('slug', $to->slug)
                    ->where('version', $instance->recipe->version)
                    ->where('overlay_ref', $ref)
                    ->value('id'));

                $this->revisions->as('upgrade', function () use ($template, $shipped, $to, $ref): void {
                    $this->writeInPlace($template, $shipped);
                    $this->revisions->basedOn($template->id, ProductVersion::where('slug', $to->slug)
                        ->where('version', $to->version)
                        ->where('overlay_ref', $ref)
                        ->value('id'));
                }, "Overlabels update: version {$to->version}", false);
            }

            $instance->recipe_id = $to->id;
            $instance->save();

            return $instance->refresh();
        });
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
