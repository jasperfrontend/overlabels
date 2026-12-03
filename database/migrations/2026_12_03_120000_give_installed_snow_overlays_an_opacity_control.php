<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Give every UNEDITED install of Snow Overlay for OBS the Opacity control.
 *
 * On 2026-12-03 the snow got an Opacity slider in its designer: one line of
 * CSS on `.ol-snow` (`opacity: [[[c:opacity]]]%`) and a number control,
 * 0-100. A fresh install gets both from the overlay document. An existing
 * install does not, so its designer would show a slider that moves nothing.
 *
 * Same rule as the 2026-11-20 palette move: an install is upgraded only when
 * its stylesheet is still exactly what shipped on 2026-11-27. Anything else is
 * somebody's own work and is left alone, logged by install id. Each upgraded
 * install, all or nothing:
 *  - css replaced with the stylesheet that binds opacity, and `c:opacity`
 *    added to the template_tags allowlist;
 *  - the Opacity control at 100, placed after Gradient angle as a fresh
 *    install places it (the controls below it move down one).
 * The snow renders exactly as before: 100 is fully opaque.
 *
 * Flake colors are NOT touched. New installs start with no color, but every
 * existing install already has the colors its owner sees on stream.
 *
 * Every value is frozen here: reading the recipe on disk would install
 * whatever the document says on the day this runs.
 */
return new class extends Migration
{
    private const RECIPE_SLUG = 'snow-overlay';

    private const OVERLAY_REF = 'snow';

    /** sha256 of the stylesheet as installed from 2026-11-27 (31dec75b). */
    private const OLD_CSS_SHA256 = '38e043e658ff169cb979ca1aa934c5499374904353b6c9a7ff38a97d5bb27dec';

    private const TAG = 'c:opacity';

    /** Where a fresh install puts it: right after gradient_angle (4). */
    private const SORT_ORDER = 5;

    private const CONTROL = [
        'key' => 'opacity',
        'label' => 'Opacity',
        'description' => 'How see-through the whole snowfall is, in percent. 100 is as the colors make it; lower fades every flake on top of any transparency in the colors themselves.',
        'type' => 'number',
        'value' => '100',
        'config' => ['min' => 0, 'max' => 100, 'step' => 1, 'reset_value' => 100, 'random' => false, 'random_interval' => null],
    ];

    private const CSS = <<<'SNOW_CSS'
html, body { margin: 0; padding: 0; width: 100%; height: 100%; background: transparent; overflow: hidden; }

.ol-snow-stage {
  position: fixed;
  inset: 0;
  overflow: hidden;
  pointer-events: none;
}

.ol-snow-stage.bg-color { background: [[[c:background_color]]]; }

.ol-snow {
  /* round, square or snowflake */
  --snow-shape: [[[c:shape]]];
  /* How many flakes are on screen at once. */
  --snow-count: [[[c:flake_count]]];
  /* Percent of each flake's own speed and size: every flake keeps its own,
     these scale them all. */
  --snow-speed: [[[c:speed]]];
  --snow-size: [[[c:flake_size]]];
  /* The gradient across every flake: the first color at the top at 0 degrees,
     turned clockwise by the angle, the same as Chat Emote Bubbles. */
  --snow-color: [[[c:flake_color]]];
  --snow-color-2: [[[c:flake_color_2]]];
  --snow-angle: [[[c:gradient_angle]]];
  /* Fades the whole snowfall. Stacks with the colors' own transparency. */
  opacity: [[[c:opacity]]]%;

  position: absolute;
  inset: 0;
}
SNOW_CSS;

    public function up(): void
    {
        $recipeIds = DB::table('recipes')->where('slug', self::RECIPE_SLUG)->pluck('id');

        if ($recipeIds->isEmpty()) {
            return;
        }

        $upgraded = 0;
        $skipped = [];

        DB::table('recipe_instances')
            ->whereIn('recipe_id', $recipeIds)
            ->select('id', 'user_id', 'primitive_map')
            ->chunkById(100, function ($instances) use (&$upgraded, &$skipped) {
                foreach ($instances as $instance) {
                    $outcome = $this->upgrade($instance);

                    if ($outcome === 'upgraded') {
                        $upgraded++;
                    } elseif ($outcome !== 'done') {
                        $skipped[$instance->id] = $outcome;
                    }
                }
            });

        Log::info('Snow opacity migration', ['upgraded' => $upgraded, 'skipped' => count($skipped)]);

        foreach ($skipped as $instanceId => $reason) {
            Log::warning('Snow opacity migration skipped an install', [
                'recipe_instance_id' => $instanceId,
                'reason' => $reason,
            ]);
        }
    }

    /**
     * One install. Returns 'upgraded', 'done' (already on the new
     * stylesheet), or the reason it was left alone.
     */
    private function upgrade(object $instance): string
    {
        $map = is_string($instance->primitive_map)
            ? json_decode($instance->primitive_map, true)
            : $instance->primitive_map;
        $templateId = is_array($map) ? ($map['overlays'][self::OVERLAY_REF] ?? null) : null;

        if (! $templateId) {
            return 'no overlay in the install';
        }

        $template = DB::table('overlay_templates')->where('id', $templateId)->first(['id', 'css', 'template_tags']);

        if (! $template) {
            return 'overlay is gone';
        }

        $css = (string) $template->css;

        if ($css === self::CSS) {
            return 'done';
        }

        if (hash('sha256', $css) !== self::OLD_CSS_SHA256) {
            return 'css edited';
        }

        $hasOpacity = DB::table('overlay_controls')
            ->where('overlay_template_id', $templateId)
            ->where('key', self::CONTROL['key'])
            ->exists();

        if ($hasOpacity) {
            return 'already has an opacity control of its own';
        }

        $tags = json_decode((string) $template->template_tags, true);
        $tags = array_values(array_unique(array_merge(is_array($tags) ? $tags : [], [self::TAG])));
        $now = now();

        DB::transaction(function () use ($instance, $templateId, $tags, $now) {
            DB::table('overlay_templates')->where('id', $templateId)->update([
                'css' => self::CSS,
                'template_tags' => json_encode($tags),
                'updated_at' => $now,
            ]);

            DB::table('overlay_controls')
                ->where('overlay_template_id', $templateId)
                ->where('sort_order', '>=', self::SORT_ORDER)
                ->increment('sort_order');

            DB::table('overlay_controls')->insert([
                'overlay_template_id' => $templateId,
                'user_id' => $instance->user_id,
                'key' => self::CONTROL['key'],
                'label' => self::CONTROL['label'],
                'description' => self::CONTROL['description'],
                'type' => self::CONTROL['type'],
                'value' => self::CONTROL['value'],
                'config' => json_encode(self::CONTROL['config']),
                'sort_order' => self::SORT_ORDER,
                'source' => null,
                'source_managed' => false,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        });

        return 'upgraded';
    }

    /**
     * The stylesheet it replaced is not kept, and at 100 the new one renders
     * the same snow. Nothing to undo.
     */
    public function down(): void {}
};
