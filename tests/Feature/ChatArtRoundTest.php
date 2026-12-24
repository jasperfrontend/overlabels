<?php

use App\Events\BotChannelsChanged;
use App\Events\ChatArtUpdated;
use App\Models\BotCommand;
use App\Models\ChatArtRound;
use App\Models\ExternalIntegration;
use App\Models\OverlayAccessToken;
use App\Models\StreamState;
use App\Models\User;
use App\Services\ChatArt\ChatArtCatalogue;
use App\Services\ChatArt\ChatArtGate;
use App\Services\ChatArt\ChatArtProduct;
use App\Services\ChatArt\ChatArtService;
use App\Support\CommandNames;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

const ART_URL = '/api/internal/bot/chat-art/artstreamer';

beforeEach(function () {
    config(['services.twitchbot.listener_secret' => 'test-bot-secret']);
    $this->user = User::factory()->create([
        'twitch_id' => '515151',
        'bot_enabled' => true,
        'twitch_data' => ['login' => 'artstreamer'],
    ]);
    $this->gate = new class extends ChatArtGate
    {
        public bool $open = true;

        public function isOpen(User $streamer): bool
        {
            return $this->open;
        }
    };
    $this->app->instance(ChatArtGate::class, $this->gate);
    $this->art = app(ChatArtService::class);
    Carbon::setTestNow(Carbon::createFromTimestamp(1_800_000_000));
});

afterEach(fn () => Carbon::setTestNow());

function installArt(User $user, array $settings = []): ExternalIntegration
{
    ChatArtProduct::installed($user);
    $integration = ExternalIntegration::where('user_id', $user->id)->where('service', ChatArtService::SERVICE)->first();
    $integration->update(['settings' => array_merge($integration->settings, $settings)]);

    return $integration;
}

function shapeCommand(string $args, string $login = 'quietfox', string $id = '111'): TestResponse
{
    return test()->postJson(ART_URL, [
        'chatter_id' => $id,
        'chatter_login' => $login,
        'chatter_display_name' => ucfirst($login),
        'args' => $args,
    ], ['X-Internal-Secret' => 'test-bot-secret']);
}

function artRound(User $user): ChatArtRound
{
    return ChatArtRound::where('user_id', $user->id)->firstOrFail();
}

function travelSeconds(float $seconds): void
{
    Carbon::setTestNow(Carbon::now()->addMilliseconds((int) round($seconds * 1000)));
}

test('without the product installed a shape does nothing, silently', function () {
    shapeCommand('5 3')->assertOk()->assertJson(['reply' => null]);

    expect(ChatArtRound::count())->toBe(0);
});

test('!shape 5 3 adds a pentagon in palette color 3 and tells every overlay', function () {
    Event::fake([ChatArtUpdated::class]);
    installArt($this->user);

    shapeCommand('5 3')->assertOk()->assertJson(['reply' => null]);

    $round = artRound($this->user);
    expect($round->state)->toBe(ChatArtRound::COLLECTING)
        ->and($round->shapes)->toHaveCount(1)
        ->and($round->shapes[0])->toMatchArray(['points' => 5, 'color' => 3, 'opacity' => 1, 'chatter' => 'quietfox'])
        ->and($round->idle_until)->toBe(ChatArtService::now() + 30);
    Event::assertDispatched(ChatArtUpdated::class, fn (ChatArtUpdated $e) => $e->broadcasterId === '515151'
        && $e->round['shapes'][0]['points'] === 5
        && $e->round['formation'] === null
        && $e->round['rules']['budget'] === 200);
});

test('a second shape from the same chatter in the same stack changes nothing', function () {
    installArt($this->user);
    shapeCommand('5 3');
    shapeCommand('9 1');

    expect(artRound($this->user)->shapes)->toHaveCount(1)
        ->and(artRound($this->user)->shapes[0]['points'])->toBe(5);
});

test('Test mode offline lets one chatter fill the stack alone', function () {
    installArt($this->user, ['max_stack' => 3])->update(['test_mode' => true]);
    shapeCommand('5 3');
    shapeCommand('9 1');
    shapeCommand('4 2');

    expect(artRound($this->user)->shapes)->toHaveCount(3)
        ->and(artRound($this->user)->state)->toBe(ChatArtRound::REVEALING);
});

test('live, one shape per chatter holds even with Test mode left on', function () {
    installArt($this->user)->update(['test_mode' => true]);
    StreamState::forUser($this->user)->update(['state' => 'live', 'confidence' => 1.0]);
    shapeCommand('5 3');
    shapeCommand('9 1');

    expect(artRound($this->user)->shapes)->toHaveCount(1);
});

