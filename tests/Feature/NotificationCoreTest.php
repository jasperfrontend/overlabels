<?php

use App\Models\User;
use App\Notifications\NotificationKinds;
use App\Notifications\NotificationPayload;
use App\Notifications\NotificationPrune;
use App\Notifications\NotificationRouting;
use App\Notifications\OverlabelsNotification;
use App\Services\IdleAccountSweep;
use App\Services\UserDeletionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

uses(DatabaseTransactions::class);

/**
 * The notification core (Part N, N1): one notification class, a normalized
 * payload checked against its kind, a per-streamer routing grid, the in-app
 * copy of record in `notifications` with its `kind`, a 90-day prune that never
 * touches removal or ban notices, and erasure taking every row with it.
 * Design: docs/private/in-app-notifications.md.
 */
function noticeRemoval(array $overrides = []): NotificationPayload
{
    return NotificationPayload::make(...array_merge([
        'kind' => NotificationKinds::REMOVAL_NOTICE,
        'title' => 'Your overlay "Neon Alerts" has been removed',
        'details' => [
            'action' => 'removed',
            'subject' => 'the overlay "Neon Alerts"',
            'rule' => 'Terms, section 4.2',
            'facts' => 'It showed a copyrighted logo.',
        ],
    ], $overrides));
}

function noticeUpdate(array $overrides = []): NotificationPayload
{
    return NotificationPayload::make(...array_merge([
        'kind' => NotificationKinds::PRODUCT_UPDATE,
        'title' => 'Follower Bowling just got updated',
        'link' => '/products/follower-bowling',
        'details' => ['product' => 'follower-bowling', 'version' => 2],
    ], $overrides));
}

function noticeRows(User $user)
{
    return DB::table('notifications')->where('notifiable_type', User::class)->where('notifiable_id', $user->id);
}

it('stores the in-app copy with its kind, and the payload in data', function () {
    $user = User::factory()->create();

    $user->notify(new OverlabelsNotification(noticeUpdate()));

    $row = noticeRows($user)->first();
    expect($row->kind)->toBe('product_update')
        ->and($row->acknowledged_at)->toBeNull()
        ->and($row->read_at)->toBeNull()
        ->and(json_decode($row->data, true))->toBe([
            'title' => 'Follower Bowling just got updated',
            'body' => null,
            'link' => '/products/follower-bowling',
            'tone' => 'updated',
            'details' => ['product' => 'follower-bowling', 'version' => 2],
        ]);
});

it('writes the in-app copy inside the sender transaction, so a rollback leaves nothing', function () {
    $user = User::factory()->create();

    try {
        DB::transaction(function () use ($user) {
            $user->notify(new OverlabelsNotification(noticeRemoval()));
            expect(noticeRows($user)->count())->toBe(1);

            throw new RuntimeException('the removal failed');
        });
    } catch (RuntimeException) {
    }

    expect(noticeRows($user)->count())->toBe(0);
});

it('checks every kind against its own details schema', function (string $kind, array $details, bool $valid) {
    $make = fn () => NotificationPayload::make(kind: $kind, title: 'A title', details: $details);

    if ($valid) {
        expect($make()->kind)->toBe($kind);
    } else {
        expect($make)->toThrow(ValidationException::class);
    }
})->with([
    'removal complete' => ['removal_notice', ['action' => 'hidden', 'subject' => 's', 'rule' => 'r', 'facts' => 'f'], true],
    'removal without facts' => ['removal_notice', ['action' => 'hidden', 'subject' => 's', 'rule' => 'r'], false],
    'removal with an unknown action' => ['removal_notice', ['action' => 'nuked', 'subject' => 's', 'rule' => 'r', 'facts' => 'f'], false],
    'ban complete' => ['ban_notice', ['rule' => 'r', 'facts' => 'f', 'until' => null], true],
    'ban without a rule' => ['ban_notice', ['facts' => 'f'], false],
    'update complete' => ['product_update', ['product' => 'snow', 'version' => 3], true],
    'update with version 0' => ['product_update', ['product' => 'snow', 'version' => 0], false],
    'news complete' => ['news', ['update_id' => 12], true],
    'news without its post' => ['news', [], false],
    'announcement plain' => ['announcement', [], true],
    'announcement with a stray key' => ['announcement', ['audience' => 'everyone'], false],
    'problem with a stray key' => ['problem', ['why' => 'x'], false],
]);

