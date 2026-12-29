<?php

use App\Models\BotBuiltin;
use App\Models\OverlayAccessLog;
use App\Models\OverlayAccessToken;
use App\Models\OverlayControl;
use App\Models\OverlayTemplate;
use App\Models\User;
use App\Services\Alerts\AlertsOverlay;
use App\Services\Recipes\RecipeCatalog;
use App\Support\ProductNav;
use App\Support\ProductSetup;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Inertia\Testing\AssertableInertia as Assert;

uses(DatabaseTransactions::class);

/**
 * The strip an installed product wears on its Overview, Design and Settings
 * pages (App\Support\ProductNav): which tabs it has, what Add to OBS adds, and
 * that every one of those pages is handed the same strip.
 */
beforeEach(function () {
    $this->user = User::factory()->create([
        'twitch_id' => (string) fake()->unique()->randomNumber(9),
        'twitch_data' => ['login' => 'navtester'.fake()->unique()->randomNumber(5)],
    ]);
    $this->actingAs($this->user);
});

function installForNav(string $slug): void
{
    test()->post("/products/{$slug}/install")->assertRedirect()->assertSessionHasNoErrors();
}

/** The overlay the install made, whatever kind it is. */
function navOverlay(User $user, string $slug): OverlayTemplate
{
    return OverlayTemplate::findOrFail(array_values(ProductSetup::instanceFor($user, $slug)->primitive_map['overlays'])[0]);
}

it('gives each product only the tabs it has', function (string $slug, array $tabs) {
    installForNav($slug);

    expect(array_column(ProductNav::forSlug($this->user, $slug)['tabs'], 'key'))->toBe($tabs);
})->with([
    'designer and settings' => ['chat-plinko', ['overview', 'design', 'settings']],
    'designer only' => ['snow-overlay', ['overview', 'design']],
    'neither: no tabs at all' => ['ko-fi-alerts', []],
]);

it('derives the tabs of every listed product from its manifest', function () {
    foreach (app(RecipeCatalog::class)->listed() as $slug => $manifest) {
        installForNav($slug);

        $expected = array_values(array_filter([
            'overview',
            isset($manifest['designer']) ? 'design' : null,
            isset($manifest['settings']['links']) ? 'settings' : null,
        ]));

        expect(array_column(ProductNav::forSlug($this->user, $slug)['tabs'], 'key'))->toBe(count($expected) === 1 ? [] : $expected, $slug);
    }
});

it('hands the same strip to every page a tab leads to', function (string $slug) {
    installForNav($slug);
    $nav = ProductNav::forSlug($this->user, $slug);

    expect($nav['tabs'])->toHaveCount(3);
    foreach ($nav['tabs'] as $tab) {
        $this->get($tab['url'])->assertOk()->assertInertia(fn (Assert $page) => $page->where('nav', $nav));
    }
})->with(['chat-checkin', 'chat-makes-art', 'chat-plinko', 'chat-tower', 'duckn-quack']);

it('has no strip before the install', function () {
    expect(ProductNav::forSlug($this->user, 'chat-plinko'))->toBeNull();
    $this->get('/products/chat-plinko/install')->assertOk()->assertInertia(fn (Assert $page) => $page->where('nav', null));
});

it('drops Design and Add to OBS once the overlay is deleted', function () {
    installForNav('chat-plinko');
    navOverlay($this->user, 'chat-plinko')->delete();

    $nav = ProductNav::forSlug($this->user, 'chat-plinko');

    expect(array_column($nav['tabs'], 'key'))->toBe(['overview', 'settings'])
        ->and($nav['obs'])->toBeNull();
    // The reason the tab goes: the page behind it answers 404.
    $this->get('/products/chat-plinko/design')->assertNotFound();
});

it('adds the product overlay to OBS, and knows once a real link has loaded it', function () {
    installForNav('chat-plinko');
    $overlay = navOverlay($this->user, 'chat-plinko');
    $manifest = app(RecipeCatalog::class)->find('chat-plinko');

    expect(ProductNav::forSlug($this->user, 'chat-plinko')['obs'])->toBe([
        'template' => ['id' => $overlay->id, 'name' => $overlay->name, 'slug' => $overlay->slug],
        'loaded' => false,
        'hint' => $manifest['obs_hint'],
        'size' => null,
    ]);

    $token = OverlayAccessToken::factory()->create(['user_id' => $this->user->id]);
    OverlayAccessLog::create(['token_id' => $token->id, 'template_slug' => $overlay->slug, 'ip_address' => '127.0.0.1', 'accessed_at' => now()]);

    expect(ProductNav::forSlug($this->user, 'chat-plinko')['obs']['loaded'])->toBeTrue();
});

