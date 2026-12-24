<?php

use App\Models\ExternalIntegration;
use App\Models\RecipeInstance;
use App\Models\User;
use App\Services\ChatArt\ChatArtGate;
use App\Services\ChatArt\ChatArtProduct;
use App\Services\ChatArt\ChatArtService;
use App\Services\Recipes\RecipeCatalog;
use App\Services\Recipes\RecipeInstaller;
use App\Services\Recipes\RecipeManifestValidator;
use App\Services\TwitchApiService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Inertia\Testing\AssertableInertia as Assert;

uses(DatabaseTransactions::class);

/**
 * Chat Makes Art's settings page, /settings/integrations/chat-makes-art: the
 * Duck'n Quack arrangement. It 404s unless the product is installed, hands
 * every change to ChatArtService, and the integrations overview lists the
 * product on the same condition.
 */
function chatArtSettingsUser(): User
{
    return User::factory()->create([
        'twitch_id' => (string) fake()->unique()->randomNumber(9),
        'twitch_data' => ['login' => 'artsettings'.fake()->unique()->randomNumber(5)],
        'bot_enabled' => true,
        'access_token' => 'fake-twitch-token',
    ]);
}

function installChatArtForSettings(User $user): void
{
    $catalog = app(RecipeCatalog::class);
    $recipe = $catalog->sync($catalog->find(ChatArtProduct::SLUG));
    app(RecipeInstaller::class)->install($recipe, $user, RecipeInstance::instanceSlugFrom(ChatArtProduct::SLUG));
    ChatArtProduct::installed($user);
}

function chatArtSettingsOf(User $user): array
{
    return ExternalIntegration::where('user_id', $user->id)->where('service', ChatArtService::SERVICE)->firstOrFail()->settings;
}

beforeEach(function () {
    $this->mock(TwitchApiService::class, function ($mock) {
        $mock->shouldReceive('getExtendedUserData')->andReturn([]);
        $mock->shouldReceive('enrichEventWithUserAvatars')->andReturnUsing(fn ($t, $e) => $e);
    });
    $this->app->instance(ChatArtGate::class, new class extends ChatArtGate
    {
        public function isOpen(User $streamer): bool
        {
            return false;
        }
    });
    $this->user = chatArtSettingsUser();
});

it('is not there for an account without the product', function () {
    $this->actingAs($this->user)->get('/settings/integrations/chat-makes-art')->assertNotFound();
    $this->actingAs($this->user)->post('/settings/integrations/chat-makes-art/rules', ['max_stack' => 5, 'budget' => 200, 'idle_seconds' => 30, 'cooldown_seconds' => 0])->assertNotFound();
});

it('shows the rules, the palettes and the formations once installed', function () {
    installChatArtForSettings($this->user);

    $this->actingAs($this->user)
        ->get('/settings/integrations/chat-makes-art')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/integrations/chat-makes-art')
            ->where('art.command', 'shape')
            ->where('art.budget', 200)
            ->where('art.multi_shape', false)
            ->where('art.max_per_chatter', ChatArtService::PER_CHATTER_MIN)
            ->where('art.test_mode', false)
            ->where('art.palette_mode', 'random')
            ->has('art.palettes', 5)
            ->has('art.formations', 12)
            ->where('art.limits.budget_min', ChatArtService::BUDGET_MIN)
            ->where('art.limits.budget_max', ChatArtService::BUDGET_MAX)
            ->where('art.round', null)
        );
});

it('saves the game rules and refuses a budget out of range', function () {
    installChatArtForSettings($this->user);

    $this->actingAs($this->user)
        ->post('/settings/integrations/chat-makes-art/rules', ['max_stack' => 6, 'budget' => 300, 'idle_seconds' => 45, 'cooldown_seconds' => 10])
        ->assertSessionHasNoErrors();

    expect(app(ChatArtService::class)->settings($this->user))
        ->toMatchArray(['max_stack' => 6, 'budget' => 300, 'idle_seconds' => 45, 'cooldown_seconds' => 10]);

    $this->actingAs($this->user)
        ->post('/settings/integrations/chat-makes-art/rules', ['max_stack' => 6, 'budget' => 601, 'idle_seconds' => 45, 'cooldown_seconds' => 10])
        ->assertSessionHasErrors('budget');

    expect(app(ChatArtService::class)->settings($this->user)['budget'])->toBe(300);
});

