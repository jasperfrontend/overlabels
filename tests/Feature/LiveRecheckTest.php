<?php

use App\Events\StreamStatusChanged;
use App\Jobs\CheckForRunningStream;
use App\Jobs\VerifyStreamState;
use App\Models\BotChatOutbox;
use App\Models\ExternalIntegration;
use App\Models\StreamState;
use App\Models\User;
use App\Services\StreamSessionService;
use App\Services\StreamStateMachineService;
use App\Services\TwitchApiService;
use App\Services\TwitchEventSubService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

/**
 * A viewer uses a live-only command on a channel we hold to be offline. That
 * can be our mistake (stream.online fires once and can be missed), so the
 * refusal itself asks Twitch again, in the background.
 */
const RECHECK_CHECKING = "I don't see this stream as live yet, so I'm checking with Twitch. Give it a minute and try again!";

const RECHECK_CLOSED = [
    'tower' => 'The tower only stands while the stream is live. Come back then!',
    'checkin' => 'Checkins open when the stream is live. Come back then!',
];

beforeEach(function () {
    config(['services.twitchbot.listener_secret' => 'test-bot-secret']);
    Cache::flush();
    Queue::fake();
    Event::fake([StreamStatusChanged::class]);

    $this->user = User::factory()->create([
        'twitch_id' => '12345',
        'bot_enabled' => true,
        'twitch_data' => ['login' => 'recheckstreamer'],
    ]);

    foreach (['tower', 'checkin'] as $service) {
        ExternalIntegration::create([
            'user_id' => $this->user->id,
            'service' => $service,
            'enabled' => true,
            'settings' => ['cooldown_seconds' => 5],
        ]);
    }
});

/** One command from a new viewer each time, so the per-viewer cooldown stays out of it. */
function askWhileOffline(string $service = 'tower'): ?string
{
    static $viewer = 1000;
    $viewer++;

    return test()->postJson("/api/internal/bot/{$service}/recheckstreamer", [
        'chatter_id' => (string) $viewer,
        'chatter_login' => "viewer_{$viewer}",
        'chatter_display_name' => "Viewer{$viewer}",
        'args' => $service === 'checkin' ? 'Rotterdam, NL' : '',
    ], ['X-Internal-Secret' => 'test-bot-secret'])->assertOk()->json('reply');
}

/** Run the queued check with Twitch giving this answer: true, false, or null for none. */
function twitchAnswers(User $user, ?bool $live): void
{
    test()->mock(TwitchEventSubService::class, fn ($mock) => $mock
        ->shouldReceive('getAppAccessToken')->andReturn('app-token'));
    test()->mock(TwitchApiService::class, fn ($mock) => $mock
        ->shouldReceive('getStreamStatus')->andReturn(match ($live) {
            true => ['is_live' => true, 'stream' => ['id' => '987', 'started_at' => now()->subHour()->toIso8601String()]],
            false => ['is_live' => false, 'stream' => null],
            null => null,
        }));

    app()->call([new CheckForRunningStream($user->id), 'handle']);
}

/** The two confident checks that take "starting" to "live". */
function confirmLive(User $user): void
{
    app(StreamStateMachineService::class)->verify($user);
    app(StreamStateMachineService::class)->verify($user);
    expect(StreamSessionService::isLive($user))->toBeTrue();
}

test('a refused command asks Twitch, and the bot says so when the stream turns out to be live', function (string $service, string $command) {
    expect(askWhileOffline($service))->toBe(RECHECK_CHECKING);
    Queue::assertPushed(CheckForRunningStream::class, 1);

    twitchAnswers($this->user, true);

    // Picked up, not yet confirmed: still a refusal, and nothing promised early.
    expect(askWhileOffline($service))->toBe(RECHECK_CHECKING)
        ->and(BotChatOutbox::count())->toBe(0);
    Queue::assertPushed(CheckForRunningStream::class, 1);

    confirmLive($this->user);

    expect(BotChatOutbox::pluck('message')->all())->toBe(["Found it, you're live! {$command} away!"])
        ->and(askWhileOffline($service))->not->toBe(RECHECK_CHECKING);
})->with([
    'stack' => ['tower', '!stack'],
    'checkin' => ['checkin', '!checkin'],
]);

