<?php

use App\Http\Controllers\Api\Internal\BotDuckController;
use App\Models\BotBuiltin;
use App\Models\BotCommand;
use App\Models\Duck;
use App\Models\DuckPond;
use App\Models\ExternalIntegration;
use App\Models\User;
use App\Services\Bot\BotChatAdminService;
use App\Services\Ducks\DuckPondGate;
use App\Services\Ducks\DuckService;
use App\Services\TwitchApiService;
use App\Services\TwitchTokenService;
use App\Services\ViewerErasureService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;

uses(RefreshDatabase::class);

const DUCK_URL = '/api/internal/bot/duck/duckstreamer';

beforeEach(function () {
    config(['services.twitchbot.listener_secret' => 'test-bot-secret']);
    $this->user = User::factory()->create([
        'twitch_id' => '424242',
        'bot_enabled' => true,
        'twitch_data' => ['login' => 'duckstreamer'],
    ]);
    $this->gate = new class extends DuckPondGate
    {
        public function isOpen(User $streamer): bool
        {
            return true;
        }
    };
    $this->app->instance(DuckPondGate::class, $this->gate);

    // Starting pops ask Helix for the chatter's sub tier; nobody is subscribed here.
    $this->mock(TwitchTokenService::class, fn ($m) => $m->shouldReceive('ensureValidToken')->andReturnTrue());
    $this->mock(TwitchApiService::class, fn ($m) => $m->shouldReceive('getUserSubscriptionTier')->andReturnNull());
});

function installDucks(User $user): ExternalIntegration
{
    BotBuiltin::installFor($user, 'ducks');

    return ExternalIntegration::create(['user_id' => $user->id, 'service' => 'ducks', 'enabled' => true, 'settings' => []]);
}

function duckCommand(string $action, string $login = 'quietfox', string $args = '', string $id = '111'): TestResponse
{
    return test()->postJson(DUCK_URL, [
        'action' => $action,
        'chatter_id' => $id,
        'chatter_login' => $login,
        'chatter_display_name' => ucfirst($login),
        'args' => $args,
    ], ['X-Internal-Secret' => 'test-bot-secret']);
}

test('without the product installed the commands do nothing, silently', function () {
    duckCommand('join')->assertOk()->assertJson(['reply' => null]);

    expect(Duck::count())->toBe(0);
});

test('!duck joins the pond, and the bot is told to say nothing', function () {
    installDucks($this->user);

    duckCommand('join')->assertOk()->assertJson(['reply' => null]);

    $duck = Duck::where('user_id', $this->user->id)->first();
    expect($duck->chatter_login)->toBe('quietfox')
        ->and($duck->chatter_display_name)->toBe('Quietfox')
        ->and($duck->chatter_twitch_id)->toBe('111');
});

test('!pop reads left and right, and a short l and r', function () {
    expect(BotDuckController::side('left'))->toBe(-1)
        ->and(BotDuckController::side('R please'))->toBe(1)
        ->and(BotDuckController::side(''))->toBeNull()
        ->and(BotDuckController::side('up'))->toBeNull();
});

test('!pop during a live round spends a pop; !quack quacks', function () {
    installDucks($this->user);
    duckCommand('join', 'quietfox', '', '111');
    duckCommand('join', 'noodlebyte', '', '222');
    DuckPond::where('user_id', $this->user->id)->update(['state' => DuckPond::LIVE, 'state_until' => null, 'round' => 1]);

    duckCommand('pop', 'quietfox', 'left', '111')->assertOk();
    duckCommand('quack', 'noodlebyte', '', '222')->assertOk();

    expect(Duck::where('chatter_login', 'quietfox')->value('pops'))->toBe(0)
        ->and(Duck::where('chatter_login', 'noodlebyte')->value('quacks_left'))->toBe(DuckService::QUACKS_PER_ROUND - 1);
});

test('!quack without a duck joins first, like !pop, and the new duck quacks', function () {
    installDucks($this->user);

    duckCommand('quack', 'quietfox', '', '111')->assertOk()->assertJson(['reply' => null]);

    $duck = Duck::where('user_id', $this->user->id)->sole();
    expect($duck->chatter_login)->toBe('quietfox')
        ->and($duck->chatter_twitch_id)->toBe('111')
        ->and($duck->quacks_left)->toBe(DuckService::QUACKS_PER_ROUND - 1);
});

test('a viewer who asked to be forgotten gets no duck', function () {
    installDucks($this->user);
    $this->mock(ViewerErasureService::class, fn ($m) => $m->shouldReceive('isSuppressed')->andReturnTrue());

    duckCommand('join')->assertOk()->assertJson(['reply' => null]);

    expect(Duck::count())->toBe(0);
});

test('the duck commands exist only for channels that install the product', function () {
    BotBuiltin::seedDefaults($this->user);
    $seeded = BotBuiltin::where('user_id', $this->user->id)->pluck('command')->all();

    expect($seeded)->not->toContain('duck')->not->toContain('pop')->not->toContain('quack')
        ->and(array_column(BotBuiltin::DEFAULTS, 'command'))->not->toContain('pop'); // so nobody's custom !pop is reserved

    installDucks($this->user);
    expect(BotBuiltin::where('user_id', $this->user->id)->whereIn('command', ['duck', 'pop', 'quack'])->count())->toBe(3)
        ->and(BotBuiltin::ownerOf('pop'))->toBe(BotBuiltin::OWNER_PRODUCT)
        ->and(BotBuiltin::serviceOf('pop'))->toBe('ducks');

    BotBuiltin::uninstallFor($this->user, 'ducks');
    expect(BotBuiltin::where('user_id', $this->user->id)->whereIn('command', ['duck', 'pop', 'quack'])->count())->toBe(0);
});