it('saves more shapes per viewer, lower than the shapes per round', function () {
    installChatArtForSettings($this->user);
    $as = $this->actingAs($this->user);
    $rules = fn (array $over) => $over + ['max_stack' => 6, 'budget' => 200, 'idle_seconds' => 30, 'cooldown_seconds' => 0, 'multi_shape' => true];
    $url = '/settings/integrations/chat-makes-art/rules';

    $as->post($url, $rules(['max_per_chatter' => 5]))->assertSessionHasNoErrors();
    expect(chatArtSettingsOf($this->user))->toMatchArray(['multi_shape' => true, 'max_per_chatter' => 5]);

    $as->post($url, $rules(['max_per_chatter' => 6]))
        ->assertSessionHasErrors(['max_per_chatter' => 'Pick a number from 2 to 5, lower than Shapes per round.']);
    $as->post($url, $rules(['max_per_chatter' => 1]))->assertSessionHasErrors('max_per_chatter');
    $as->post($url, $rules(['max_per_chatter' => null]))->assertSessionHasErrors('max_per_chatter');
    $as->post($url, $rules(['max_stack' => 2, 'max_per_chatter' => 2]))
        ->assertSessionHasErrors(['max_per_chatter' => 'Set Shapes per round to 3 or more to allow more than one shape per viewer.']);
    expect(chatArtSettingsOf($this->user))->toMatchArray(['max_stack' => 6, 'max_per_chatter' => 5]);

    // Switched off, the number is kept as it was and not judged.
    $as->post($url, $rules(['max_stack' => 2, 'multi_shape' => false, 'max_per_chatter' => null]))->assertSessionHasNoErrors();
    expect(chatArtSettingsOf($this->user))->toMatchArray(['max_stack' => 2, 'multi_shape' => false, 'max_per_chatter' => 5]);
});

it('changes the command word through the service, which refuses two words', function () {
    installChatArtForSettings($this->user);

    $this->actingAs($this->user)->post('/settings/integrations/chat-makes-art/command', ['command' => '!poly'])->assertSessionHasNoErrors();
    expect(chatArtSettingsOf($this->user)['command'])->toBe('poly');

    $this->actingAs($this->user)->post('/settings/integrations/chat-makes-art/command', ['command' => 'two words'])->assertSessionHasErrors('command');
    expect(chatArtSettingsOf($this->user)['command'])->toBe('poly');
});

it('saves an own palette, lists it with its warnings, and deletes it', function () {
    installChatArtForSettings($this->user);

    $this->actingAs($this->user)
        ->post('/settings/integrations/chat-makes-art/palettes', ['name' => 'Night', 'colors' => ['#111111', '#ff006e', '#ff006f']])
        ->assertSessionHasNoErrors();

    $own = null;
    $this->actingAs($this->user)
        ->get('/settings/integrations/chat-makes-art')
        ->assertInertia(function (Assert $page) use (&$own) {
            $own = collect($page->toArray()['props']['art']['palettes'])->firstWhere('own', true);
        });

    expect($own['name'])->toBe('Night')
        ->and($own['warnings'])->not->toBeEmpty();

    $this->actingAs($this->user)->delete('/settings/integrations/chat-makes-art/palettes/'.$own['id'])->assertSessionHasNoErrors();
    expect(app(ChatArtService::class)->palettesFor($this->user))->toHaveCount(5);
});

it('saves the palette choice, the formations and the announcement switch', function () {
    installChatArtForSettings($this->user);

    $this->actingAs($this->user)
        ->post('/settings/integrations/chat-makes-art/palette-choice', ['palette_mode' => 'fixed', 'palettes_enabled' => ['neon'], 'fixed_palette' => 'ocean'])
        ->assertSessionHasNoErrors();

    $this->actingAs($this->user)
        ->post('/settings/integrations/chat-makes-art/formations', ['formations_enabled' => ['sunflower', 'heart'], 'announce' => false])
        ->assertSessionHasNoErrors();

    expect(chatArtSettingsOf($this->user))->toMatchArray([
        'palette_mode' => 'fixed',
        'fixed_palette' => 'ocean',
        'announce' => false,
    ]);

    // At least one common formation has to stay on: a rare one alone is refused.
    $this->actingAs($this->user)
        ->post('/settings/integrations/chat-makes-art/formations', ['formations_enabled' => ['heart'], 'announce' => true])
        ->assertSessionHasErrors();
});

