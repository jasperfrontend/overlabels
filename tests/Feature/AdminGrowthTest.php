<?php

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;

uses(DatabaseTransactions::class);

/*
 * The growth chart reads sign-ups per UTC hour and cuts them into days in
 * the browser. These pin what the server hands it.
 */

function growthUser(array $attributes = []): User
{
    return User::factory()->create([
        'twitch_id' => (string) fake()->unique()->randomNumber(9),
        ...$attributes,
    ]);
}

it('hides the growth page from anyone but an admin', function () {
    $this->actingAs(growthUser())->get('/admin/growth')->assertNotFound();
});

it('counts sign-ups per hour in the window and the accounts before it', function () {
    $this->travelTo(Carbon::parse('2026-12-01 15:20:00', 'UTC'));
    $admin = growthUser(['role' => 'admin', 'created_at' => now()->subYears(2)]);

    growthUser(['created_at' => Carbon::parse('2026-12-01 10:05:00', 'UTC')]);
    growthUser(['created_at' => Carbon::parse('2026-12-01 10:55:00', 'UTC')]);
    growthUser(['created_at' => Carbon::parse('2026-11-30 22:00:00', 'UTC')]);
    growthUser(['created_at' => Carbon::parse('2026-12-01 11:00:00', 'UTC'), 'is_system_user' => true]);
    growthUser(['created_at' => now()->subDays(40)]);

    $props = $this->actingAs($admin)->get('/admin/growth?days=30')->assertOk()->inertiaProps();
    $hours = collect($props['hours'])->mapWithKeys(fn (array $pair) => [$pair[0] => $pair[1]]);

    expect($props['days'])->toBe(30)
        ->and($props['since'])->toBe(now()->subDays(30)->timestamp)
        ->and($hours[Carbon::parse('2026-12-01 10:00:00', 'UTC')->timestamp])->toBe(2)
        ->and($hours[Carbon::parse('2026-11-30 22:00:00', 'UTC')->timestamp])->toBe(1)
        // The system user signs nobody up.
        ->and($hours->has(Carbon::parse('2026-12-01 11:00:00', 'UTC')->timestamp))->toBeFalse()
        // The test database may hold other accounts, so these are lower bounds.
        ->and($props['before'])->toBeGreaterThanOrEqual(2);
});

it('starts all time at the first account and falls back to the default window on a bad one', function () {
    $admin = growthUser(['role' => 'admin']);

    $all = $this->actingAs($admin)->get('/admin/growth?days=0')->assertOk()->inertiaProps();
    $first = User::where('is_system_user', false)->min('created_at');

    expect($all['since'])->toBe(Carbon::parse($first)->timestamp)
        ->and($all['before'])->toBe(0)
        ->and($this->actingAs($admin)->get('/admin/growth?days=12')->inertiaProps()['days'])->toBe(90);
});
