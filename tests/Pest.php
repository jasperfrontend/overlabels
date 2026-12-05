<?php

use App\Models\OverlayTemplate;
use Illuminate\Database\Migrations\Migration;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind a different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->in('Feature', 'Unit');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

function something()
{
    // ..
}

/** The 2026-11-19 Chat Emote Bubbles shapes backfill. */
function shapesBackfill(): Migration
{
    return require base_path('database/migrations/2026_11_19_170000_add_shapes_to_installed_chat_emote_bubbles.php');
}

/**
 * Turn a fresh Chat Emote Bubbles install back into version 2: version 3
 * (2026-12-05) swapped the water drop for a castle and nothing else, so the
 * castle's drawing, size line and choice come out, and the drop's go back in
 * after the bauble's. The count of shapes stayed twenty-five. Frozen here as
 * literals, like a migration's.
 */
function makeBubblesVersionTwo(OverlayTemplate $template): void
{
    $html = preg_replace('/\n *<path id="ol-shape-castle" [^\n]*/', '', $template->html, -1, $count);
    expect($count)->toBe(1);
    $css = preg_replace('/\n\.shape-castle \{[^\n]*/', '', $template->css, -1, $count);
    expect($count)->toBe(1);

    $html = preg_replace(
        '/(\n *)(<path id="ol-shape-bauble" [^\n]*)/',
        '$1$2$1<path id="ol-shape-drop" transform="translate(32 44)" d="M0,-44 C14,-24 32,-6 32,12 A32,32 0 0 1 -32,12 C-32,-6 -14,-24 0,-44 Z"/>',
        $html, -1, $count,
    );
    expect($count)->toBe(1);

    $css = preg_replace('/(\n\.shape-bauble \{[^\n]*)/', '$1'."\n".'.shape-drop { --sr: 29; --ox: -32; --oy: -56; --bw: 64; --bh: 88; }', $css, -1, $count);
    expect($count)->toBe(1);

    $shape = $template->controls()->where('key', 'shape')->first();
    $config = $shape->config;
    $config['choices'] = array_values(array_filter($config['choices'], fn ($c) => $c['value'] !== 'castle'));
    $bauble = array_search('bauble', array_column($config['choices'], 'value'), true);
    array_splice($config['choices'], $bauble + 1, 0, [['value' => 'drop', 'label' => 'Water drop', 'hint' => 'A drop, point up.']]);
    $shape->config = $config;
    $shape->saveQuietly();

    $template->update(['html' => $html, 'css' => $css]);
}

/**
 * Turn a fresh Chat Emote Bubbles install back into version 1: version 2
 * (2026-12-05) added five shapes and nothing else, so its five drawings, their
 * five size lines and their five choices come out again. Frozen here as
 * literals, like a migration's, so a version 3 does not move them.
 */
function makeBubblesVersionOne(OverlayTemplate $template): void
{
    if (! str_contains($template->html, 'id="ol-shape-drop"')) {
        makeBubblesVersionTwo($template);
        $template->refresh();
    }

    $html = $template->html;
    foreach (['square', 'pin', 'cloud', 'shield', 'crown'] as $shape) {
        $html = preg_replace('/\n *<path id="ol-shape-'.$shape.'" [^\n]*/', '', $html, -1, $count);
        expect($count)->toBe(1);
    }

    $css = $template->css;
    foreach (['square', 'pin', 'cloud', 'shield', 'crown'] as $shape) {
        $css = preg_replace('/\n\.shape-'.$shape.' \{[^\n]*/', '', $css, -1, $count);
        expect($count)->toBe(1);
    }

    $shape = $template->controls()->where('key', 'shape')->first();
    $config = $shape->config;
    $config['choices'] = array_slice($config['choices'], 0, 20);
    $shape->config = $config;
    $shape->saveQuietly();

    // The look's description and its Shape choice counted the shapes.
    $look = $template->controls()->where('key', 'look')->first();
    $look->description = str_replace('twenty-five shapes', 'twenty shapes', $look->description);
    $look->config = json_decode(str_replace('twenty-five shapes', 'twenty shapes', json_encode($look->config)), true);
    $look->saveQuietly();

    $template->update(['html' => $html, 'css' => $css]);
}

/**
 * Turn a fresh Chat Emote Bubbles install back into one from before the
 * shapes: the backfill's own patches run backwards, the four rows deleted and
 * the order closed up, the look select and the three descriptions as they
 * shipped, and the tags taken out of the allowlist.
 *
 * Shared because every older bubbles backfill test installs from today's
 * recipe and must first be put back to the recipe its migration was written
 * against, the one the shapes backfill runs after.
 */
function makePreShapes(OverlayTemplate $template): void
{
    if (str_contains($template->html, 'id="ol-shape-square"')) {
        makeBubblesVersionOne($template);
    }

    $migration = new ReflectionClass(shapesBackfill());

    $html = $template->html;
    foreach (array_reverse($migration->getConstant('HTML_PATCHES')) as $patch) {
        expect(substr_count($html, $patch['to']))->toBe(1);
        $html = str_replace($patch['to'], $patch['from'], $html);
    }

    $css = $template->css;
    foreach (array_reverse($migration->getConstant('CSS_PATCHES')) as $patch) {
        expect(substr_count($css, $patch['to']))->toBe(1);
        $css = str_replace($patch['to'], $patch['from'], $css);
    }

    $template->controls()->whereIn('key', ['shape', 'border_width', 'fill_strength', 'breathing_room'])->delete();
    foreach ($template->controls()->orderBy('sort_order')->get() as $i => $control) {
        $control->sort_order = $i;
        $control->saveQuietly();
    }

    $look = $template->controls()->where('key', 'look')->first();
    $look->config = ['choices' => $migration->getConstant('SHIPPED_LOOKS')];
    $look->saveQuietly();

    foreach ($migration->getConstant('DESCRIPTIONS') as $key => [$shipped]) {
        $template->controls()->where('key', $key)->update(['description' => $shipped]);
    }

    $template->update([
        'html' => $html,
        'css' => $css,
        'template_tags' => array_values(array_diff($template->template_tags, ['c:shape', 'c:border_width', 'c:fill_strength', 'c:breathing_room'])),
    ]);
}
