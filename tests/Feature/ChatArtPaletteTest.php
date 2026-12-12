<?php

use App\Models\ChatArtRound;
use App\Models\ExternalIntegration;
use App\Models\OverlayControl;
use App\Models\OverlayTemplate;
use App\Models\User;
use App\Services\ChatArt\ChatArtCatalogue;
use App\Services\ChatArt\ChatArtGate;
use App\Services\ChatArt\ChatArtPalettes;
use App\Services\ChatArt\ChatArtProduct;
use App\Services\ChatArt\ChatArtService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

/**
 * MS4: which palette a round draws from. Every round carries its own copy,
 * chosen as the round before it ends, so the overlay shows the numbers
 * before the first shape and an edit never changes a round in progress.
 */
beforeEach(function () {
    $this->user = User::factory()->create(['twitch_id' => '626262', 'bot_enabled' => true, 'twitch_data' => ['login' => 'paletter']]);
    $this->app->instance(ChatArtGate::class, new class extends ChatArtGate
    {
        public function isOpen(User $streamer): bool
        {
            return true;
        }
    });
    $this->art = app(ChatArtService::class);
    ChatArtProduct::installed($this->user);
    Carbon::setTestNow(Carbon::createFromTimestamp(1_800_000_000));
});

afterEach(fn () => Carbon::setTestNow());

function paletteSettings(User $user, array $settings): void
{
    $integration = ExternalIntegration::where('user_id', $user->id)->where('service', 'chat_art')->firstOrFail();
    $integration->update(['settings' => array_merge($integration->settings, $settings)]);
}

/** Play one whole round: one shape, the idle timer, the reveal. Returns the next round's palette id. */
function playRound(ChatArtService $art, User $user): string
{
    $art->addShape($user, 'viewer'.fake()->unique()->randomNumber(6), '5 1');
    Carbon::setTestNow(Carbon::now()->addSeconds(31));
    $art->evaluate($user);
    Carbon::setTestNow(Carbon::now()->addSeconds((int) ceil(ChatArtCatalogue::revealSeconds()) + 1));
    $art->evaluate($user);

    return ChatArtRound::where('user_id', $user->id)->firstOrFail()->palette['id'];
}

test('rotation walks the enabled palettes in the order the settings page lists them', function () {
    paletteSettings($this->user, ['palette_mode' => 'rotation', 'palettes_enabled' => ['forest', 'ocean', 'neon']]);
    $this->art->addShape($this->user, 'first', '5 1');

    expect(ChatArtRound::where('user_id', $this->user->id)->first()->palette['id'])->toBe('neon')
        ->and(playRound($this->art, $this->user))->toBe('ocean')
        ->and(playRound($this->art, $this->user))->toBe('forest')
        ->and(playRound($this->art, $this->user))->toBe('neon');
});

test('random never gives chat the same palette twice in a row when there is a choice', function () {
    paletteSettings($this->user, ['palette_mode' => 'random', 'palettes_enabled' => ['candy', 'sunset']]);
    $this->art->addShape($this->user, 'first', '5 1');
    $previous = ChatArtRound::where('user_id', $this->user->id)->first()->palette['id'];

    foreach (range(1, 6) as $_) {
        $next = playRound($this->art, $this->user);
        expect($next)->not->toBe($previous)->and(['candy', 'sunset'])->toContain($next);
        $previous = $next;
    }
});

test('fixed uses one palette every round, own palettes included', function () {
    $saved = $this->art->savePalette($this->user, null, ['name' => 'Mine', 'colors' => ['#112233', '#ffeedd', '#00ff88']])['palette'];
    $this->art->savePaletteChoice($this->user, 'fixed', [], $saved['id']);

    expect(playRound($this->art, $this->user))->toBe($saved['id'])
        ->and(playRound($this->art, $this->user))->toBe($saved['id'])
        ->and(ChatArtRound::where('user_id', $this->user->id)->first()->palette['colors'])->toBe(['#112233', '#ffeedd', '#00ff88']);
});

test('the color number chat may use follows the round palette length', function () {
    $saved = $this->art->savePalette($this->user, null, ['name' => 'Two', 'colors' => ['#ff0000', '#00ffff']])['palette'];
    $this->art->savePaletteChoice($this->user, 'fixed', [], $saved['id']);
    playRound($this->art, $this->user);

    expect($this->art->addShape($this->user, 'a', '5 3'))->toBeNull()
        ->and($this->art->addShape($this->user, 'b', '5 2'))->not->toBeNull();
});

test('editing or deleting a palette leaves the round that is collecting alone', function () {
    $saved = $this->art->savePalette($this->user, null, ['name' => 'Mine', 'colors' => ['#ff0000', '#00ff00', '#0000ff']])['palette'];
    $this->art->savePaletteChoice($this->user, 'fixed', [], $saved['id']);
    playRound($this->art, $this->user);

    $this->art->savePalette($this->user, $saved['id'], ['name' => 'Mine', 'colors' => ['#ffffff', '#000000']]);
    expect(ChatArtRound::where('user_id', $this->user->id)->first()->palette['colors'])->toBe(['#ff0000', '#00ff00', '#0000ff']);

    $this->art->deletePalette($this->user, $saved['id']);
    $settings = $this->art->settings($this->user);
    expect(ChatArtPalettes::own($settings))->toBe([])
        ->and($settings)->not->toHaveKey('fixed_palette')
        ->and(ChatArtRound::where('user_id', $this->user->id)->first()->palette['id'])->toBe($saved['id']);
});

