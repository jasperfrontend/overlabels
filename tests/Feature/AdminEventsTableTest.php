<?php

use App\Models\ExternalEvent;
use App\Models\TwitchEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;

uses(DatabaseTransactions::class);

// /admin/events through the shared admin table (AT3): both sources, found by the
// streamer's name, and never a payload on the page.

function eventsTableUser(array $attrs = []): User
{
    return User::factory()->create(array_merge([
        'twitch_id' => (string) fake()->unique()->randomNumber(9),
    ], $attrs));
}

function eventsTableTwitch(User $user, string $type, array $attrs = []): TwitchEvent
{
    return TwitchEvent::create(array_merge([
        'user_id' => $user->id,
        'event_type' => $type,
        'event_data' => ['user_name' => 'SecretViewer'],
        'twitch_timestamp' => now(),
        'processed' => false,
    ], $attrs));
}

function eventsTableRows($response): array
{
    return $response->viewData('page')['props']['rows']['data'];
}

test('a twitch event is found by the streamer name, in any case, without its payload', function () {
    $streamer = eventsTableUser(['name' => 'AlbertIngmar']);
    eventsTableTwitch($streamer, 'channel.follow');
    eventsTableTwitch(eventsTableUser(), 'channel.follow');

    $response = $this->actingAs(eventsTableUser(['role' => 'admin']))->get('/admin/events?search=albertingmar');
    $rows = eventsTableRows($response);

    expect($rows)->toHaveCount(1)
        ->and($rows[0]['user_name'])->toBe('AlbertIngmar')
        ->and($rows[0])->not->toHaveKey('event_data')
        ->and($response->viewData('page')['props']['source'])->toBe('twitch');
});

test('the type and status filters narrow twitch events', function () {
    $streamer = eventsTableUser(['name' => 'ev-'.fake()->unique()->lexify('????')]);
    eventsTableTwitch($streamer, 'channel.follow');
    eventsTableTwitch($streamer, 'channel.raid', ['processed' => true]);
    $admin = eventsTableUser(['role' => 'admin']);

    $raids = eventsTableRows($this->actingAs($admin)->get("/admin/events?search={$streamer->name}&event_type=channel.raid"));
    $pending = eventsTableRows($this->actingAs($admin)->get("/admin/events?search={$streamer->name}&processed=0"));

    expect(collect($raids)->pluck('event_type')->all())->toBe(['channel.raid'])
        ->and(collect($pending)->pluck('event_type')->all())->toBe(['channel.follow']);
});

test('the external source keeps its tab through filtering and finds a streamer', function () {
    $streamer = eventsTableUser(['name' => 'DonoStreamer']);
    ExternalEvent::create([
        'user_id' => $streamer->id,
        'service' => 'kofi',
        'event_type' => 'donation',
        'message_id' => 'msg-'.fake()->unique()->uuid(),
        'raw_payload' => ['from_name' => 'SecretDonor'],
    ]);

    $response = $this->actingAs(eventsTableUser(['role' => 'admin']))->get('/admin/events?source=external&search=donostreamer&service=kofi');
    $props = $response->viewData('page')['props'];

    expect($props['source'])->toBe('external')
        ->and((array) $props['table']['keep'])->toBe(['source' => 'external'])
        ->and($props['rows']['data'])->toHaveCount(1)
        ->and($props['rows']['data'][0])->not->toHaveKey('raw_payload')
        ->and($props['rows']['data'][0]['service'])->toBe('kofi');
});
