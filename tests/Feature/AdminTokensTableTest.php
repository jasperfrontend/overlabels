<?php

use App\Models\OverlayAccessToken;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;

uses(DatabaseTransactions::class);

// /admin/tokens through the shared admin table (AT4).

function tokensTableUser(array $attrs = []): User
{
    return User::factory()->create(array_merge([
        'twitch_id' => (string) fake()->unique()->randomNumber(9),
    ], $attrs));
}

function tokensTableRows($response): array
{
    return $response->viewData('page')['props']['rows']['data'];
}

// The factory's prefix is 10 characters and the column holds 8, so every token here names its own.
function tokensTableToken(array $attrs): OverlayAccessToken
{
    return OverlayAccessToken::factory()->create(array_merge([
        'token_prefix' => substr(bin2hex(random_bytes(4)), 0, 8),
    ], $attrs));
}

test('the search finds a token by name, prefix or owner, in any case', function () {
    $owner = tokensTableUser(['name' => 'AlbertIngmar']);
    $byOwner = tokensTableToken(['user_id' => $owner->id, 'name' => 'Main scene']);
    $byPrefix = tokensTableToken(['user_id' => tokensTableUser()->id, 'token_prefix' => 'zq9xk2ab']);
    $byName = tokensTableToken(['user_id' => tokensTableUser()->id, 'name' => 'Studio Cam Link']);
    $admin = tokensTableUser(['role' => 'admin']);

    expect(collect(tokensTableRows($this->actingAs($admin)->get('/admin/tokens?search=albertingmar')))->pluck('id')->all())->toBe([$byOwner->id])
        ->and(collect(tokensTableRows($this->actingAs($admin)->get('/admin/tokens?search=ZQ9XK')))->pluck('id')->all())->toBe([$byPrefix->id])
        ->and(collect(tokensTableRows($this->actingAs($admin)->get('/admin/tokens?search=studio cam')))->pluck('id')->all())->toBe([$byName->id]);
});

test('the status filter tells active, switched off and expired links apart', function () {
    $owner = tokensTableUser();
    $active = tokensTableToken(['user_id' => $owner->id, 'is_active' => true, 'expires_at' => now()->addDay()]);
    $forever = tokensTableToken(['user_id' => $owner->id, 'is_active' => true, 'expires_at' => null]);
    $off = tokensTableToken(['user_id' => $owner->id, 'is_active' => false]);
    $expired = tokensTableToken(['user_id' => $owner->id, 'is_active' => true, 'expires_at' => now()->subDay()]);
    $admin = tokensTableUser(['role' => 'admin']);

    $ids = fn (string $status) => collect(tokensTableRows($this->actingAs($admin)->get("/admin/tokens?status={$status}&search={$owner->twitch_id}")))
        ->pluck('id')->sort()->values()->all();

    expect($ids('active'))->toBe(collect([$active->id, $forever->id])->sort()->values()->all())
        ->and($ids('inactive'))->toBe([$off->id])
        ->and($ids('expired'))->toBe([$expired->id]);
});

test('tokens sort by uses and the page never carries the hash', function () {
    $owner = tokensTableUser();
    $few = tokensTableToken(['user_id' => $owner->id, 'access_count' => 2, 'is_active' => true, 'expires_at' => null]);
    $many = tokensTableToken(['user_id' => $owner->id, 'access_count' => 900, 'is_active' => true, 'expires_at' => null]);

    $rows = tokensTableRows($this->actingAs(tokensTableUser(['role' => 'admin']))
        ->get("/admin/tokens?search={$owner->twitch_id}&sort=access_count&dir=desc"));

    expect(collect($rows)->pluck('id')->all())->toBe([$many->id, $few->id])
        ->and($rows[0])->not->toHaveKey('token_hash')
        ->and($rows[0]['owner_name'])->toBe($owner->name)
        ->and($rows[0]['status'])->toBe('active');
});
