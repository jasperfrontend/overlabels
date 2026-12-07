<?php

use App\Models\OverlayAccessLog;
use App\Models\OverlayAccessToken;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;

uses(DatabaseTransactions::class);

// /admin/logs through the shared admin table (AT8).

function accessLogTableUser(array $attrs = []): User
{
    return User::factory()->create(array_merge([
        'twitch_id' => (string) fake()->unique()->randomNumber(9),
    ], $attrs));
}

function accessLogTableToken(User $owner, string $name): OverlayAccessToken
{
    // The factory's prefix is 10 characters and the column holds 8.
    return OverlayAccessToken::factory()->create([
        'user_id' => $owner->id,
        'name' => $name,
        'token_prefix' => substr(bin2hex(random_bytes(4)), 0, 8),
    ]);
}

function accessLogTableLog(?OverlayAccessToken $token, string $slug, string $accessedAt): OverlayAccessLog
{
    return OverlayAccessLog::create([
        'token_id' => $token?->id,
        'template_slug' => $slug,
        'ip_address' => '10.0.0.1',
        'user_agent' => 'OBS',
        'accessed_at' => $accessedAt,
    ]);
}

function accessLogTableIds($response): array
{
    return collect($response->viewData('page')['props']['rows']['data'])->pluck('id')->all();
}

test('the search finds a log by part of the slug, the token name or its owner, in any case', function () {
    $owner = accessLogTableUser(['name' => 'AlbertIngmar']);
    $bySlug = accessLogTableLog(accessLogTableToken(accessLogTableUser(), 'Plain link'), 'zq-Purple-Toolbar-x1', now()->toDateTimeString());
    $byToken = accessLogTableLog(accessLogTableToken(accessLogTableUser(), 'Studio Cam Link'), 'zq-other-a', now()->toDateTimeString());
    $byOwner = accessLogTableLog(accessLogTableToken($owner, 'Main'), 'zq-other-b', now()->toDateTimeString());
    $admin = accessLogTableUser(['role' => 'admin']);

    expect(accessLogTableIds($this->actingAs($admin)->get('/admin/logs?search=purple-toolbar')))->toBe([$bySlug->id])
        ->and(accessLogTableIds($this->actingAs($admin)->get('/admin/logs?search=studio cam')))->toBe([$byToken->id])
        ->and(accessLogTableIds($this->actingAs($admin)->get('/admin/logs?search=albertingmar')))->toBe([$byOwner->id]);
});

test('the date range covers whole days and rows carry no user agent', function () {
    $token = accessLogTableToken(accessLogTableUser(), 'Range link');
    $inside = accessLogTableLog($token, 'zr-range', '2026-03-10 23:30:00');
    accessLogTableLog($token, 'zr-range', '2026-03-11 00:30:00');
    accessLogTableLog($token, 'zr-range', '2026-03-08 12:00:00');

    $response = $this->actingAs(accessLogTableUser(['role' => 'admin']))
        ->get('/admin/logs?search=zr-range&accessed_at_from=2026-03-09&accessed_at_to=2026-03-10');

    expect(accessLogTableIds($response))->toBe([$inside->id])
        ->and($response->viewData('page')['props']['rows']['data'][0])->not->toHaveKey('user_agent')
        ->and($response->viewData('page')['props']['rows']['data'][0]['token_name'])->toBe('Range link');
});