test('installing never takes a command name the streamer already uses', function () {
    BotCommand::create(['user_id' => $this->user->id, 'command' => 'pop', 'reply' => 'pop goes the weasel', 'permission_level' => 'everyone', 'enabled' => true]);

    $skipped = BotBuiltin::installFor($this->user, 'ducks');

    expect($skipped)->toBe(['pop'])
        ->and(BotBuiltin::where('user_id', $this->user->id)->where('command', 'pop')->exists())->toBeFalse()
        ->and(BotBuiltin::where('user_id', $this->user->id)->where('command', 'duck')->exists())->toBeTrue();
});

test('!ol duck start skips the countdown, and needs two ducks', function () {
    installDucks($this->user);
    $admin = app(BotChatAdminService::class);
    duckCommand('join', 'quietfox', '', '111');

    expect($admin->dispatch($this->user, ['subject' => 'duck', 'action' => 'start']))->toContain('2 ducks');

    duckCommand('join', 'noodlebyte', '', '222'); // the countdown starts by itself
    expect(DuckPond::where('user_id', $this->user->id)->value('state'))->toBe(DuckPond::STARTING)
        ->and($admin->dispatch($this->user, ['subject' => 'duck', 'action' => 'start']))->toBe('round 1 is on!')
        ->and(DuckPond::where('user_id', $this->user->id)->value('state'))->toBe(DuckPond::LIVE);
});

test('!ol duck stop ends the round with nothing decided, and no round starts until !ol duck start', function () {
    installDucks($this->user);
    $admin = app(BotChatAdminService::class);
    duckCommand('join', 'quietfox', '', '111');
    duckCommand('join', 'noodlebyte', '', '222');

    $admin->dispatch($this->user, ['subject' => 'duck', 'action' => 'stop']);
    $pond = DuckPond::where('user_id', $this->user->id)->first();
    expect($pond->state)->toBe(DuckPond::RESTING)
        ->and($pond->paused)->toBeTrue()
        ->and($pond->champion_duck_id)->toBeNull();

    duckCommand('join', 'pixelmoth', '', '333'); // three ducks, an open gate - and still resting
    expect(DuckPond::where('user_id', $this->user->id)->value('state'))->toBe(DuckPond::RESTING);

    $admin->dispatch($this->user, ['subject' => 'duck', 'action' => 'start']);
    expect(DuckPond::where('user_id', $this->user->id)->value('state'))->toBe(DuckPond::LIVE);
});

test('!ol duck reset brings the hit ducks back and starts a fresh countdown; the voided round does not count', function () {
    installDucks($this->user);
    $admin = app(BotChatAdminService::class);
    duckCommand('join', 'quietfox', '', '111');
    duckCommand('join', 'noodlebyte', '', '222');
    DuckPond::where('user_id', $this->user->id)->update(['state' => DuckPond::LIVE, 'state_until' => null, 'round' => 3]);
    Duck::where('chatter_login', 'noodlebyte')->update(['hit_at' => DuckService::now() + 0.5]);

    $admin->dispatch($this->user, ['subject' => 'duck', 'action' => 'reset']);

    $pond = DuckPond::where('user_id', $this->user->id)->first();
    expect($pond->state)->toBe(DuckPond::STARTING)
        ->and($pond->round)->toBe(2)
        ->and(Duck::where('chatter_login', 'noodlebyte')->value('hit_at'))->toBeNull();
});

test('!ol duck reload tops every duck back up to a full magazine and changes nothing else', function () {
    installDucks($this->user);
    duckCommand('join', 'quietfox', '', '111');
    duckCommand('join', 'noodlebyte', '', '222');
    DuckPond::where('user_id', $this->user->id)->update(['state' => DuckPond::LIVE, 'state_until' => null, 'round' => 2]);
    Duck::where('chatter_login', 'quietfox')->update(['pops' => 0]);

    $reply = app(BotChatAdminService::class)->dispatch($this->user, ['subject' => 'duck', 'action' => 'reload']);

    expect($reply)->toBe('reloaded - every duck has 3 pops')
        ->and(Duck::where('user_id', $this->user->id)->pluck('pops')->all())->toBe([3, 3])
        ->and(DuckPond::where('user_id', $this->user->id)->value('round'))->toBe(2);
});

test('!ol duck disable switches the game off, enable on again', function () {
    $integration = installDucks($this->user);
    $admin = app(BotChatAdminService::class);

    $admin->dispatch($this->user, ['subject' => 'duck', 'action' => 'disable']);
    expect($integration->fresh()->enabled)->toBeFalse();
    duckCommand('join')->assertOk();
    expect(Duck::count())->toBe(0);

    $admin->dispatch($this->user, ['subject' => 'duck', 'action' => 'enable']);
    duckCommand('join')->assertOk();
    expect($integration->fresh()->enabled)->toBeTrue()
        ->and(Duck::count())->toBe(1);
});

test('an unknown !ol duck verb answers with the list', function () {
    expect(app(BotChatAdminService::class)->dispatch($this->user, ['subject' => 'duck', 'action' => 'fly']))
        ->toBe('do you mean !ol duck [start, stop, reset, reload, spawn, options, disable, enable]');
});