it('refuses an unknown kind, a missing title, an outside link and an unknown tone', function (array $overrides) {
    expect(fn () => noticeUpdate($overrides))->toThrow(ValidationException::class);
})->with([
    'unknown kind' => [['kind' => 'special_offer', 'details' => []]],
    'empty title' => [['title' => '']],
    'title too long' => [['title' => str_repeat('a', NotificationPayload::TITLE_MAX + 1)]],
    'absolute link' => [['link' => 'https://example.com/']],
    'protocol relative link' => [['link' => '//example.com/']],
    'unknown tone' => [['tone' => 'pink']],
]);

it('keeps red for removal and ban notices only', function () {
    expect(noticeRemoval()->tone)->toBe('removal')
        ->and(fn () => noticeRemoval(['tone' => 'neutral']))->toThrow(ValidationException::class)
        ->and(fn () => noticeUpdate(['tone' => 'removal']))->toThrow(ValidationException::class)
        ->and(noticeUpdate(['tone' => 'success'])->tone)->toBe('success');
});

it('routes by the streamer grid, falling back to the kind default', function () {
    $user = User::factory()->create();

    expect(NotificationRouting::wants($user, 'product_update', 'in_app'))->toBeTrue()
        ->and(NotificationRouting::wants($user, 'product_update', 'discord'))->toBeFalse();

    NotificationRouting::set($user, 'product_update', 'in_app', false);
    $user->save();
    $user->refresh();

    expect(NotificationRouting::wants($user, 'product_update', 'in_app'))->toBeFalse();

    $user->notify(new OverlabelsNotification(noticeUpdate()));
    expect(noticeRows($user)->count())->toBe(0);
});

it('keeps removal and ban notices in-app whatever the grid says', function () {
    $user = User::factory()->create(['preferences' => ['notifications' => [
        'removal_notice' => ['in_app' => false],
        'ban_notice' => ['in_app' => false],
    ]]]);

    NotificationRouting::set($user, 'removal_notice', 'in_app', false);

    expect(NotificationRouting::wants($user, 'removal_notice', 'in_app'))->toBeTrue()
        ->and(NotificationRouting::wants($user, 'ban_notice', 'in_app'))->toBeTrue()
        ->and(NotificationRouting::grid($user)['removal_notice']['in_app'])->toBeTrue();

    $user->notify(new OverlabelsNotification(noticeRemoval()));
    expect(noticeRows($user)->count())->toBe(1);
});

it('refuses a route that does not exist', function () {
    $user = User::factory()->create();

    expect(fn () => NotificationRouting::set($user, 'product_update', 'email', true))
        ->toThrow(InvalidArgumentException::class);
});

it('prunes ordinary notifications after 90 days and never a removal or ban notice', function () {
    $user = User::factory()->create();

    $user->notify(new OverlabelsNotification(noticeUpdate()));
    $user->notify(new OverlabelsNotification(noticeRemoval()));
    $user->notify(new OverlabelsNotification(NotificationPayload::make(
        kind: 'ban_notice', title: 'Your account has been banned', details: ['rule' => 'r', 'facts' => 'f'],
    )));
    noticeRows($user)->update(['created_at' => now()->subDays(91)]);
    $user->notify(new OverlabelsNotification(noticeUpdate(['title' => 'A fresh one'])));

    NotificationPrune::run();

    expect(noticeRows($user)->pluck('kind')->sort()->values()->all())
        ->toBe(['ban_notice', 'product_update', 'removal_notice'])
        ->and(noticeRows($user)->where('kind', 'product_update')->count())->toBe(1);
});

it('deletes every notification of an erased account, removal notices included', function () {
    Http::fake(['*' => Http::response(['data' => []], 200)]);
    Storage::fake('images');
    $user = User::factory()->create();
    $other = User::factory()->create();

    $user->notify(new OverlabelsNotification(noticeUpdate()));
    $user->notify(new OverlabelsNotification(noticeRemoval()));
    $other->notify(new OverlabelsNotification(noticeUpdate()));

    app(UserDeletionService::class)->eraseAccount($user);

    expect(noticeRows($user)->count())->toBe(0)
        ->and(noticeRows($other)->count())->toBe(1);
});

it('deletes the notifications of an account the idle sweep erases', function () {
    Http::fake(['*' => Http::response(['data' => []], 200)]);
    Storage::fake('images');
    $user = User::factory()->create(['created_at' => now()->subHours(49)]);

    $user->notify(new OverlabelsNotification(noticeUpdate()));

    expect(app(IdleAccountSweep::class)->erase($user))->toBeTrue()
        ->and(noticeRows($user)->count())->toBe(0);
});