it('sizes the browser source for the chat feed, and follows its layout', function () {
    installForNav('twitch-chat-overlay');
    $overlay = navOverlay($this->user, 'twitch-chat-overlay');
    $size = fn () => ProductNav::forSlug($this->user, 'twitch-chat-overlay')['obs']['size'];

    expect($size())->toBe(['w' => 500, 'h' => 800]);

    OverlayControl::where('overlay_template_id', $overlay->id)->where('key', 'layout')->update(['value' => 'ticker']);

    expect($size())->toBe(['w' => 1920, 'h' => 80]);
    $this->get('/products/twitch-chat-overlay/install')->assertInertia(fn (Assert $page) => $page->where('installed.overlays.0.size', ['w' => 1920, 'h' => 80]));
});

it('adds the Alerts overlay for an alert product, never the alert itself', function () {
    installForNav('ko-fi-alerts');

    // Not created yet: nothing to add, so no button.
    expect(ProductNav::forSlug($this->user, 'ko-fi-alerts')['obs'])->toBeNull();

    $alerts = app(AlertsOverlay::class)->ensure($this->user);
    $obs = ProductNav::forSlug($this->user->fresh(), 'ko-fi-alerts')['obs'];

    expect($obs['template']['id'])->toBe($alerts->id)
        ->and($obs['template']['id'])->not->toBe(navOverlay($this->user, 'ko-fi-alerts')->id)
        ->and($obs['loaded'])->toBeFalse();
});

it('sends the old settings address to the page under the product, query included', function (string $old, string $slug) {
    installForNav($slug);

    $this->get("/settings/integrations/{$old}?from=bookmark")
        ->assertStatus(301)
        ->assertRedirect("/products/{$slug}/settings?from=bookmark");
})->with([
    ['checkin', 'chat-checkin'],
    ['chat-makes-art', 'chat-makes-art'],
    ['plinko', 'chat-plinko'],
    ['tower', 'chat-tower'],
    ['ducks', 'duckn-quack'],
]);

it('opens the install page for Tower and Checkin settings without the product', function (string $slug) {
    $this->get("/products/{$slug}/settings")->assertRedirect("/products/{$slug}/install");
})->with(['chat-tower', 'chat-checkin']);

it('saves from the new settings page and comes back to it', function (string $old, string $slug, array $payload) {
    installForNav($slug);

    $this->from("/products/{$slug}/settings")
        ->post("/settings/integrations/{$old}", $payload)
        ->assertSessionHasNoErrors()
        ->assertRedirect("/products/{$slug}/settings");
})->with([
    ['checkin', 'chat-checkin', ['pin_lifetime' => 'persistent', 'cooldown_seconds' => 30]],
    ['plinko', 'chat-plinko', ['plinko_command' => 'ball']],
    ['tower', 'chat-tower', ['tower_lifetime' => 'persistent', 'cooldown_seconds' => 5]],
    ['ducks', 'duckn-quack', ['spawn_pops' => 2, 'auto_count' => 3, 'auto_interval' => 20]],
    ['chat-makes-art/command', 'chat-makes-art', ['command' => 'poly']],
]);

it('lands on Overview after disconnecting Tower or Checkin', function (string $old, string $slug) {
    installForNav($slug);

    $this->delete("/settings/integrations/{$old}")->assertRedirect("/products/{$slug}/install");
})->with([['tower', 'chat-tower'], ['checkin', 'chat-checkin']]);

it('links a product command on the built-in commands page to the product settings', function () {
    BotBuiltin::where('user_id', $this->user->id)->delete();
    foreach (['stack' => 'chat-tower', 'checkin' => 'chat-checkin', 'pop' => 'duckn-quack', 'followage' => null] as $command => $slug) {
        BotBuiltin::create(['user_id' => $this->user->id, 'command' => $command, 'permission_level' => 'everyone', 'enabled' => true]);
        $expected[$command] = $slug === null ? null : route("products.settings.{$slug}");
    }

    $builtins = $this->get('/settings/bot/builtins')->assertOk()->viewData('page')['props']['builtins'];
    ksort($expected);

    expect(array_column($builtins, 'settings_url', 'command'))->toBe($expected);
});
