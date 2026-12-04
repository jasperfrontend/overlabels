<?php

use App\Events\NotificationPushed;
use App\Models\User;
use App\Notifications\NotificationKinds;
use App\Notifications\NotificationPayload;
use App\Notifications\OverlabelsNotification;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

uses(DatabaseTransactions::class);

/**
 * The bell (Part N, N2): the panel's endpoint, the full list, read and
 * delete, and the live push. The push goes on Laravel's session-only
 * App.Models.User.{id} channel and nowhere else: overlay tokens can join
 * alerts.*, so a notification there would reach every OBS browser source.
 */
function bellSend(User $user, string $kind = 'product_update', array $overrides = []): string
{
    $payload = match ($kind) {
        'removal_notice' => NotificationPayload::make(...array_merge([
            'kind' => 'removal_notice',
            'title' => 'Your overlay has been removed',
            'details' => ['action' => 'removed', 'subject' => 's', 'rule' => 'r', 'facts' => 'f'],
        ], $overrides)),
        default => NotificationPayload::make(...array_merge([
            'kind' => 'product_update',
            'title' => 'Snow got updated',
            'link' => '/products/snow-overlay',
            'details' => ['product' => 'snow-overlay', 'version' => 2],
        ], $overrides)),
    };

    // The sender clones the notification per channel, so the id is read back;
    // two rows made in one second tie on created_at, hence the diff.
    $before = $user->notifications()->pluck('id')->all();
    $user->notify(new OverlabelsNotification($payload));

    return (string) $user->notifications()->whereNotIn('id', $before)->value('id');
}

it('lists the latest of your own notifications with the unread count', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    bellSend($user);
    bellSend($user, 'removal_notice');
    bellSend($other);

    $response = $this->actingAs($user)->getJson(route('notifications.latest'))->assertOk();

    expect($response->json('unread'))->toBe(2)
        ->and($response->json('items'))->toHaveCount(2)
        ->and($response->json('items.0'))->toHaveKeys(['id', 'kind', 'title', 'body', 'link', 'tone', 'read', 'kept', 'created_at']);
});

it('marks a notification read when opened and lands on its link', function () {
    $user = User::factory()->create();
    $id = bellSend($user);

    $this->actingAs($user)->get(route('notifications.open', ['id' => $id]))
        ->assertRedirect('/products/snow-overlay');

    expect($user->unreadNotifications()->count())->toBe(0);
});

it('lands on the full list when a notification leads nowhere', function () {
    $user = User::factory()->create();
    $id = bellSend($user, overrides: ['link' => null]);

    $this->actingAs($user)->get(route('notifications.open', ['id' => $id]))
        ->assertRedirect(route('notifications.index'));
});

it('never marks a removal notice read on open or through Mark all as read', function () {
    $user = User::factory()->create();
    $removal = bellSend($user, 'removal_notice');
    bellSend($user);

    $this->actingAs($user)->get(route('notifications.open', ['id' => $removal]));
    $this->actingAs($user)->postJson(route('notifications.read-all'))->assertOk()->assertJson(['unread' => 1]);

    expect($user->unreadNotifications()->pluck('kind')->all())->toBe(['removal_notice']);
});

it('deletes an ordinary notification and refuses a removal notice', function () {
    $user = User::factory()->create();
    $ordinary = bellSend($user);
    $removal = bellSend($user, 'removal_notice');

    $this->actingAs($user)->delete(route('notifications.destroy', ['id' => $ordinary]))->assertRedirect();
    $this->actingAs($user)->delete(route('notifications.destroy', ['id' => $removal]))->assertForbidden();

    expect($user->notifications()->pluck('kind')->all())->toBe(['removal_notice']);
});

it('gives anyone else a 404 for your notification', function () {
    $owner = User::factory()->create();
    $stranger = User::factory()->create();
    $id = bellSend($owner);

    $this->actingAs($stranger)->get(route('notifications.open', ['id' => $id]))->assertNotFound();
    $this->actingAs($stranger)->delete(route('notifications.destroy', ['id' => $id]))->assertNotFound();

    expect($owner->notifications()->count())->toBe(1)
        ->and($owner->unreadNotifications()->count())->toBe(1);
});

it('renders the full list and shares the unread count with every page', function () {
    $user = User::factory()->create();
    bellSend($user);

    $this->actingAs($user)->get(route('notifications.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('notifications/index')
            ->has('notifications.data', 1)
            ->where('notificationsUnread', 1));
});

it('pushes id, title and tone on App.Models.User.{id} and nothing else', function () {
    Event::fake([NotificationPushed::class]);
    $user = User::factory()->create();
    $id = bellSend($user);

    Event::assertDispatched(NotificationPushed::class, function (NotificationPushed $event) use ($user, $id) {
        return collect($event->broadcastOn())->map->name->all() === ['private-App.Models.User.'.$user->id]
            && $event->broadcastWith() === ['id' => $id, 'title' => 'Snow got updated', 'tone' => 'updated'];
    });
});

it('never broadcasts a notification of any kind on alerts.*, and stays far under 10 KB', function () {
    Event::fake();
    $user = User::factory()->create();

    foreach (array_keys(NotificationKinds::KINDS) as $kind) {
        $details = collect(NotificationKinds::KINDS[$kind]['details'])
            ->map(fn (string $rule, string $key) => match (true) {
                str_contains($rule, 'integer') => 3,
                str_contains($rule, 'in:') => 'removed',
                str_contains($rule, 'date') => null,
                // Every string at its longest allowed.
                default => str_repeat('x', (int) (preg_match('/max:(\d+)/', $rule, $m) ? $m[1] : 5000)),
            })->all();
        $user->notify(new OverlabelsNotification(NotificationPayload::make(
            kind: $kind,
            title: str_repeat('T', NotificationPayload::TITLE_MAX),
            body: str_repeat('B', 2000),
            details: $details,
        )));
    }

    $broadcasts = collect(Event::dispatchedEvents())->flatten()
        ->filter(fn ($event) => $event instanceof ShouldBroadcast);

    expect($broadcasts)->toHaveCount(count(NotificationKinds::KINDS));

    foreach ($broadcasts as $event) {
        foreach ($event->broadcastOn() as $channel) {
            expect($channel->name)->not->toContain('alerts');
        }
        expect(strlen(json_encode($event->broadcastWith())))->toBeLessThan(1024);
    }
});

it('pushes nothing when the sender transaction rolls back', function () {
    Event::fake([NotificationPushed::class]);
    $user = User::factory()->create();

    try {
        DB::transaction(function () use ($user) {
            bellSend($user, 'removal_notice');
            throw new RuntimeException('the removal failed');
        });
    } catch (RuntimeException) {
    }

    Event::assertNotDispatched(NotificationPushed::class);
});
