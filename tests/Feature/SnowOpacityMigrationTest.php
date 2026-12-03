<?php

use App\Models\OverlayControl;
use App\Models\OverlayTemplate;
use App\Models\User;
use App\Services\Recipes\RecipeCatalog;
use App\Services\Recipes\RecipeInstaller;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\DatabaseTransactions;

uses(DatabaseTransactions::class);

/**
 * The 2026-12-03 opacity move: a Snow Overlay install whose stylesheet is
 * still exactly what shipped on 2026-11-27 gets the opacity line and the
 * Opacity control, and keeps the flake colors it already has.
 */
function snowOpacityMove(): Migration
{
    return require base_path('database/migrations/2026_12_03_120000_give_installed_snow_overlays_an_opacity_control.php');
}

/** The two lines the move adds; without them the current stylesheet is the shipped one. */
const SNOW_OPACITY_LINES = "  /* Fades the whole snowfall. Stacks with the colors' own transparency. */\n  opacity: [[[c:opacity]]]%;\n";

function snowOpacityInstall(): OverlayTemplate
{
    $user = User::factory()->create([
        'twitch_id' => (string) fake()->unique()->randomNumber(9),
        'twitch_data' => ['login' => 'snowopacity'.fake()->unique()->randomNumber(5)],
    ]);
    $catalog = app(RecipeCatalog::class);
    $instance = app(RecipeInstaller::class)->install($catalog->sync($catalog->find('snow-overlay')), $user, 'snow_overlay');

    return OverlayTemplate::findOrFail($instance->primitive_map['overlays']['snow']);
}

/** Turn a fresh install back into one from 2026-11-27: old stylesheet, no opacity, white flakes. */
function snowOpacityMakeOld(OverlayTemplate $template, string $cssSuffix = ''): OverlayTemplate
{
    $template->controls()->where('key', 'opacity')->delete();
    $template->controls()->where('sort_order', '>', 5)->decrement('sort_order');
    $template->controls()->whereIn('key', ['flake_color', 'flake_color_2'])->update(['value' => '#ffffff']);
    $template->forceFill([
        'css' => str_replace(SNOW_OPACITY_LINES, '', $template->css).$cssSuffix,
        'template_tags' => array_values(array_diff($template->template_tags, ['c:opacity'])),
    ])->saveQuietly();

    return $template->fresh();
}

it('freezes the stylesheet a fresh install stores, and the hash of the one before it', function () {
    $fresh = snowOpacityInstall();
    $constants = (new ReflectionClass(snowOpacityMove()))->getConstants();

    expect($constants['CSS'])->toBe($fresh->css)
        ->and(hash('sha256', snowOpacityMakeOld($fresh)->css))->toBe($constants['OLD_CSS_SHA256']);
});

it('gives an unedited install the opacity line and control, in a fresh install\'s order', function () {
    $fresh = snowOpacityInstall();
    $freshOrder = $fresh->controls()->orderBy('sort_order')->pluck('key')->all();

    $template = snowOpacityMakeOld(snowOpacityInstall());
    $template->controls()->where('key', 'flake_color')->update(['value' => '#a5d8ff80']);

    snowOpacityMove()->up();
    $template->refresh();

    $opacity = $template->controls()->where('key', 'opacity')->first();
    expect($template->css)->toContain('opacity: [[[c:opacity]]]%;')
        ->and($template->template_tags)->toContain('c:opacity')
        ->and($opacity->type)->toBe('number')
        ->and($opacity->value)->toBe('100')
        ->and($opacity->config)->toMatchArray(['min' => 0, 'max' => 100, 'step' => 1, 'reset_value' => 100])
        ->and($template->controls()->orderBy('sort_order')->pluck('key')->all())->toBe($freshOrder)
        ->and($template->controls()->where('key', 'flake_color')->value('value'))->toBe('#a5d8ff80')
        ->and($template->controls()->where('key', 'flake_color_2')->value('value'))->toBe('#ffffff');
});

it('leaves an install with an edited stylesheet alone', function () {
    $template = snowOpacityMakeOld(snowOpacityInstall(), "\n.mine { color: red; }");
    $css = $template->css;

    snowOpacityMove()->up();
    $template->refresh();

    expect($template->css)->toBe($css)
        ->and(OverlayControl::where('overlay_template_id', $template->id)->where('key', 'opacity')->exists())->toBeFalse();
});

it('runs twice without adding a second control', function () {
    $template = snowOpacityMakeOld(snowOpacityInstall());

    snowOpacityMove()->up();
    snowOpacityMove()->up();

    expect(OverlayControl::where('overlay_template_id', $template->id)->where('key', 'opacity')->count())->toBe(1)
        ->and(OverlayControl::where('overlay_template_id', $template->id)->count())->toBe(10);
});
