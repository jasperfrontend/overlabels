<?php

use App\Models\ExternalIntegration;
use App\Models\OptionSet;
use App\Models\OverlayControl;
use App\Models\OverlayTemplate;
use App\Models\Recipe;
use App\Models\User;
use App\Services\Recipes\RecipeCatalog;
use App\Services\Recipes\RecipeInstaller;
use App\Services\TemplateDataMapperService;
use App\Support\OverlayMarkdown;
use App\Support\ProductDesigner;
use App\Support\WiringCatalog;
use App\Support\WiringFacts;
use Illuminate\Foundation\Testing\DatabaseTransactions;

uses(DatabaseTransactions::class);

/**
 * Fireworks Overlay for OBS reads nothing, like Snow: the overlay is one
 * `[[[fireworks_show]]]` tag, which the renderer swaps for the
 * grand-fireworks-js engine the lazy fireworks chunk mounts, set by CSS
 * custom properties bound to the controls. The New Year countdown runs on the
 * clock of the computer running OBS, or in the time zone the streamer picks. What is pinned here is the install, the
 * designer and the pages; the show and its clock are pinned in
 * resources/js/fireworks/fireworks.test.ts.
 */
function fireworksUser(): User
{
    return User::factory()->create([
        'twitch_id' => (string) fake()->unique()->randomNumber(9),
        'twitch_data' => ['login' => 'fireworkstester'.fake()->unique()->randomNumber(5)],
    ]);
}

function fireworksRecipe(): Recipe
{
    $catalog = app(RecipeCatalog::class);

    return $catalog->sync($catalog->find('fireworks-overlay'));
}

function fireworksDocument(): array
{
    return OverlayMarkdown::parse(file_get_contents(RecipeInstaller::directoryFor('fireworks-overlay').DIRECTORY_SEPARATOR.'fireworks.md'));
}

it('installs one overlay and nothing else to connect', function () {
    $manifest = app(RecipeCatalog::class)->find('fireworks-overlay');

    expect($manifest['installs']['overlays'] ?? [])->toHaveCount(1)
        ->and($manifest['installs']['integrations'] ?? [])->toBe([])
        ->and($manifest['installs']['lists'] ?? [])->toBe([])
        ->and($manifest['installs']['bot_commands'] ?? [])->toBe([])
        ->and($manifest['requires_bot'] ?? false)->toBeFalse();
});

it('installs the fireworks overlay with its thirty-six controls and no other rows', function () {
    $user = fireworksUser();

    $instance = app(RecipeInstaller::class)->install(fireworksRecipe(), $user, 'fireworks_overlay');

    $template = OverlayTemplate::find($instance->primitive_map['overlays']['fireworks']);
    expect($template)->not->toBeNull()
        ->and($template->type)->toBe('static')
        ->and($template->html)->toContain('[[[fireworks_show]]]')
        ->and(OverlayControl::where('overlay_template_id', $template->id)->count())->toBe(36)
        ->and(ExternalIntegration::where('user_id', $user->id)->count())->toBe(0)
        ->and(OptionSet::where('user_id', $user->id)->count())->toBe(0);

    $controls = OverlayControl::where('overlay_template_id', $template->id)->get()->keyBy('key');
    expect(collect($controls['when']->config['choices'])->pluck('value')->all())->toBe(['countdown', 'always', 'midnight'])
        ->and($controls['when']->value)->toBe('countdown')
        ->and($controls['sound']->value)->toBe('1')
        ->and($controls['midnight_text']->value)->toBe('HAPPY {year}')
        // The engine's own default is a faint hiss that sounds like rain.
        ->and($controls['ambience']->value)->toBe('0')
        ->and($controls['ambience']->config['enabled_if'])->toBe(['c:sound = 1'])
        ->and(collect($controls['boom_style']->config['choices'])->pluck('value')->sort()->values()->all())
        ->toBe(['artillery', 'classic', 'deep', 'double', 'mixed', 'rolling'])
        // The clock: on when the fireworks wait for midnight, nine spots plus custom.
        ->and($controls['clock']->value)->toBe('midnight')
        ->and(collect($controls['clock_position']->config['choices'])->pluck('value')->all())->toBe([
            'top-center', 'top-left', 'top-right', 'middle-left', 'center', 'middle-right',
            'bottom-left', 'bottom-center', 'bottom-right', 'custom',
        ])
        ->and([$controls['clock_x']->config['min'], $controls['clock_x']->config['max']])->toBe([0, 100])
        ->and([$controls['clock_y']->config['min'], $controls['clock_y']->config['max']])->toBe([0, 100])
        ->and($controls['clock_x']->config['enabled_if'])->toContain('c:clock_position = custom')
        ->and($controls['clock_font']->config['webfont'])->toBeTrue()
        // The computer's own clock until the streamer picks a place.
        ->and($controls['time_zone']->value)->toBe('local')
        ->and(collect($controls['time_zone']->config['choices'])->pluck('value')->all())->toContain('local', 'Europe/Madrid', 'Europe/London');
});