test('with more shapes allowed a chatter stops at their own limit, and others still add theirs', function () {
    installArt($this->user, ['max_stack' => 10, 'multi_shape' => true, 'max_per_chatter' => 3]);
    foreach (['3 1', '4 1', '5 1', '6 1'] as $args) {
        shapeCommand($args, 'quietfox', '1');
    }
    shapeCommand('7 2', 'noodlebyte', '2');

    $shapes = artRound($this->user)->shapes;
    expect(array_column($shapes, 'chatter'))->toBe(['quietfox', 'quietfox', 'quietfox', 'noodlebyte'])
        ->and(array_column($shapes, 'points'))->toBe([3, 4, 5, 7]);
});

test('the per chatter limit counts per stack, so the next round starts at zero', function () {
    installArt($this->user, ['max_stack' => 3, 'multi_shape' => true, 'max_per_chatter' => 2]);
    shapeCommand('3 1', 'quietfox', '1');
    shapeCommand('4 1', 'quietfox', '1');
    shapeCommand('5 1', 'noodlebyte', '2');
    travelSeconds(ChatArtService::REVEAL_LEAD + ChatArtCatalogue::revealSeconds());

    shapeCommand('6 1', 'quietfox', '1');

    expect(artRound($this->user)->number)->toBe(2)
        ->and(artRound($this->user)->shapes)->toHaveCount(1);
});

test('a chatter never fills a stack alone, whatever limit is stored', function () {
    installArt($this->user, ['max_stack' => 3, 'multi_shape' => true, 'max_per_chatter' => 9]);
    foreach (['3 1', '4 1', '5 1'] as $args) {
        shapeCommand($args);
    }

    expect(artRound($this->user)->shapes)->toHaveCount(2)
        ->and(artRound($this->user)->state)->toBe(ChatArtRound::COLLECTING);
});

test('the stored limit is not used while more shapes are switched off', function () {
    installArt($this->user, ['multi_shape' => false, 'max_per_chatter' => 5]);
    shapeCommand('3 1');
    shapeCommand('4 1');

    expect(artRound($this->user)->shapes)->toHaveCount(1);
});

test('a wrong command is ignored silently', function (string $args) {
    // Neon has six colors, so 7 is out of range.
    installArt($this->user, ['palette_mode' => 'fixed', 'fixed_palette' => 'neon']);

    shapeCommand($args)->assertOk()->assertJson(['reply' => null]);

    expect(ChatArtRound::where('user_id', $this->user->id)->first()?->shapes ?? [])->toBe([]);
})->with(['', '5', '2 1', '31 1', '5 0', '5 7', 'five 3', '5 three', '-5 3', '5.5 3', '9999 1']);

test('opacity is optional and clamped to 5 to 100', function () {
    expect(ChatArtService::parse('5 3', 6)['opacity'])->toBe(1.0)
        ->and(ChatArtService::parse('5 3 40', 6)['opacity'])->toBe(0.4)
        ->and(ChatArtService::parse('5 3 40%', 6)['opacity'])->toBe(0.4)
        ->and(ChatArtService::parse('5 3 1', 6)['opacity'])->toBe(0.05)
        ->and(ChatArtService::parse('5 3 250', 6)['opacity'])->toBe(1.0)
        ->and(ChatArtService::parse('5 3 please', 6)['opacity'])->toBe(1.0);
});

test('with the gate closed a shape is ignored', function () {
    installArt($this->user);
    $this->gate->open = false;

    shapeCommand('5 3');

    expect(ChatArtRound::where('user_id', $this->user->id)->exists())->toBeFalse();
});

test('the reveal starts when the stack reaches the max stack size', function () {
    installArt($this->user, ['max_stack' => 2]);
    shapeCommand('5 3', 'quietfox', '1');
    expect(artRound($this->user)->state)->toBe(ChatArtRound::COLLECTING);

    shapeCommand('7 1', 'noodlebyte', '2');

    $round = artRound($this->user);
    expect($round->state)->toBe(ChatArtRound::REVEALING)
        ->and($round->reveal_at)->toBe(ChatArtService::now() + ChatArtService::REVEAL_LEAD)
        // Any formation: a rare one is a 1 in 30 or 1 in 60 roll, so pinning
        // 'common' here failed about one run in twenty.
        ->and(ChatArtCatalogue::formation($round->formation))->not->toBeNull()
        ->and($round->idle_until)->toBeNull();
});