test('a new own palette joins the rounds at once', function () {
    paletteSettings($this->user, ['palettes_enabled' => ['neon']]);
    $saved = $this->art->savePalette($this->user, null, ['name' => 'Mine', 'colors' => ['#ff0000', '#00ff00']])['palette'];

    expect(array_column(ChatArtPalettes::enabled($this->art->settings($this->user)), 'id'))->toBe(['neon', $saved['id']]);
});

test('nothing enabled, or only deleted ids, falls back to every built-in', function () {
    expect(ChatArtPalettes::enabled([]))->toBe(ChatArtCatalogue::palettes())
        ->and(ChatArtPalettes::enabled(['palettes_enabled' => ['own-gone']]))->toBe(ChatArtCatalogue::palettes());
});

test('every built-in palette passes the check own palettes get, under every blend mode', function () {
    // A streamer cannot edit a built-in, so a warning on one would be noise
    // they can do nothing about. Ocean, Sunset and Forest each had a pair
    // under the too-alike line until 2026-12-12.
    foreach (ChatArtCatalogue::palettes() as $palette) {
        foreach (['difference', 'screen', 'normal'] as $blend) {
            expect(ChatArtPalettes::warnings($palette['colors'], $blend))->toBe([], "{$palette['name']} under {$blend}");
        }
    }
});

test('a palette is refused with a reason when it cannot work', function (array $input, string $reason) {
    try {
        $this->art->savePalette($this->user, null, $input);
        $this->fail('saved');
    } catch (ValidationException $e) {
        expect(implode(' ', $e->errors()['palette']))->toContain($reason);
    }
})->with([
    'no name' => [['name' => ' ', 'colors' => ['#ff0000', '#00ff00']], 'name'],
    'one color' => [['name' => 'A', 'colors' => ['#ff0000']], '2 to 12 colors'],
    'thirteen colors' => [['name' => 'A', 'colors' => array_fill(0, 13, '#ff0000')], '2 to 12 colors'],
    'not hex' => [['name' => 'A', 'colors' => ['red', '#00ff00']], 'hex color'],
]);

test('a sixth own palette is refused', function () {
    foreach (range(1, ChatArtPalettes::OWN_MAX) as $i) {
        $this->art->savePalette($this->user, null, ['name' => "P{$i}", 'colors' => ['#ff0000', '#00ff00']]);
    }

    expect(fn () => $this->art->savePalette($this->user, null, ['name' => 'P6', 'colors' => ['#ff0000', '#00ff00']]))
        ->toThrow(ValidationException::class);
});

test('the choice is refused without a palette to use', function () {
    expect(fn () => $this->art->savePaletteChoice($this->user, 'random', ['nope'], null))->toThrow(ValidationException::class)
        ->and(fn () => $this->art->savePaletteChoice($this->user, 'fixed', [], 'nope'))->toThrow(ValidationException::class)
        ->and(fn () => $this->art->savePaletteChoice($this->user, 'sideways', ['neon'], null))->toThrow(ValidationException::class);
});

test('colors that look the same are named in a warning, and the palette still saves', function () {
    $result = $this->art->savePalette($this->user, null, ['name' => 'Twins', 'colors' => ['#ff0000', '#fe0101', '#0000ff']]);

    expect($result['warnings'])->toHaveCount(1)
        ->and($result['warnings'][0])->toContain('Colors 1 and 2 look almost the same')
        ->and(ChatArtPalettes::own($this->art->settings($this->user)))->toHaveCount(1);
});

test('mostly dark colors warn only when the overlay blends with difference or screen', function () {
    $dark = ['#101010', '#202040', '#301818', '#ffcc00'];
    expect(ChatArtPalettes::warnings($dark, 'difference'))->toHaveCount(1)
        ->and(ChatArtPalettes::warnings($dark, 'screen')[0])->toContain('Screen')
        ->and(ChatArtPalettes::warnings($dark, 'none'))->toBe([])
        ->and(ChatArtPalettes::warnings(['#ff006e', '#3a86ff', '#06d6a0'], 'difference'))->toBe([]);
});

test('the dark-colors warning reads the blend control of the streamer\'s Chat Makes Art overlay', function () {
    $template = OverlayTemplate::factory()->create(['owner_id' => $this->user->id, 'html' => '<div>[[[chat_art]]]</div>', 'type' => 'static']);
    OverlayControl::create(['overlay_template_id' => $template->id, 'user_id' => $this->user->id, 'key' => 'blend', 'label' => 'Blend mode', 'type' => 'text', 'value' => 'screen']);

    expect($this->art->blendMode($this->user))->toBe('screen');

    $palettes = $this->art->palettesFor($this->user);
    expect(array_column($palettes, 'id'))->toBe(['neon', 'candy', 'ocean', 'sunset', 'forest'])
        ->and($palettes[0])->toHaveKeys(['own', 'warnings']);
});
