<?php

use App\Events\EventSubSetupCompleted;
use App\Jobs\FinalizeEventSubSetup;
use App\Jobs\SetupUserEventSubSubscriptions;
use App\Jobs\VerifyStreamState;
use App\Models\StreamState;
use App\Models\User;
use App\Models\UserEventsubSubscription;
use App\Services\StreamSessionService;
use App\Services\StreamStateMachineService;
use App\Services\TwitchApiService;
use App\Services\TwitchEventSubService;
use App\Services\UserEventSubManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

/** What Helix answers when asked whether the streamer is live. */
function helixStreamStatus(bool $live): array
{
    return $live
        ? ['is_live' => true, 'stream' => ['id' => '987654321', 'started_at' => now()->subHour()->toIso8601String()]]
        : ['is_live' => false, 'stream' => null];
}

/** Run the finalize job for a user, with Helix giving the answer passed in. */
function finalizeSetupWithHelix(User $user, ?array $status): void
{
    test()->mock(TwitchEventSubService::class, fn ($mock) => $mock
        ->shouldReceive('getAppAccessToken')->andReturn('app-token'));
    test()->mock(TwitchApiService::class, fn ($mock) => $mock
        ->shouldReceive('getStreamStatus')->with('app-token', $user->twitch_id)->andReturn($status));

    $manager = Mockery::mock(UserEventSubManager::class);
    $manager->shouldReceive('verifyUserSubscriptions');

    (new FinalizeEventSubSetup($user, []))->handle($manager, app(StreamStateMachineService::class));
}

test('setup job defers the completion broadcast to a delayed finalize job', function () {
    // Broadcasting from the setup job itself is the race: Twitch's challenges
    // for the last-created subscriptions are still in flight one second after
    // the creates, so statuses read at that moment undercount and the page
    // reload shows 22/27. The broadcast must come from FinalizeEventSubSetup
    // after a delay, never directly from here.
    Event::fake([EventSubSetupCompleted::class]);
    Bus::fake([FinalizeEventSubSetup::class]);

    $user = User::factory()->create();

    $manager = Mockery::mock(UserEventSubManager::class);
    $manager->shouldReceive('setupUserSubscriptions')
        ->once()
        ->andReturn([
            'created' => ['channel.follow'],
            'failed' => [],
            'existing' => [],
            'skipped_missing_scope' => [],
        ]);

    (new SetupUserEventSubSubscriptions($user))->handle($manager);

    Event::assertNotDispatched(EventSubSetupCompleted::class);
    Bus::assertDispatched(FinalizeEventSubSetup::class, function (FinalizeEventSubSetup $job) {
        return $job->delay !== null;
    });
});

test('finalize heals a row the too-early verify left stuck at pending', function () {
    // The stuck shape observed in prod: the challenge webhook arrived before
    // the row insert (its update matched nothing), the inline verify then
    // stamped the row pending, and nothing ever revisited it - while Twitch
    // had the subscription enabled the whole time.
    Event::fake([EventSubSetupCompleted::class]);

    $user = User::factory()->create(['twitch_id' => '12345']);
    $sub = UserEventsubSubscription::factory()->create([
        'user_id' => $user->id,
        'twitch_subscription_id' => 'sub-poll-progress',
        'event_type' => 'channel.poll.progress',
        'status' => 'webhook_callback_verification_pending',
    ]);

    $this->mock(TwitchEventSubService::class, function ($mock) {
        $mock->shouldReceive('getAppAccessToken')->andReturn('app-token');
        $mock->shouldReceive('getSubscriptions')
            ->with('app-token', ['user_id' => '12345'])
            ->andReturn(['data' => [
                ['id' => 'sub-poll-progress', 'status' => 'enabled'],
            ]]);
    });
    $this->mock(TwitchApiService::class, fn ($mock) => $mock
        ->shouldReceive('getStreamStatus')->andReturn(helixStreamStatus(false)));

    $results = [
        'created' => ['channel.poll.progress'],
        'failed' => [],
        'existing' => [],
        'skipped_missing_scope' => [],
    ];

    (new FinalizeEventSubSetup($user, $results))->handle(app(UserEventSubManager::class), app(StreamStateMachineService::class));

    expect($sub->fresh()->status)->toBe('enabled');

    Event::assertDispatched(EventSubSetupCompleted::class, function (EventSubSetupCompleted $event) {
        return $event->broadcasterId === '12345'
            && $event->created === ['channel.poll.progress']
            && $event->success === true;
    });
});