test('the shape that goes over the budget shrinks to what is left, and a spent budget starts the reveal', function () {
    installArt($this->user, ['budget' => 40]);
    shapeCommand('30 1', 'a', '1');
    shapeCommand('30 2', 'b', '2');

    $round = artRound($this->user);
    expect(array_column($round->shapes, 'points'))->toBe([30, 10])
        ->and($round->state)->toBe(ChatArtRound::REVEALING);
});

test('fewer than three points left also counts as a spent budget', function () {
    installArt($this->user, ['budget' => 32]);
    shapeCommand('30 1', 'a', '1');

    expect(artRound($this->user)->state)->toBe(ChatArtRound::REVEALING);
});

test('the idle timer starts the reveal after the last shape, and every shape restarts it', function () {
    installArt($this->user, ['idle_seconds' => 30]);
    shapeCommand('5 3', 'a', '1');
    travelSeconds(20);
    shapeCommand('6 2', 'b', '2');
    travelSeconds(20);
    $this->art->evaluate($this->user);
    expect(artRound($this->user)->state)->toBe(ChatArtRound::COLLECTING);

    travelSeconds(10);
    $this->art->evaluate($this->user);

    expect(artRound($this->user)->state)->toBe(ChatArtRound::REVEALING)
        ->and(artRound($this->user)->reveal_at)->toBe(ChatArtService::now());
});

test('a stack of one reveals too', function () {
    installArt($this->user);
    shapeCommand('3 1');
    travelSeconds(31);
    $this->art->evaluate($this->user);

    expect(artRound($this->user)->state)->toBe(ChatArtRound::REVEALING);
});

test('a shape during the reveal is ignored, and after it a new round collects at once', function () {
    installArt($this->user, ['max_stack' => 1]);
    shapeCommand('5 3', 'a', '1');
    $first = artRound($this->user);

    shapeCommand('6 2', 'b', '2');
    expect(artRound($this->user)->shapes)->toHaveCount(1);

    travelSeconds(ChatArtService::REVEAL_LEAD + ChatArtCatalogue::revealSeconds());
    $this->art->evaluate($this->user);

    $next = artRound($this->user);
    expect($next->state)->toBe(ChatArtRound::COLLECTING)
        ->and($next->number)->toBe($first->number + 1)
        ->and($next->shapes)->toBe([])
        ->and($next->formation)->toBeNull();

    shapeCommand('6 2', 'b', '2');
    expect(artRound($this->user)->shapes)->toHaveCount(1);
});

test('a cooldown keeps chat out between rounds', function () {
    installArt($this->user, ['max_stack' => 1, 'cooldown_seconds' => 60]);
    shapeCommand('5 3', 'a', '1');
    travelSeconds(ChatArtService::REVEAL_LEAD + ChatArtCatalogue::revealSeconds());
    $this->art->evaluate($this->user);
    expect(artRound($this->user)->state)->toBe(ChatArtRound::COOLDOWN);

    shapeCommand('6 2', 'b', '2');
    expect(artRound($this->user)->shapes)->toBe([]);

    travelSeconds(60);
    shapeCommand('6 2', 'b', '2');
    expect(artRound($this->user)->number)->toBe(2)
        ->and(artRound($this->user)->shapes)->toHaveCount(1);
});

test('D1: a waiting stack keeps its idle timer while the gate is closed and resumes when it opens', function () {
    installArt($this->user, ['idle_seconds' => 30]);
    shapeCommand('5 3');
    travelSeconds(10);

    $this->gate->open = false;
    $this->art->evaluate($this->user);
    $round = artRound($this->user);
    expect($round->idle_until)->toBeNull()
        ->and($round->idle_left)->toBe(20.0);

    // Days later, nothing has happened to it.
    travelSeconds(3 * 86400);
    $this->art->evaluate($this->user);
    expect(artRound($this->user)->state)->toBe(ChatArtRound::COLLECTING);

    $this->gate->open = true;
    $this->art->evaluate($this->user);
    expect(artRound($this->user)->idle_until)->toBe(ChatArtService::now() + 20);

    travelSeconds(20);
    $this->art->evaluate($this->user);
    expect(artRound($this->user)->state)->toBe(ChatArtRound::REVEALING);
});

test('the command map carries the streamer word as type chat_art, and drops it on uninstall', function () {
    $map = fn () => collect($this->getJson('/api/internal/bot/commands', ['X-Internal-Secret' => 'test-bot-secret'])->json('channels.artstreamer'));

    expect($map()->where('type', 'chat_art'))->toBeEmpty();

    installArt($this->user);
    expect($map()->firstWhere('type', 'chat_art'))->toBe(['command' => 'shape', 'permission_level' => 'everyone', 'type' => 'chat_art']);

    $this->art->setCommand($this->user, '!Paint');
    expect($map()->firstWhere('type', 'chat_art')['command'])->toBe('paint');

    ChatArtProduct::uninstalled($this->user);
    expect($map()->where('type', 'chat_art'))->toBeEmpty();
});

