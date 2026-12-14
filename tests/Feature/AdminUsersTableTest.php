<?php

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Inertia\Testing\AssertableInertia as Assert;

uses(DatabaseTransactions::class);

// /admin/users through the shared admin table (docs/private/archive/admin-lists-milestones.md, AT0):
// search, choice filter, toggle and column sorting all run in the query, so they reach every
// row, not only the page on screen.

function usersTableUser(array $attrs = []): User
{
    return User::factory()->create(array_merge([
        'twitch_id' => (string) fake()->unique()->randomNumber(9),
    ], $attrs));
}

function usersTableAdmin(): User
{
    return usersTableUser(['role' => 'admin', 'name' => 'zz-admin-'.fake()->unique()->lexify('????')]);
}

/** The names on the page, in order. */
function usersTableNames($response): array
{
    return collect($response->viewData('page')['props']['rows']['data'])->pluck('name')->all();
}

test('search is case-insensitive', function () {
    $admin = usersTableAdmin();
    usersTableUser(['name' => 'AlbertIngmar']);

    $names = usersTableNames($this->actingAs($admin)->get('/admin/users?search=albert'));

    expect($names)->toBe(['AlbertIngmar']);
});

test('a percent sign in the search is matched literally, not as a wildcard', function () {
    $admin = usersTableAdmin();
    // "0%r" as a wildcard would also match "a0bcr": a 0, anything, an r.
    usersTableUser(['name' => 'a0bcr']);
    usersTableUser(['name' => '100%real']);

    $names = usersTableNames($this->actingAs($admin)->get('/admin/users?search='.urlencode('0%r')));

    expect($names)->toBe(['100%real']);
});

test('the role filter accepts a declared option and ignores anything else', function () {
    $admin = usersTableAdmin();
    usersTableUser(['name' => 'plain-user', 'role' => 'user']);

    $admins = usersTableNames($this->actingAs($admin)->get('/admin/users?role=admin'));
    expect($admins)->toContain($admin->name)->not->toContain('plain-user');

    $bogus = usersTableNames($this->actingAs($admin)->get('/admin/users?role=superuser'));
    expect($bogus)->toContain('plain-user');
});

test('deleted accounts show only with the toggle on', function () {
    $admin = usersTableAdmin();
    usersTableUser(['name' => 'gone-user'])->delete();

    expect(usersTableNames($this->actingAs($admin)->get('/admin/users')))->not->toContain('gone-user');
    expect(usersTableNames($this->actingAs($admin)->get('/admin/users?include_deleted=1')))->toContain('gone-user');
});

test('a sortable column sorts both ways, with empty values last both times', function () {
    $admin = usersTableAdmin();
    $prefix = 'fl-'.fake()->unique()->lexify('????').'-';
    usersTableUser(['name' => $prefix.'small', 'twitch_followers_total' => 10]);
    usersTableUser(['name' => $prefix.'big', 'twitch_followers_total' => 5000]);
    usersTableUser(['name' => $prefix.'unknown', 'twitch_followers_total' => null]);

    $desc = usersTableNames($this->actingAs($admin)->get("/admin/users?search={$prefix}&sort=twitch_followers_total&dir=desc"));
    $asc = usersTableNames($this->actingAs($admin)->get("/admin/users?search={$prefix}&sort=twitch_followers_total&dir=asc"));

    expect($desc)->toBe([$prefix.'big', $prefix.'small', $prefix.'unknown']);
    expect($asc)->toBe([$prefix.'small', $prefix.'big', $prefix.'unknown']);
});

test('a sort on an undeclared column falls back to newest first', function () {
    $admin = usersTableAdmin();
    $prefix = 'us-'.fake()->unique()->lexify('????').'-';
    usersTableUser(['name' => $prefix.'old', 'created_at' => now()->subDays(2)]);
    usersTableUser(['name' => $prefix.'new', 'created_at' => now()->subDay()]);

    $names = usersTableNames($this->actingAs($admin)->get("/admin/users?search={$prefix}&sort=access_token&dir=asc"));

    expect($names)->toBe([$prefix.'new', $prefix.'old']);
});

test('rows with the same sort value keep one order across pages', function () {
    $admin = usersTableAdmin();
    $prefix = 'tie-'.fake()->unique()->lexify('????').'-';
    $at = now()->subDays(3);
    foreach (range(1, 30) as $i) {
        usersTableUser(['name' => $prefix.$i, 'created_at' => $at]);
    }

    $page1 = usersTableNames($this->actingAs($admin)->get("/admin/users?search={$prefix}"));
    $page2 = usersTableNames($this->actingAs($admin)->get("/admin/users?search={$prefix}&page=2"));

    expect($page1)->toHaveCount(25);
    expect($page2)->toHaveCount(5);
    expect(array_intersect($page1, $page2))->toBe([]);
});

test('rows carry only the projected fields', function () {
    $admin = usersTableAdmin();

    $this->actingAs($admin)->get('/admin/users?search='.$admin->name)
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/users/index')
            ->where('rows.data.0', fn ($row) => collect($row)->keys()->sort()->values()->all() === [
                'bot_enabled', 'created_at', 'deleted_at', 'id', 'is_system_user', 'name',
                'overlay_access_tokens_count', 'overlay_templates_count', 'role', 'seen',
                'twitch_followers_total', 'twitch_id', 'warned_before',
            ])
            ->has('table.columns')
        );
});

test('an admin can mark an account seen and unseen, stored in preferences', function () {
    $admin = usersTableAdmin();
    $user = usersTableUser(['name' => 'seen-'.fake()->unique()->lexify('????'), 'preferences' => ['locale' => 'nl-NL']]);

    expect(usersTableSeen($this->actingAs($admin), $user))->toBeFalse();

    $this->actingAs($admin)->patch("/admin/users/{$user->id}/seen", ['seen' => true])->assertRedirect();
    expect($user->fresh()->preferences)->toBe(['locale' => 'nl-NL', 'admin_seen' => true]);
    expect(usersTableSeen($this->actingAs($admin), $user))->toBeTrue();

    $this->actingAs($admin)->patch("/admin/users/{$user->id}/seen", ['seen' => false])->assertRedirect();
    expect($user->fresh()->preference('admin_seen'))->toBeFalse();
});

test('seen sorts unseen accounts first ascending', function () {
    $admin = usersTableAdmin();
    $prefix = 'sn-'.fake()->unique()->lexify('????').'-';
    usersTableUser(['name' => $prefix.'seen', 'preferences' => ['admin_seen' => true]]);
    usersTableUser(['name' => $prefix.'unseen']);

    $names = usersTableNames($this->actingAs($admin)->get("/admin/users?search={$prefix}&sort=seen&dir=asc"));

    expect($names)->toBe([$prefix.'unseen', $prefix.'seen']);
});

test('non-admins cannot mark an account seen', function () {
    $user = usersTableUser();

    $this->actingAs(usersTableUser())->patch("/admin/users/{$user->id}/seen", ['seen' => true])->assertNotFound();
    expect($user->fresh()->preference('admin_seen'))->toBeNull();
});

function usersTableSeen($test, User $user): bool
{
    $rows = $test->get('/admin/users?search='.$user->name)->viewData('page')['props']['rows']['data'];

    return collect($rows)->firstWhere('id', $user->id)['seen'];
}

test('non-admins get a 404', function () {
    $this->actingAs(usersTableUser())->get('/admin/users')->assertNotFound();
});
