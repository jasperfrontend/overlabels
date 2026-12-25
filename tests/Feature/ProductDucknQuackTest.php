<?php

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\BotAlias;
use App\Models\BotBuiltin;
use App\Models\BotCommand;
use App\Models\Duck;
use App\Models\ExternalIntegration;
use App\Models\OverlayControl;
use App\Models\OverlayTemplate;
use App\Models\RecipeInstance;
use App\Models\User;
use App\Services\Ducks\DuckPondGate;
use App\Services\Ducks\DuckProduct;
use App\Services\Ducks\DuckService;
use App\Services\Recipes\RecipeCatalog;
use App\Services\TwitchScopeService;
use App\Support\OverlayMarkdown;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Inertia\Testing\AssertableInertia as Assert;

uses(DatabaseTransactions::class);

/**
 * Duck'n Quack: a lower-third chat game refereed by the server. Installing it
 * puts the pond overlay in the account, and DuckProduct adds what a recipe
 * cannot: the settings row, the three chat commands, the VIP-scope cookie.
 */
function duckProductUser(array $attrs = []): User
{
    return User::factory()->create(array_merge([
        'twitch_id' => (string) fake()->unique()->randomNumber(9),
        'twitch_data' => ['login' => 'ducktester'.fake()->unique()->randomNumber(5)],
        'bot_enabled' => true,
    ], $attrs));
}

beforeEach(function () {
    // Rounds stay out of these tests.
    $this->app->instance(DuckPondGate::class, new class extends DuckPondGate
    {
        public function isOpen(User $streamer): bool
        {
            return false;
        }
    });
});

it('is listed with its hero image, which carries no provenance metadata', function () {
    $this->get('/products')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('products.5.slug', DuckProduct::SLUG)
            ->where('products.5.hero', '/products/duckn-quack-hero.jpg')
            ->where('products.5.installs', ['Overlay'])
        );

    expect(is_file(public_path('products/duckn-quack-hero.jpg')))->toBeTrue()
        ->and(file_get_contents(public_path('products/duckn-quack-hero.jpg')))->not->toContain('c2pa')
        ->and(getimagesize(public_path('products/duckn-quack-hero.jpg'))[0])->toBe(1280);
});

it('ships a pond overlay that draws the pond and reads its nine look controls', function () {
    $doc = OverlayMarkdown::parse(file_get_contents(base_path('resources/recipes/duckn-quack/pond.md')));

    expect($doc['html'])->toContain('[[[duck_pond]]]')
        ->and(array_column($doc['controls'], 'key'))->toBe(['bubble_bg', 'bubble_color', 'highlight', 'pip_color', 'duck_scale', 'bob', 'pond_height', 'ball', 'show_hint']);
});

it('tells chat what to type on the pond, behind a switch', function () {
    $html = OverlayMarkdown::parse(file_get_contents(base_path('resources/recipes/duckn-quack/pond.md')))['html'];

    expect($html)->toContain('[[[if:c:show_hint]]]');
    foreach (['!duck', '!pop', '!quack'] as $command) {
        expect($html)->toContain($command);
    }
});

it('never names a weapon or a death in its copy', function () {
    $manifest = json_encode(app(RecipeCatalog::class)->find(DuckProduct::SLUG));
    $pond = file_get_contents(base_path('resources/recipes/duckn-quack/pond.md'));

    foreach (['bullet', 'kill', 'dead', 'dies', 'weapon', 'shoot'] as $word) {
        expect(stripos($manifest.$pond, $word))->toBeFalse("the copy says \"{$word}\"");
    }
});

it('installs the pond, the settings row, the three chat commands and the VIP-scope cookie', function () {
    $user = duckProductUser();

    $response = $this->actingAs($user)->post('/products/duckn-quack/install')
        ->assertRedirect('/products/duckn-quack/install');

    expect(RecipeInstance::where('user_id', $user->id)->count())->toBe(1)
        ->and(OverlayTemplate::where('owner_id', $user->id)->where('html', 'like', '%[[[duck_pond]]]%')->exists())->toBeTrue()
        ->and(OverlayControl::where('user_id', $user->id)->where('key', 'duck_scale')->value('value'))->toBe('3')
        ->and(ExternalIntegration::where('user_id', $user->id)->where('service', 'ducks')->value('enabled'))->toBeTrue()
        ->and(BotBuiltin::where('user_id', $user->id)->whereIn('command', ['duck', 'pop', 'quack'])->count())->toBe(3);
    $response->assertCookie(TwitchScopeService::PRODUCT_SCOPE_COOKIE, 'ducks');
});

it('leaves a streamer\'s own !pop alone, and says so on the settings page', function () {
    $user = duckProductUser();
    BotCommand::create(['user_id' => $user->id, 'command' => 'pop', 'reply' => 'pop!', 'permission_level' => 'everyone', 'enabled' => true]);

    $this->actingAs($user)->post('/products/duckn-quack/install');

    expect(BotBuiltin::where('user_id', $user->id)->where('command', 'pop')->exists())->toBeFalse();
    $this->get('/products/duckn-quack/settings')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('settings/integrations/ducks')->where('ducks.commands_taken', ['pop']));
});

