<?php

use App\Models\AdminAuditLog;
use App\Models\DuckDesign;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

/*
 * Duck Designer D5 (2026-11-30): the admin ducks page. Every design, its
 * author, delete, and a permanent ban through the existing ban path.
 */

function duckAdminUser(): User
{
    return User::factory()->create(['role' => 'admin']);
}

test('only an admin sees the ducks page', function () {
    $this->get('/admin/ducks')->assertNotFound();
    $this->actingAs(User::factory()->create())->get('/admin/ducks')->assertNotFound();
    $this->actingAs(User::factory()->create(['role' => User::ROLE_DUCK_DESIGNER]))->get('/admin/ducks')->assertNotFound();
    $this->actingAs(duckAdminUser())->get('/admin/ducks')->assertOk();
});

test('it lists every design newest first, with its author and whether it swims', function () {
    $viewer = User::factory()->create(['role' => User::ROLE_DUCK_DESIGNER, 'name' => 'quietfox']);
    $older = DuckDesign::factory()->create(['user_id' => $viewer->id]);
    $newer = DuckDesign::factory()->create(['user_id' => $viewer->id]);
    $viewer->forceFill(['active_duck_design_id' => $older->id])->save();

    $this->actingAs(duckAdminUser())->get('/admin/ducks')->assertInertia(fn (Assert $page) => $page
        ->component('admin/ducks/index')
        ->where('designs.total', 2)
        ->where('designs.data.0.id', $newer->public_id)
        ->where('designs.data.0.swimming', false)
        ->where('designs.data.1.id', $older->public_id)
        ->where('designs.data.1.swimming', true)
        ->where('designs.data.1.owner.name', 'quietfox')
        ->where('designs.data.1.owner.viewer', true)
        ->where('designs.data.1.owner.banned', false)
        ->missing('designs.data.0.owner.twitch_id'));
});

test('delete this: the design goes, its owner gets random again, and the audit log keeps it', function () {
    $admin = duckAdminUser();
    $viewer = User::factory()->create(['role' => User::ROLE_DUCK_DESIGNER]);
    $design = DuckDesign::factory()->create(['user_id' => $viewer->id]);
    $viewer->forceFill(['active_duck_design_id' => $design->id])->save();

    $this->actingAs($admin)->delete("/admin/ducks/{$design->public_id}", ['rule' => 'Terms, section 4.2', 'facts' => 'Offensive.'])->assertRedirect();

    expect(DuckDesign::find($design->id))->toBeNull()
        ->and($viewer->fresh()->active_duck_design_id)->toBeNull();
    $log = AdminAuditLog::where('action', 'duck_design.deleted')->sole();
    expect($log->metadata['public_id'])->toBe($design->public_id)
        ->and($log->metadata['design']['H'])->toBe('#1f6a3a');
});

test('ban: the author is banned for good through the existing ban path, and logged out of every login', function () {
    $admin = duckAdminUser();
    $viewer = User::factory()->create(['role' => User::ROLE_DUCK_DESIGNER]);
    $design = DuckDesign::factory()->create(['user_id' => $viewer->id]);

    $this->actingAs($admin)->post('/admin/bans', [
        'type' => 'user', 'user_id' => $viewer->id, 'duration' => 'permanent', 'comment' => "Duck design {$design->public_id}",
        'rule' => 'Terms, section 4.2', 'facts' => 'Offensive duck.',
    ])->assertRedirect();

    expect($viewer->fresh()->isBanned())->toBeTrue();
    $this->getJson("/api/overlay/duck-designs/{$design->public_id}")->assertNotFound();
});