// A save leaves the form looking as it did, so it confirms with the toast
// AppLayout shows for a success flash. Test mode is a switch that flips where
// you clicked it, so it confirms itself and flashes nothing.
it('confirms every save with a toast, and Test mode with none', function () {
    installChatArtForSettings($this->user);
    $base = '/settings/integrations/chat-makes-art';
    $as = $this->actingAs($this->user);

    $as->post("$base/command", ['command' => 'poly'])->assertSessionHas('success', 'Chat command saved.');
    $as->post("$base/rules", ['max_stack' => 6, 'budget' => 300, 'idle_seconds' => 45, 'cooldown_seconds' => 10])
        ->assertSessionHas('success', 'Rules saved.');
    $as->post("$base/palette-choice", ['palette_mode' => 'random', 'palettes_enabled' => ['neon'], 'fixed_palette' => null])
        ->assertSessionHas('success', 'Palettes saved.');
    $as->post("$base/formations", ['formations_enabled' => ['sunflower'], 'announce' => true])->assertSessionHas('success', 'Formations saved.');
    $as->post("$base/palettes", ['name' => 'Night', 'colors' => ['#111111', '#ff006e', '#00ffaa']])
        ->assertSessionHas('success', 'Palette Night saved.');

    $own = collect(app(ChatArtService::class)->palettesFor($this->user))->firstWhere('own', true);
    $as->put("$base/palettes/{$own['id']}", ['name' => 'Midnight', 'colors' => ['#111111', '#ff006e', '#00ffaa']])
        ->assertSessionHas('success', 'Palette Midnight saved.');
    $as->delete("$base/palettes/{$own['id']}")->assertSessionHas('success', 'Palette deleted.');

    $as->patch("$base/test-mode", ['test_mode' => true])->assertSessionMissing('success');
});

it('switches Test mode', function () {
    installChatArtForSettings($this->user);

    $this->actingAs($this->user)->patch('/settings/integrations/chat-makes-art/test-mode', ['test_mode' => true])->assertSessionHasNoErrors();

    expect(ExternalIntegration::where('user_id', $this->user->id)->where('service', ChatArtService::SERVICE)->value('test_mode'))->toBeTrue();
});

it('is listed on the integrations overview only once installed', function () {
    $rows = function () {
        $found = null;
        $this->actingAs($this->user)
            ->get('/settings/integrations')
            ->assertInertia(function (Assert $page) use (&$found) {
                $found = collect($page->toArray()['props']['services'])->firstWhere('key', 'chat_art');
            });

        return $found;
    };

    expect($rows())->toBeNull();

    installChatArtForSettings($this->user);

    expect($rows())->toMatchArray([
        'url_slug' => 'chat-makes-art',
        'name' => 'Chat Makes Art',
        'status' => 'Listening for !shape',
    ]);
});

it('links the install page to the settings page, and the settings page back to both', function () {
    installChatArtForSettings($this->user);

    $this->actingAs($this->user)
        ->get('/products/chat-makes-art/install')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('product.settings.links.0.url', route('settings.integrations.chat-art.show'))
            ->has('product.settings.texts', 1));

    $this->actingAs($this->user)
        ->get('/settings/integrations/chat-makes-art')
        ->assertInertia(fn (Assert $page) => $page
            ->where('back.installer', route('products.manage', 'chat-makes-art'))
            ->where('back.designer', route('products.design', 'chat-makes-art')));
});

it('refuses a settings link to a route that does not exist or takes parameters', function () {
    $manifest = json_decode(file_get_contents(base_path('resources/recipes/chat-makes-art/manifest.json')), true);
    $validator = new RecipeManifestValidator;

    $manifest['settings']['links'][0]['route'] = 'settings.integrations.nope.show';
    expect(array_column($validator->validate($manifest)['errors'], 'pointer'))->toContain('/settings/links/0/route');

    $manifest['settings']['links'][0]['route'] = 'products.manage';
    expect(array_column($validator->validate($manifest)['errors'], 'pointer'))->toContain('/settings/links/0/route');
});