it('places the clock in every spot its position control offers', function () {
    // The stage carries clock-at-<position>; a choice with no rule would
    // leave the clock in the top left corner with no gap.
    $document = fireworksDocument();
    $css = $document['css'];

    expect($document['html'])->toContain('clock-at-[[[c:clock_position]]]')
        ->and($document['html'])->toContain('data-clock-label="[[[c:clock_label]]]"');

    $positions = collect($document['controls'])->firstWhere('key', 'clock_position')['config']['choices'];
    expect($positions)->toHaveCount(10);

    foreach (collect($positions)->pluck('value') as $position) {
        expect($css)->toContain(".clock-at-{$position} .ol-fireworks-clock {");
    }

    // The opacity control fades the fireworks layer, not the clock beside it.
    expect($css)->toContain('.ol-fireworks-sky { opacity: [[[c:opacity]]]%; }')
        ->and($css)->toContain('.ol-fireworks-clock[data-visible] { opacity: 1; }');
});

it('binds every fireworks setting the module reads to a control', function () {
    // fireworksSettings.ts readFireworksSettings() reads these off
    // .ol-fireworks. A property the CSS stops setting would silently fall
    // back to its default.
    $css = fireworksDocument()['css'];

    foreach ([
        '--fw-look: [[[c:look]]]',
        '--fw-theme: [[[c:color_theme]]]',
        '--fw-color-1: [[[c:color_1]]]',
        '--fw-color-2: [[[c:color_2]]]',
        '--fw-color-3: [[[c:color_3]]]',
        '--fw-intensity: [[[c:intensity]]]',
        '--fw-size: [[[c:size]]]',
        '--fw-speed: [[[c:speed]]]',
        '--fw-quality: [[[c:quality]]]',
        '--fw-sound: [[[c:sound]]]',
        '--fw-volume: [[[c:volume]]]',
        '--fw-ambience: [[[c:ambience]]]',
        '--fw-stereo: [[[c:stereo]]]',
        '--fw-whistles: [[[c:whistle_chance]]]',
        '--fw-boom-style: [[[c:boom_style]]]',
        '--fw-boom-variation: [[[c:boom_variation]]]',
        '--fw-near-booms: [[[c:near_booms]]]',
        '--fw-finale-rhythm: [[[c:finale_rhythm]]]',
        '--fw-max-sounds: [[[c:max_sounds]]]',
        '--fw-when: [[[c:when]]]',
        '--fw-after-minutes: [[[c:after_minutes]]]',
        '--fw-clock: [[[c:clock]]]',
        '--fw-time-zone: [[[c:time_zone]]]',
        'opacity: [[[c:opacity]]]%',
    ] as $binding) {
        expect($css)->toContain($binding);
    }

    // The midnight message is text, so it rides an attribute the show reads
    // with closest('[data-midnight-text]'), not a CSS string.
    expect(fireworksDocument()['html'])->toContain('data-midnight-text="[[[c:midnight_text]]]"');
});

it('declares a designer with presets and the Midnight scene', function () {
    $manifest = app(RecipeCatalog::class)->find('fireworks-overlay');

    expect(ProductDesigner::declared($manifest))->not->toBeNull()
        ->and(collect($manifest['designer']['presets'])->pluck('values.when')->unique()->sort()->values()->all())
        ->toBe(['always', 'countdown', 'midnight'])
        ->and($manifest['designer']['scenes'][0]['events'])->toBe([['event' => 'fireworks.countdown']]);
});