test('a new word, an install and an uninstall push a command map refresh to the bot; a donation webhook does not', function () {
    // The announcer speaks once per request, and making the user already did.
    app()->forgetScopedInstances();
    Event::fake([BotChannelsChanged::class]);
    installArt($this->user);
    Event::assertDispatched(BotChannelsChanged::class);

    app()->forgetScopedInstances();
    Event::fake([BotChannelsChanged::class]);
    $this->art->setCommand($this->user, 'paint');
    Event::assertDispatched(BotChannelsChanged::class);

    app()->forgetScopedInstances();
    Event::fake([BotChannelsChanged::class]);
    ExternalIntegration::create(['user_id' => $this->user->id, 'service' => 'kofi', 'enabled' => true, 'settings' => []])
        ->update(['last_received_at' => now()]);
    Event::assertNotDispatched(BotChannelsChanged::class);

    app()->forgetScopedInstances();
    Event::fake([BotChannelsChanged::class]);
    ChatArtProduct::uninstalled($this->user);
    Event::assertDispatched(BotChannelsChanged::class);
});

test('the command word is refused when another chat command answers to it, both ways', function () {
    installArt($this->user);
    BotCommand::create(['user_id' => $this->user->id, 'command' => 'paint', 'reply' => 'hi', 'permission_level' => 'everyone', 'enabled' => true]);

    expect(fn () => $this->art->setCommand($this->user, 'paint'))->toThrow(ValidationException::class)
        ->and(fn () => $this->art->setCommand($this->user, 'control'))->toThrow(ValidationException::class)
        ->and(fn () => $this->art->setCommand($this->user, 'two words'))->toThrow(ValidationException::class)
        // Saving the word it already has is not a clash with itself.
        ->and($this->art->setCommand($this->user, 'shape'))->toBe('shape')
        // And the other way round: every other save path asks CommandNames.
        ->and(CommandNames::owner($this->user->id, 'shape'))->toBe('your Chat Makes Art command');
});

test('install takes !shape only when it is free', function () {
    BotCommand::create(['user_id' => $this->user->id, 'command' => 'shape', 'reply' => 'hi', 'permission_level' => 'everyone', 'enabled' => true]);

    installArt($this->user);

    expect($this->art->settings($this->user)['command'])->toBeNull()
        ->and($this->art->settings($this->user)['budget'])->toBe(200);
});

test('a viewer who asked to be forgotten adds nothing', function () {
    installArt($this->user);
    DB::table('viewer_erasures')->insert(['twitch_id' => '111', 'erased_at' => now()]);

    shapeCommand('5 3', 'quietfox', '111');

    expect(ChatArtRound::where('user_id', $this->user->id)->exists())->toBeFalse();
});

test('only the OBS chat art channel of the token owner can be joined with an overlay token', function () {
    config(['broadcasting.connections.reverb.key' => 'test-key', 'broadcasting.connections.reverb.secret' => 'test-secret']);
    $plain = bin2hex(random_bytes(32));
    OverlayAccessToken::create(['user_id' => $this->user->id, 'token_hash' => hash('sha256', $plain), 'token_prefix' => substr($plain, 0, 8), 'name' => 'art', 'is_active' => true]);
    $auth = fn (string $channel) => $this->postJson('/api/overlay/broadcasting/auth', ['slug' => 'any', 'token' => $plain, 'socket_id' => '123.456', 'channel_name' => $channel]);

    $auth('private-chat-art.'.$this->user->twitch_id)->assertOk()->assertJsonStructure(['auth']);
    $auth('private-chat-art.999999999')->assertForbidden();
});

test('the server reads the same catalogue the renderer does', function () {
    $ids = array_column(ChatArtCatalogue::formations(), 'id');
    $files = collect(glob(resource_path('js/chatArt/formations/*.ts')))
        ->map(fn (string $f) => basename($f, '.ts'))
        ->map(fn (string $f) => strtolower(preg_replace('/(?<!^)[A-Z]/', '_$0', $f)))
        ->sort()->values()->all();

    expect(collect($ids)->sort()->values()->all())->toBe($files)
        ->and(ChatArtCatalogue::revealSeconds())->toBe(14.5)
        ->and(array_column(ChatArtCatalogue::palettes(), 'id'))->toBe(['neon', 'candy', 'ocean', 'sunset', 'forest']);
});
