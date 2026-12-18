<?php

use App\Models\StreamSession;
use App\Models\StreamState;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;

uses(DatabaseTransactions::class);

function liveTestUser(string $name): User
{
    return User::factory()->create(['name' => $name, 'twitch_id' => (string) fake()->unique()->randomNumber(9)]);
}

function liveTestState(User $user, string $state, float $confidence): void
{
    StreamState::create(['user_id' => $user->id, 'state' => $state, 'confidence' => $confidence]);
}

test('the live list and the dashboard card show only confidently live streamers', function () {
    $admin = User::factory()->create(['twitch_id' => (string) fake()->unique()->randomNumber(9), 'role' => 'admin']);

    $live = liveTestUser('live_streamer');
    liveTestState($live, StreamState::STATE_LIVE, 1.0);
    liveTestState(liveTestUser('unconfirmed_streamer'), StreamState::STATE_LIVE, 0.5);
    liveTestState(liveTestUser('starting_streamer'), StreamState::STATE_STARTING, 0.25);
    liveTestState(liveTestUser('offline_streamer'), StreamState::STATE_OFFLINE, 1.0);
    $deleted = liveTestUser('deleted_streamer');
    liveTestState($deleted, StreamState::STATE_LIVE, 1.0);
    $deleted->delete();

    $props = $this->actingAs($admin)->get(route('admin.live.index'))->assertOk()->viewData('page')['props'];
    $rows = collect($props['rows']['data']);

    expect($rows)->toHaveCount(1)
        ->and($rows->first()['streamer_id'])->toBe($live->id)
        ->and($rows->first()['streamer_name'])->toBe('live_streamer');

    $stats = $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk()->viewData('page')['props']['stats'];

    expect($stats['live_now'])->toBe(1);
});

test('the live list shows when the current session started', function () {
    $admin = User::factory()->create(['twitch_id' => (string) fake()->unique()->randomNumber(9), 'role' => 'admin']);
    $streamer = liveTestUser('session_streamer');
    $session = StreamSession::create(['user_id' => $streamer->id, 'started_at' => '2026-12-18 19:30:00']);
    StreamState::create([
        'user_id' => $streamer->id,
        'state' => StreamState::STATE_LIVE,
        'confidence' => 1.0,
        'current_session_id' => $session->id,
    ]);

    $rows = $this->actingAs($admin)->get(route('admin.live.index'))->assertOk()->viewData('page')['props']['rows']['data'];

    expect($rows[0]['live_since'])->toBe('2026-12-18T19:30:00.000000Z');
});

test('the live list is admin only', function () {
    $user = User::factory()->create(['twitch_id' => (string) fake()->unique()->randomNumber(9)]);

    $this->actingAs($user)->get(route('admin.live.index'))->assertNotFound();
});