it('never lets a look move the time zone', function () {
    // Every preset sets when it goes off; where the streamer is stays theirs.
    $designer = ProductDesigner::declared(app(RecipeCatalog::class)->find('fireworks-overlay'));

    expect(ProductDesigner::keys($designer))->toContain('time_zone', 'time_zone_for')
        ->and(array_intersect(ProductDesigner::lookKeys($designer), ['time_zone', 'time_zone_for']))->toBe([])
        ->and(collect($designer['presets'])->filter(fn (array $preset) => array_key_exists('time_zone', $preset['values'])))->toBeEmpty();
});

it('lists the fireworks tag in the tag catalogue, rendered empty by the server', function () {
    $mapper = app(TemplateDataMapperService::class);

    expect(TemplateDataMapperService::tagCatalog())->toHaveKey('fireworks_show')
        ->and($mapper->mapTwitchDataForTemplates([], 'Fireworks'))->toHaveKey('fireworks_show', '');
});

it('has no wires beyond the overlay and its OBS link', function () {
    $user = fireworksUser();
    $instance = app(RecipeInstaller::class)->install(fireworksRecipe(), $user, 'fireworks_overlay');

    $states = WiringFacts::productSubject($instance)['states'];
    expect($states['product.overlay'])->toBe(WiringCatalog::SATISFIED)
        ->and($states['product.integration'])->toBe(WiringCatalog::NOT_APPLICABLE)
        ->and($states['product.list'])->toBe(WiringCatalog::NOT_APPLICABLE)
        ->and($states['product.command'])->toBe(WiringCatalog::NOT_APPLICABLE)
        ->and($states['product.bot_on'])->toBe(WiringCatalog::NOT_APPLICABLE);
});

it('ships its hero without a c2pa manifest', function () {
    $file = public_path('products/fireworks-overlay-hero.jpg');

    expect(app(RecipeCatalog::class)->find('fireworks-overlay')['hero'])->toBe('/products/fireworks-overlay-hero.jpg')
        ->and(is_file($file))->toBeTrue()
        ->and(file_get_contents($file))->not->toContain('c2pa');
});

it('serves a public pitch page that credits the fireworks engine', function () {
    $manifest = json_decode(file_get_contents(base_path('resources/recipes/fireworks-overlay/manifest.json')), true);

    $this->get(route('products.show', 'fireworks-overlay'))
        ->assertOk()
        ->assertSee($manifest['pitch']['tagline'])
        ->assertSee('Get Fireworks Overlay for OBS')
        ->assertSee('/products/fireworks-overlay-hero.jpg')
        // The MIT License asks for the author's notice; the FAQ carries it.
        ->assertSee('https://github.com/travisjmac/grand-fireworks-js', false)
        ->assertSee('Travis MacDonald');
});

it('keeps the engine\'s copyright notice in the built fireworks chunk', function () {
    // The production minifier strips comments, license comments included, so
    // the notice rides a string (fireworksShow.ts ENGINE_NOTICE). Same shape
    // as EmoteLibraryMinificationTest: CI builds before Pest, a local run
    // without a build skips.
    $chunks = glob(public_path('build/assets/fireworksShow-*.js')) ?: [];
    if ($chunks === []) {
        $this->markTestSkipped('No production build in public/build.');
    }

    expect(file_get_contents($chunks[0]))->toContain('Copyright (c) 2026 Travis MacDonald, MIT License');
});

it('demos itself with the real overlay, on the product page and the homepage', function () {
    $this->get(route('products.show', 'fireworks-overlay'))
        ->assertOk()
        ->assertSee(route('products.demo-frame', 'fireworks-overlay'), false)
        ->assertSee('data-overlay-demo-autostart="1"', false);

    $this->get('/')
        ->assertOk()
        ->assertSee(route('products.demo-frame', 'fireworks-overlay'), false);

    $this->getJson('/api/overlay/demo/fireworks-overlay')
        ->assertOk()
        ->assertJsonPath('data.c:when', 'countdown');
});
