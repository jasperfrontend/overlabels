<?php

use App\Models\OverlayAccessLog;
use App\Models\OverlayAccessToken;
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
    ]);

    $token = OverlayAccessToken::factory()->create(['user_id' => $this->user->id]);
    OverlayAccessLog::create(['token_id' => $token->id, 'template_slug' => $overlay->slug, 'ip_address' => '127.0.0.1', 'accessed_at' => now()]);

    expect(ProductNav::forSlug($this->user, 'chat-plinko')['obs']['loaded'])->toBeTrue();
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
