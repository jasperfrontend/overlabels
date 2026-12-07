<?php

use App\Models\AdminAuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;

uses(DatabaseTransactions::class);

// /admin/audit through the shared admin table (AT1): an entry can be found by the
// account it was about, by the admin who took it, by its details, and by date.

function auditTableUser(array $attrs = []): User
{
    return User::factory()->create(array_merge([
        'twitch_id' => (string) fake()->unique()->randomNumber(9),
    ], $attrs));
}

function auditEntry(User $admin, string $action, ?User $target = null, array $attrs = []): AdminAuditLog
{
    $log = AdminAuditLog::create(array_merge([
        'admin_id' => $admin->id,
        'action' => $action,
        'target_type' => $target ? 'User' : null,
        'target_id' => $target?->id,
        'metadata' => [],
        'ip_address' => '127.0.0.1',
    ], $attrs));

    if (isset($attrs['created_at'])) {
        $log->forceFill(['created_at' => $attrs['created_at']])->save();
    }

    return $log;
}

function auditRows($response): array
{
    return $response->viewData('page')['props']['rows']['data'];
}

test('an entry is found by the name of the account it was about, in any case', function () {
    $admin = auditTableUser(['role' => 'admin', 'name' => 'TheAdmin']);
    $target = auditTableUser(['name' => 'AlbertIngmar']);
    auditEntry($admin, 'user.banned', $target);
    auditEntry($admin, 'template.deleted');

    $rows = auditRows($this->actingAs($admin)->get('/admin/audit?search=albertingmar'));

    expect($rows)->toHaveCount(1)
        ->and($rows[0]['action'])->toBe('user.banned')
        ->and($rows[0]['target_name'])->toBe('AlbertIngmar')
        ->and($rows[0]['admin_name'])->toBe('TheAdmin');
});

test('a non-user target never joins a user with the same id', function () {
    $admin = auditTableUser(['role' => 'admin']);
    $bystander = auditTableUser(['name' => 'Bystander']);
    auditEntry($admin, 'template.deleted', null, ['target_type' => 'OverlayTemplate', 'target_id' => $bystander->id]);

    expect(auditRows($this->actingAs($admin)->get('/admin/audit?search=bystander')))->toBe([]);
});

test('the search also reaches the details', function () {
    $admin = auditTableUser(['role' => 'admin']);
    auditEntry($admin, 'template.deleted', null, ['metadata' => ['slug' => 'Midnight-Purple']]);

    $rows = auditRows($this->actingAs($admin)->get('/admin/audit?search=midnight-purple'));

    expect($rows)->toHaveCount(1)->and($rows[0]['action'])->toBe('template.deleted');
});

test('the action filter is a choice of the actions on record', function () {
    $admin = auditTableUser(['role' => 'admin']);
    auditEntry($admin, 'ban.created');
    auditEntry($admin, 'report.deleted');

    $response = $this->actingAs($admin)->get('/admin/audit?action=ban.created');
    $options = collect($response->viewData('page')['props']['table']['filters'][0]['options'])->pluck('value');

    expect(collect(auditRows($response))->pluck('action')->unique()->all())->toBe(['ban.created'])
        ->and($options)->toContain('ban.created', 'report.deleted');
});

test('the date range keeps whole days at both ends', function () {
    $admin = auditTableUser(['role' => 'admin']);
    auditEntry($admin, 'early', null, ['created_at' => '2026-03-01 23:59:00']);
    auditEntry($admin, 'inside', null, ['created_at' => '2026-03-02 00:01:00']);
    auditEntry($admin, 'late', null, ['created_at' => '2026-03-03 23:59:00']);
    auditEntry($admin, 'after', null, ['created_at' => '2026-03-04 00:01:00']);

    $rows = auditRows($this->actingAs($admin)->get('/admin/audit?created_at_from=2026-03-02&created_at_to=2026-03-03'));

    expect(collect($rows)->pluck('action')->all())->toBe(['late', 'inside']);
});

test('a malformed date is ignored, not an error', function () {
    $admin = auditTableUser(['role' => 'admin']);

    $this->actingAs($admin)->get('/admin/audit?created_at_from=yesterday&created_at_to=2026-02-31')->assertOk();
});

test('sorting by admin sorts by name', function () {
    $zed = auditTableUser(['role' => 'admin', 'name' => 'zed-admin']);
    $amy = auditTableUser(['role' => 'admin', 'name' => 'Amy-admin']);
    auditEntry($zed, 'sort.check');
    auditEntry($amy, 'sort.check');

    $rows = auditRows($this->actingAs($zed)->get('/admin/audit?action=sort.check&sort=admin&dir=asc'));

    expect(collect($rows)->pluck('admin_name')->all())->toBe(['Amy-admin', 'zed-admin']);
});