test('when Twitch says the stream is offline, chat hears the plain refusal', function (string $service) {
    askWhileOffline($service);
    twitchAnswers($this->user, false);

    expect(askWhileOffline($service))->toBe(RECHECK_CLOSED[$service])
        ->and(StreamState::forUser($this->user)->state)->toBe(StreamState::STATE_OFFLINE);

    // Asked again a minute later, silently: "try again" on an offline channel
    // would send the same viewer round forever.
    $this->travel(61)->seconds();
    expect(askWhileOffline($service))->toBe(RECHECK_CLOSED[$service]);
    Queue::assertPushed(CheckForRunningStream::class, 2);
})->with(['tower', 'checkin']);

test('a stream found by a silent check is announced too', function () {
    askWhileOffline();
    twitchAnswers($this->user, false);

    $this->travel(61)->seconds();
    askWhileOffline();
    twitchAnswers($this->user, true);
    confirmLive($this->user);

    expect(BotChatOutbox::count())->toBe(1);
});

test('a channel is checked at most once a minute, whichever command asks', function () {
    askWhileOffline('tower');
    askWhileOffline('checkin');
    askWhileOffline('tower');
    Queue::assertPushed(CheckForRunningStream::class, 1);

    $this->travel(61)->seconds();
    askWhileOffline('checkin');
    Queue::assertPushed(CheckForRunningStream::class, 2);
});

test('no answer from Twitch is not taken for offline', function () {
    askWhileOffline();
    twitchAnswers($this->user, null);

    $this->travel(61)->seconds();
    expect(askWhileOffline())->toBe(RECHECK_CHECKING);
    Queue::assertPushed(CheckForRunningStream::class, 2);
});

test('a stream that just ended is not looked up again', function () {
    // Helix can keep calling a stream live for a while after it ends. Believing
    // it would open a new session and reset the counters of the one that ended.
    StreamState::create(['user_id' => $this->user->id, 'state' => StreamState::STATE_OFFLINE, 'confidence' => 0, 'last_verified_at' => now()]);

    expect(askWhileOffline())->toBe(RECHECK_CLOSED['tower']);
    Queue::assertNotPushed(CheckForRunningStream::class);

    $this->travel(6)->minutes();
    expect(askWhileOffline())->toBe(RECHECK_CHECKING);
    Queue::assertPushed(CheckForRunningStream::class, 1);
});

test('a stream that is already being confirmed needs no extra check, and the waiting chat is told', function () {
    StreamState::create(['user_id' => $this->user->id, 'state' => StreamState::STATE_STARTING, 'confidence' => 0.25]);

    expect(askWhileOffline())->toBe(RECHECK_CHECKING);
    Queue::assertNotPushed(CheckForRunningStream::class);

    twitchAnswers($this->user, true);
    confirmLive($this->user);

    expect(BotChatOutbox::count())->toBe(1);
});

test('a stream that is ending is refused plainly and not looked up', function () {
    StreamState::create(['user_id' => $this->user->id, 'state' => StreamState::STATE_ENDING, 'confidence' => 0.5]);

    expect(askWhileOffline())->toBe(RECHECK_CLOSED['tower']);
    Queue::assertNotPushed(CheckForRunningStream::class);
});

test('going live says nothing when nobody asked, or when the bot was switched off', function (bool $asked) {
    if ($asked) {
        askWhileOffline();
        $this->user->update(['bot_enabled' => false]);
    }

    twitchAnswers($this->user, true);
    confirmLive($this->user);

    expect(BotChatOutbox::count())->toBe(0);
})->with(['nobody asked' => [false], 'bot switched off' => [true]]);

test('a live channel never triggers a check', function () {
    StreamState::create(['user_id' => $this->user->id, 'state' => StreamState::STATE_LIVE, 'confidence' => 1.0]);

    askWhileOffline();

    Queue::assertNotPushed(CheckForRunningStream::class);
    Queue::assertNotPushed(VerifyStreamState::class);
});