it('has a settings page and an integrations row only once installed', function () {
    $user = duckProductUser();
    $this->actingAs($user)->get('/products/duckn-quack/settings')->assertNotFound();
    $this->get('/settings/integrations')->assertInertia(fn (Assert $page) => $page->where(
        'services',
        fn ($services) => collect($services)->where('key', 'ducks')->isEmpty(),
    ));

    $this->post('/products/duckn-quack/install');

    $this->get('/products/duckn-quack/settings')->assertOk();
    $this->get('/settings/integrations')->assertInertia(fn (Assert $page) => $page->where(
        'services',
        fn ($services) => collect($services)->where('key', 'ducks')->where('product', DuckProduct::SLUG)->count() === 1,
    ));
});

it('sends no command words as a JSON object, so the page never reads Array.prototype.pop', function () {
    $user = duckProductUser();
    $this->actingAs($user)->post('/products/duckn-quack/install');

    $json = $this->get('/products/duckn-quack/settings', [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(request()),
    ])->assertOk()->getContent();

    expect($json)->toContain('"command_words":{}');
});

it('saves Test mode and the spawn options from the settings page', function () {
    $user = duckProductUser();
    $this->actingAs($user)->post('/products/duckn-quack/install');

    // A save confirms with the toast; Test mode is a switch that confirms itself.
    $this->patch('/settings/integrations/ducks/test-mode', ['test_mode' => true])->assertRedirect()->assertSessionMissing('success');
    $this->post('/settings/integrations/ducks', ['spawn_pops' => 2, 'auto_count' => 3, 'auto_interval' => 20])
        ->assertRedirect()->assertSessionHas('success', 'Fake duck settings saved.');
    $this->post('/settings/integrations/ducks', ['spawn_pops' => 9, 'auto_count' => 3, 'auto_interval' => 5])
        ->assertSessionHasErrors(['spawn_pops', 'auto_interval'])->assertSessionMissing('success');

    $settings = app(DuckService::class)->settings($user);
    expect(ExternalIntegration::where('user_id', $user->id)->where('service', 'ducks')->value('test_mode'))->toBeTrue()
        ->and($settings['spawn_pops'])->toBe(2)
        ->and($settings['auto_default'])->toBe(['count' => 3, 'interval' => 20]);
});

it('gives the commands the streamer\'s own words as aliases, and the originals keep working', function () {
    $user = duckProductUser();
    $this->actingAs($user)->post('/products/duckn-quack/install');

    $this->post('/settings/integrations/ducks/commands', ['duck' => '', 'pop' => '!Splash', 'quack' => 'honk'])
        ->assertRedirect()->assertSessionHas('success', 'Command words saved.');

    $aliases = BotAlias::where('user_id', $user->id)->orderBy('command')->get(['command', 'target_template', 'cooldown_seconds']);
    expect($aliases->map(fn ($a) => [$a->command, $a->target_template, $a->cooldown_seconds])->all())->toBe([
        ['honk', 'quack {*}', 0],
        ['splash', 'pop {*}', 0],
    ])
        ->and(BotBuiltin::where('user_id', $user->id)->where('command', 'pop')->exists())->toBeTrue()
        ->and(app(DuckService::class)->settings($user)['command_words'])->toBe(['pop' => 'splash', 'quack' => 'honk']);

    // Renaming again replaces the old words; clearing a field drops it.
    $this->post('/settings/integrations/ducks/commands', ['pop' => 'splash', 'quack' => ''])->assertRedirect();
    expect(BotAlias::where('user_id', $user->id)->pluck('command')->all())->toBe(['splash']);
});

it('refuses a command word that is taken, and changes nothing', function () {
    $user = duckProductUser();
    $this->actingAs($user)->post('/products/duckn-quack/install');
    BotCommand::create(['user_id' => $user->id, 'command' => 'honk', 'reply' => 'honk', 'permission_level' => 'everyone', 'enabled' => true]);
    $this->post('/settings/integrations/ducks/commands', ['pop' => 'splash']);

    $this->post('/settings/integrations/ducks/commands', ['pop' => 'splosh', 'quack' => 'honk'])->assertSessionHasErrors('quack')->assertSessionMissing('success');
    $this->post('/settings/integrations/ducks/commands', ['pop' => 'set'])->assertSessionHasErrors('pop'); // a built-in
    $this->post('/settings/integrations/ducks/commands', ['pop' => 'quack'])->assertSessionHasErrors('pop'); // another duck verb

    expect(BotAlias::where('user_id', $user->id)->pluck('command')->all())->toBe(['splash']);
});

it('opens the designer once installed', function () {
    $user = duckProductUser();
    $this->actingAs($user)->post('/products/duckn-quack/install');

    $this->get('/products/duckn-quack/design')->assertOk();
});

it('uninstalls everything it installed: the commands, the settings row, the pond', function () {
    $user = duckProductUser();
    $this->actingAs($user)->post('/products/duckn-quack/install');
    app(DuckService::class)->join($user, 'quietfox', 'QuietFox');

    $this->post('/products/duckn-quack/uninstall')->assertRedirect('/products/duckn-quack/install');

    expect(RecipeInstance::where('user_id', $user->id)->count())->toBe(0)
        ->and(BotBuiltin::where('user_id', $user->id)->whereIn('command', ['duck', 'pop', 'quack'])->count())->toBe(0)
        ->and(ExternalIntegration::where('user_id', $user->id)->where('service', 'ducks')->exists())->toBeFalse()
        ->and(Duck::where('user_id', $user->id)->count())->toBe(0);
});
