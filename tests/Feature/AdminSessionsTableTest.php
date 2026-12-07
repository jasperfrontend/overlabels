<?php

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;

uses(DatabaseTransactions::class);

// /admin/sessions through the shared admin table (AT5).

function sessionsTableUser(array $attrs = []): User
{
    return User::factory()->create(array_merge([
        'twitch_id' => (string) fake()->unique()->randomNumber(9),
    ], $attrs));
}

function sessionsTableSession(string $id, ?int $userId, ?string $ip, int $lastActivity): void
{
    DB::table('sessions')->insert([
        'id' => $id,
        'user_id' => $userId,
        'ip_address' => $ip,
        'user_agent' => 'Firefox',
        'payload' => 'secret-session-payload',
        'last_activity' => $lastActivity,
    ]);
}

function sessionsTableRows($response): array
{
    return $response->viewData('page')['props']['rows']['data'];
}

test('the search finds a session by its account, in any case, or by IP', function () {
    $owner = sessionsTableUser(['name' => 'AlbertIngmar']);
    sessionsTableSession('sess-albert', $owner->id, '10.1.2.3', time());
    sessionsTableSession('sess-guest', null, '172.16.99.7', time());
    $admin = sessionsTableUser(['role' => 'admin']);

    expect(collect(sessionsTableRows($this->actingAs($admin)->get('/admin/sessions?search=albertingmar')))->pluck('id')->all())->toBe(['sess-albert'])
        ->and(collect(sessionsTableRows($this->actingAs($admin)->get('/admin/sessions?search=172.16.99')))->pluck('id')->all())->toBe(['sess-guest']);
});

test('sessions page past the newest fifty, newest first, and never send the payload', function () {
    $base = time() - 10_000;
    foreach (range(1, 55) as $i) {
        sessionsTableSession("sess-page-{$i}", null, '10.9.9.9', $base + $i);
    }
    $admin = sessionsTableUser(['role' => 'admin']);

    $first = sessionsTableRows($this->actingAs($admin)->get('/admin/sessions?search=10.9.9.9'));
    $second = $this->actingAs($admin)->get('/admin/sessions?search=10.9.9.9&page=2')->viewData('page')['props']['rows'];

    expect($first[0]['id'])->toBe('sess-page-55')
        ->and($first[0])->not->toHaveKey('payload')
        ->and($second['total'])->toBe(55)
        ->and(collect($second['data'])->pluck('id')->all())->toContain('sess-page-1');
});

test('sessions sort by IP', function () {
    sessionsTableSession('sess-ip-b', null, '10.7.0.2', time());
    sessionsTableSession('sess-ip-a', null, '10.7.0.1', time() - 60);

    $rows = sessionsTableRows($this->actingAs(sessionsTableUser(['role' => 'admin']))->get('/admin/sessions?search=10.7.0&sort=ip_address&dir=asc'));

    expect(collect($rows)->pluck('id')->all())->toBe(['sess-ip-a', 'sess-ip-b']);
});
