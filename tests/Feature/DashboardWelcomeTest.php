<?php

use App\Models\RecipeInstance;
use App\Models\User;
use App\Services\Recipes\RecipeCatalog;
use App\Services\Recipes\RecipeInstaller;
use Illuminate\Foundation\Testing\DatabaseTransactions;

uses(DatabaseTransactions::class);

/*
 * A new account lands on the dashboard with nothing on stream. "New" means no
 * product installed, however old the account is; the dialog opens once, and
 * again only after a month of still having nothing installed. The card stays
 * until the first install.
 */

function welcomeUser(): User
{
    return User::factory()->create([
        'twitch_id' => (string) fake()->unique()->randomNumber(9),
        'twitch_data' => ['login' => 'welcome'.fake()->unique()->randomNumber(5)],
    ]);
}

it('greets an account with no products with the card and the dialog', function () {
    $this->freezeTime();
    $user = welcomeUser();

    $this->actingAs($user)->get('/dashboard')
        ->assertInertia(fn ($page) => $page
            ->where('isNewUser', true)
            ->where('showWelcomeDialog', true));

    expect($user->fresh()->preference('welcome_shown_at'))->toBe(now()->timestamp);
});

it('opens the dialog once but keeps the card on the next visit', function () {
    $user = welcomeUser();

    $this->actingAs($user)->get('/dashboard');

    $this->actingAs($user->fresh())->get('/dashboard')
        ->assertInertia(fn ($page) => $page
            ->where('isNewUser', true)
            ->where('showWelcomeDialog', false));
});

it('opens the dialog again for an account still without products a month later', function () {
    $user = welcomeUser();
    $user->setPreference('welcome_shown_at', now()->subDays(31)->timestamp)->save();

    $this->actingAs($user)->get('/dashboard')
        ->assertInertia(fn ($page) => $page->where('showWelcomeDialog', true));
});

it('does not reopen the dialog within the month', function () {
    $user = welcomeUser();
    $user->setPreference('welcome_shown_at', now()->subDays(10)->timestamp)->save();

    $this->actingAs($user)->get('/dashboard')
        ->assertInertia(fn ($page) => $page->where('showWelcomeDialog', false));
});

it('shows neither once a product is installed, and records nothing', function () {
    $user = welcomeUser();
    $catalog = app(RecipeCatalog::class);
    app(RecipeInstaller::class)->install($catalog->sync($catalog->find('chat-checkin')), $user, RecipeInstance::instanceSlugFrom('chat-checkin'));

    $this->actingAs($user)->get('/dashboard')
        ->assertInertia(fn ($page) => $page
            ->where('isNewUser', false)
            ->where('showWelcomeDialog', false));

    expect($user->fresh()->preference('welcome_shown_at'))->toBeNull();
});

/** The slugs on the dialog's cards, as a new account's dashboard sends them. */
function welcomeCards(): array
{
    return array_column(test()->actingAs(welcomeUser())->get('/dashboard')->assertOk()->inertiaProps('welcomeProducts'), 'slug');
}

it('offers the chosen products, each with an image and an install page that opens', function () {
    $user = welcomeUser();
    $cards = $this->actingAs($user)->get('/dashboard')->inertiaProps('welcomeProducts');

    expect(array_column($cards, 'slug'))->toBe(['twitch-chat-overlay', 'chat-plinko', 'snow-overlay']);

    foreach ($cards as $card) {
        expect($card['line'])->not->toBeEmpty()
            ->and(public_path($card['hero']))->toBeFile();

        $this->actingAs($user)->get(route('products.manage', ['slug' => $card['slug'], 'from' => 'welcome-dialog']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('products/show')
                ->where('product.slug', $card['slug'])
                ->where('product.name', $card['name'])
                ->where('installed', null));
    }
});

it('names only available products in the config, stand-ins included', function () {
    $listed = app(RecipeCatalog::class)->listed();
    $picks = [...config('welcome.products'), ...array_filter([config('welcome.seasonal')]), ...config('welcome.stand_ins')];

    foreach ($picks as $pick) {
        expect($listed)->toHaveKey($pick['slug'])
            ->and($listed[$pick['slug']]['hero'] ?? null)->not->toBeNull();
    }
});

it('fills an empty seasonal slot with the first stand-in', function () {
    config(['welcome.seasonal' => null]);

    expect(welcomeCards())->toBe(['twitch-chat-overlay', 'chat-plinko', 'chat-emote-bubbles']);
});

it('replaces a product that is not available', function (string $slug) {
    config(['welcome.seasonal' => ['slug' => $slug, 'line' => 'Gone.']]);

    expect(welcomeCards())->toBe(['twitch-chat-overlay', 'chat-plinko', 'chat-emote-bubbles']);
})->with([
    'does not exist' => 'no-such-product',
    'not listed' => 'dice',
    'listed, without an image' => 'ko-fi-alerts',
]);

it('never shows the same product twice', function () {
    config([
        'welcome.products' => [
            ['slug' => 'no-such-product', 'line' => 'Gone.'],
            ['slug' => 'chat-plinko', 'line' => 'Plinko.'],
        ],
        'welcome.seasonal' => ['slug' => 'chat-emote-bubbles', 'line' => 'Bubbles.'],
    ]);

    expect(welcomeCards())->toBe(['chat-plinko', 'chat-emote-bubbles', 'fireworks-overlay']);
});

it('sends no cards once a product is installed', function () {
    $user = welcomeUser();
    $this->actingAs($user)->post('/products/chat-plinko/install');

    $this->actingAs($user->fresh())->get('/dashboard')
        ->assertInertia(fn ($page) => $page->where('welcomeProducts', []));
});
