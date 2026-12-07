<?php

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Mchev\Banhammer\Models\Ban;

uses(DatabaseTransactions::class);

// /admin/bans through the shared admin table (AT6).

function bansTableUser(array $attrs = []): User
{
    return User::factory()->create(array_merge([
        'twitch_id' => (string) fake()->unique()->randomNumber(9),
    ], $attrs));
}

function bansTableIds($response): array
{
    return collect($response->viewData('page')['props']['rows']['data'])->pluck('id')->sort()->values()->all();
}

function bansTableIpBan(string $ip, ?string $expiredAt = null, ?string $comment = null): Ban
{
    return Ban::create(['ip' => $ip, 'expired_at' => $expiredAt, 'comment' => $comment]);
}

test('bans open on the active ones, and All and Expired reach the rest', function () {
    $permanent = bansTableIpBan('10.66.0.1');
    $running = bansTableIpBan('10.66.0.2', now()->addDay()->toDateTimeString());
    $over = bansTableIpBan('10.66.0.3', now()->subDay()->toDateTimeString());
    $admin = bansTableUser(['role' => 'admin']);

    $default = $this->actingAs($admin)->get('/admin/bans?search=10.66.0');

    expect(bansTableIds($default))->toBe(collect([$permanent->id, $running->id])->sort()->values()->all())
        ->and($default->viewData('page')['props']['table']['state']['filters']->status)->toBe('active')
        ->and(bansTableIds($this->actingAs($admin)->get('/admin/bans?search=10.66.0&status=expired')))->toBe([$over->id])
        ->and(bansTableIds($this->actingAs($admin)->get('/admin/bans?search=10.66.0&status=all')))->toHaveCount(3);
});

test('the search finds a ban by the banned account, in any case, and by comment', function () {
    $target = bansTableUser(['name' => 'AlbertIngmar']);
    $target->ban(['comment' => 'spam links']);
    $userBan = Ban::where('bannable_id', $target->id)->firstOrFail();
    $commented = bansTableIpBan('10.67.0.1', null, 'Scanner from Elsewhere');
    $admin = bansTableUser(['role' => 'admin']);

    $rows = $this->actingAs($admin)->get('/admin/bans?search=albertingmar')->viewData('page')['props']['rows']['data'];

    expect(collect($rows)->pluck('id')->all())->toBe([$userBan->id])
        ->and($rows[0]['target_name'])->toBe('AlbertIngmar')
        ->and($rows[0]['type'])->toBe('user')
        ->and(bansTableIds($this->actingAs($admin)->get('/admin/bans?search=scanner from')))->toBe([$commented->id]);
});

test('the type filter separates account bans from IP bans', function () {
    $target = bansTableUser();
    $target->ban(['comment' => 'zz-type-test']);
    $ipBan = bansTableIpBan('10.68.0.1', null, 'zz-type-test');
    $admin = bansTableUser(['role' => 'admin']);

    expect(bansTableIds($this->actingAs($admin)->get('/admin/bans?search=zz-type-test&type=ip')))->toBe([$ipBan->id])
        ->and(bansTableIds($this->actingAs($admin)->get('/admin/bans?search=zz-type-test&type=user')))->not->toContain($ipBan->id)
        ->and(bansTableIds($this->actingAs($admin)->get('/admin/bans?search=zz-type-test&type=user')))->toHaveCount(1);
});