test('finalize still broadcasts when the re-verify blows up', function () {
    // The results are already known; a failed reconciliation must not leave
    // the settings page waiting forever.
    Event::fake([EventSubSetupCompleted::class]);

    $user = User::factory()->create(['twitch_id' => '12345']);

    $manager = Mockery::mock(UserEventSubManager::class);
    $manager->shouldReceive('verifyUserSubscriptions')
        ->once()
        ->andThrow(new Exception('twitch is down'));
    $this->mock(TwitchEventSubService::class, fn ($mock) => $mock
        ->shouldReceive('getAppAccessToken')->andReturn(null));

    (new FinalizeEventSubSetup($user, [
        'created' => [],
        'failed' => [],
        'existing' => [],
        'skipped_missing_scope' => [],
    ]))->handle($manager, app(StreamStateMachineService::class));

    Event::assertDispatched(EventSubSetupCompleted::class);
});

test('a streamer who signs up while already live is picked up as live', function () {
    // stream.online fires once, at the start of a stream. Sign up after that
    // and it never arrives, so the whole first stream counted as offline:
    // !stack answered "come back when the stream is live" to a live chat.
    Event::fake();
    Queue::fake();

    $user = User::factory()->create(['twitch_id' => '12345']);

    finalizeSetupWithHelix($user, helixStreamStatus(true));

    // Only the start of the normal check. The confidence window still decides.
    expect(StreamState::forUser($user)->state)->toBe(StreamState::STATE_STARTING)
        ->and(StreamSessionService::isLive($user))->toBeFalse();
    Queue::assertPushed(VerifyStreamState::class, 1);

    app(StreamStateMachineService::class)->verify($user);
    expect(StreamSessionService::isLive($user))->toBeFalse();

    app(StreamStateMachineService::class)->verify($user);
    expect(StreamSessionService::isLive($user))->toBeTrue()
        ->and(StreamState::forUser($user)->currentSession)->not->toBeNull();
});

test('finalize leaves an offline account offline when Twitch does not say it is live', function (?array $status) {
    Event::fake();
    Queue::fake();

    $user = User::factory()->create(['twitch_id' => '12345']);

    finalizeSetupWithHelix($user, $status);

    expect(StreamState::forUser($user)->state)->toBe(StreamState::STATE_OFFLINE);
    Queue::assertNotPushed(VerifyStreamState::class);
    Event::assertDispatched(EventSubSetupCompleted::class);
})->with([
    'not live' => [['is_live' => false, 'stream' => null]],
    'no answer' => [null],
]);

test('finalize does not touch a stream that is already being followed', function (string $state) {
    // Reconnecting and the monitor's repairs run this same job mid-stream.
    Event::fake();
    Queue::fake();

    $user = User::factory()->create(['twitch_id' => '12345']);
    StreamState::create(['user_id' => $user->id, 'state' => $state, 'confidence' => 0.5]);

    finalizeSetupWithHelix($user, helixStreamStatus(true));

    expect(StreamState::forUser($user))
        ->state->toBe($state)
        ->confidence->toBe(0.5);
    Queue::assertNotPushed(VerifyStreamState::class);
})->with([StreamState::STATE_STARTING, StreamState::STATE_LIVE, StreamState::STATE_ENDING]);

test('a live check that blows up neither fails the job nor swallows the broadcast', function () {
    Event::fake();
    Queue::fake();

    $user = User::factory()->create(['twitch_id' => '12345']);

    $this->mock(TwitchEventSubService::class, fn ($mock) => $mock
        ->shouldReceive('getAppAccessToken')->andReturn('app-token'));
    $this->mock(TwitchApiService::class, fn ($mock) => $mock
        ->shouldReceive('getStreamStatus')->once()->andThrow(new Exception('twitch is down')));
    $manager = Mockery::mock(UserEventSubManager::class);
    $manager->shouldReceive('verifyUserSubscriptions');

    (new FinalizeEventSubSetup($user, []))->handle($manager, app(StreamStateMachineService::class));

    Event::assertDispatched(EventSubSetupCompleted::class);
    expect(StreamState::forUser($user)->state)->toBe(StreamState::STATE_OFFLINE);
});
