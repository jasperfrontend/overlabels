<?php

use App\Models\DuckDesign;
use App\Models\OverlayAccessToken;
use App\Models\OverlayTemplate;
use App\Models\User;
use App\Notifications\NotificationKinds;
use App\Notifications\RemovalNotices;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;

uses(DatabaseTransactions::class);

/**
 * Removal notices (Part N, N3): every admin removal asks for the rule and the
 * facts and writes the notice in the removal's own transaction; the notice
 * blocks the owner's app until acknowledged, on their pages only; nobody else
 * can see it; an impersonating admin is let through and cannot acknowledge it.
 */
function removalAdmin(): User
{
    return User::factory()->create(['role' => 'admin']);
}

function removalReason(): array
{
    return ['rule' => 'Terms, section 4.2 - no copyrighted material', 'facts' => 'The overlay showed a logo the owner has no rights to.'];
}

function removalNoticesOf(User $user)
{
    return $user->notifications()->where('kind', NotificationKinds::REMOVAL_NOTICE);
}

function pendingRemoval(User $user): string
{
    RemovalNotices::send($user, 'removed', 'your overlay "Neon"', 'Terms, section 4.2', 'Facts.');

    return (string) removalNoticesOf($user)->value('id');
}

it('deletes a template with a notice to its owner, and refuses to without a reason', function () {
    $owner = User::factory()->create();
    $template = OverlayTemplate::factory()->create(['owner_id' => $owner->id, 'name' => 'Neon Alerts', 'type' => 'static']);
    $admin = removalAdmin();

    $this->actingAs($admin)->delete(route('admin.templates.destroy', $template))->assertSessionHasErrors(['rule', 'facts']);
    expect(OverlayTemplate::find($template->id))->not->toBeNull();

    $this->actingAs($admin)->delete(route('admin.templates.destroy', $template), removalReason())->assertRedirect(route('admin.templates.index'));

    $notice = removalNoticesOf($owner)->sole();
    expect(OverlayTemplate::find($template->id))->toBeNull()
        ->and($notice->data['title'])->toBe('Your overlay "Neon Alerts" has been removed')
        ->and($notice->data['details'])->toBe(['action' => 'removed', 'subject' => 'your overlay "Neon Alerts"'] + removalReason());
});

it('hides a public template with a notice, and makes one public without asking anything', function () {
    $owner = User::factory()->create();
    $template = OverlayTemplate::factory()->create(['owner_id' => $owner->id, 'is_public' => true, 'type' => 'alert', 'name' => 'Pop']);
    $admin = removalAdmin();

    $this->actingAs($admin)->patch(route('admin.templates.update', $template), ['is_public' => false])->assertSessionHasErrors(['rule', 'facts']);
    expect($template->fresh()->is_public)->toBeTrue();

    $this->actingAs($admin)->patch(route('admin.templates.update', $template), ['is_public' => false] + removalReason())->assertRedirect();
    expect($template->fresh()->is_public)->toBeFalse()
        ->and(removalNoticesOf($owner)->sole()->data['details']['action'])->toBe('hidden')
        ->and(removalNoticesOf($owner)->sole()->data['details']['subject'])->toBe('your alert "Pop"');

    $this->actingAs($admin)->patch(route('admin.templates.update', $template), ['is_public' => true])->assertRedirect();
    expect($template->fresh()->is_public)->toBeTrue()
        ->and(removalNoticesOf($owner)->count())->toBe(1);
});

it('deletes a duck design and an overlay link, each with a notice', function () {
    $owner = User::factory()->create();
    $design = DuckDesign::factory()->create(['user_id' => $owner->id]);
    $token = OverlayAccessToken::factory()->create(['user_id' => $owner->id, 'name' => 'Main scene', 'token_prefix' => 'abcd1234']);
    $admin = removalAdmin();

    $this->actingAs($admin)->delete("/admin/ducks/{$design->public_id}")->assertSessionHasErrors(['rule', 'facts']);
    $this->actingAs($admin)->delete(route('admin.tokens.destroy', $token))->assertSessionHasErrors(['rule', 'facts']);
    expect(DuckDesign::find($design->id))->not->toBeNull()
        ->and(OverlayAccessToken::find($token->id))->not->toBeNull();

    $this->actingAs($admin)->delete("/admin/ducks/{$design->public_id}", removalReason())->assertRedirect();
    $this->actingAs($admin)->delete(route('admin.tokens.destroy', $token), removalReason())->assertRedirect();

    expect(DuckDesign::find($design->id))->toBeNull()
        ->and(OverlayAccessToken::find($token->id))->toBeNull()
        ->and(removalNoticesOf($owner)->get()->map(fn ($n) => $n->data['details']['subject'])->sort()->values()->all())
        ->toBe(['your overlay link "Main scene"', 'your saved duck design']);
});

it('writes neither the removal nor the notice when the removal fails', function () {
    $owner = User::factory()->create();
    $template = OverlayTemplate::factory()->create(['owner_id' => $owner->id]);
    OverlayTemplate::deleting(fn () => throw new RuntimeException('the delete failed'));

    $this->actingAs(removalAdmin())->delete(route('admin.templates.destroy', $template), removalReason())
        ->assertSessionHasErrors('template');

    expect(OverlayTemplate::find($template->id))->not->toBeNull()
        ->and(removalNoticesOf($owner)->count())->toBe(0);
});

it('writes the notice inside the transaction of its removal', function () {
    $owner = User::factory()->create();

    try {
        DB::transaction(function () use ($owner) {
            RemovalNotices::send($owner, 'removed', 'your overlay "Neon"', 'r', 'f');
            throw new RuntimeException('rolled back');
        });
    } catch (RuntimeException) {
    }

    expect(removalNoticesOf($owner)->count())->toBe(0);
});

it('blocks every app page until the notice is acknowledged, and leaves the open routes open', function () {
    $owner = User::factory()->create();
    $id = pendingRemoval($owner);

    $this->actingAs($owner)->get(route('dashboard.index'))->assertRedirect(route('notices.show', ['id' => $id]));
    $this->actingAs($owner)->get('/help')->assertRedirect(route('notices.show', ['id' => $id]));

    $this->actingAs($owner)->get(route('notices.show', ['id' => $id]))->assertOk()
        ->assertInertia(fn ($page) => $page->component('notices/show')->where('notice.details.rule', 'Terms, section 4.2'));
    $this->actingAs($owner)->get(route('notifications.index'))->assertOk();
    $this->actingAs($owner)->getJson(route('notifications.latest'))->assertOk();
    $this->actingAs($owner)->get(route('settings.account'))->assertOk();
});

it('never blocks an overlay, the API or a non-page request', function () {
    $owner = User::factory()->create();
    $template = OverlayTemplate::factory()->create(['owner_id' => $owner->id, 'type' => 'static']);
    pendingRemoval($owner);

    // The overlay page itself is served (whatever it then does with its token).
    $this->actingAs($owner)->get(route('overlay.authenticated', ['slug' => $template->slug]))->assertOk();
    $this->actingAs($owner)->postJson(route('notifications.read-all'))->assertOk();
});

it('lifts the block once the owner ticks the box, and keeps the time as proof', function () {
    $owner = User::factory()->create();
    $id = pendingRemoval($owner);

    $this->actingAs($owner)->post(route('notices.acknowledge', ['id' => $id]))->assertSessionHasErrors('understood');
    $this->actingAs($owner)->post(route('notices.acknowledge', ['id' => $id]), ['understood' => true])
        ->assertRedirect(route('dashboard.index'));

    $row = removalNoticesOf($owner)->sole();
    expect($row->acknowledged_at)->not->toBeNull()
        ->and($row->read_at)->not->toBeNull();
    $this->actingAs($owner)->get(route('dashboard.index'))->assertOk();

    // The notice stays readable afterwards, showing when it was acknowledged.
    $this->actingAs($owner)->get(route('notices.show', ['id' => $id]))->assertOk()
        ->assertInertia(fn ($page) => $page->where('notice.acknowledged_at', fn ($at) => is_string($at) && str_contains($at, 'T')));
});

it('sends the owner through every pending notice in turn', function () {
    $owner = User::factory()->create();
    $first = pendingRemoval($owner);
    DB::table('notifications')->where('id', $first)->update(['created_at' => now()->subMinute()]);
    RemovalNotices::send($owner, 'hidden', 'your alert "Pop"', 'r', 'f');
    $second = (string) removalNoticesOf($owner)->where('id', '!=', $first)->value('id');

    $this->actingAs($owner)->get(route('dashboard.index'))->assertRedirect(route('notices.show', ['id' => $first]));
    $this->actingAs($owner)->post(route('notices.acknowledge', ['id' => $first]), ['understood' => true])
        ->assertRedirect(route('notices.show', ['id' => $second]));
});

it('gives anyone else a bare 404 for a notice', function () {
    $owner = User::factory()->create();
    $stranger = User::factory()->create();
    $id = pendingRemoval($owner);

    $this->actingAs($stranger)->get(route('notices.show', ['id' => $id]))->assertNotFound();
    $this->actingAs($stranger)->post(route('notices.acknowledge', ['id' => $id]), ['understood' => true])->assertNotFound();
    $this->get(route('notices.show', ['id' => $id]))->assertNotFound();

    expect(removalNoticesOf($owner)->sole()->acknowledged_at)->toBeNull();
});

it('lets an impersonating admin through, shows them the notice, and never lets them acknowledge it', function () {
    $admin = removalAdmin();
    $owner = User::factory()->create();
    $id = pendingRemoval($owner);
    $session = ['impersonating_user_id' => $owner->id, 'real_admin_id' => $admin->id];

    $this->actingAs($admin)->withSession($session)->get(route('dashboard.index'))->assertOk()
        ->assertInertia(fn ($page) => $page->where('impersonating.pending_notice', $id));
    $this->actingAs($admin)->withSession($session)->get(route('notices.show', ['id' => $id]))->assertOk();
    $this->actingAs($admin)->withSession($session)->post(route('notices.acknowledge', ['id' => $id]), ['understood' => true])->assertForbidden();

    expect(removalNoticesOf($owner)->sole()->acknowledged_at)->toBeNull();
});

it('lets a viewer read the notice about their duck and sends them back to the designer', function () {
    $viewer = User::factory()->create(['role' => User::ROLE_DUCK_DESIGNER]);
    $id = pendingRemoval($viewer);

    $this->actingAs($viewer)->get(route('ducks.designer'))->assertRedirect(route('notices.show', ['id' => $id]));
    $this->actingAs($viewer)->get(route('notices.show', ['id' => $id]))->assertOk();
    $this->actingAs($viewer)->post(route('notices.acknowledge', ['id' => $id]), ['understood' => true])
        ->assertRedirect(route('ducks.designer'));
});

it('opens a removal notice from the bell on its own page', function () {
    $owner = User::factory()->create();
    $id = pendingRemoval($owner);

    $this->actingAs($owner)->get(route('notifications.open', ['id' => $id]))
        ->assertRedirect('/notices/'.$id);
});
