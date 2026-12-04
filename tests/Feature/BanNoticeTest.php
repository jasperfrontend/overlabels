<?php

use App\Http\Middleware\CheckBanned;
use App\Models\ModerationRecord;
use App\Models\User;
use App\Notifications\BanNotices;
use App\Notifications\NotificationKinds;
use App\Notifications\RemovalNotices;
use App\Services\UserDeletionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Mchev\Banhammer\IP;

uses(DatabaseTransactions::class);

/**
 * Bans (Part N, N4): banning an account asks for the rule and the facts and
 * writes a ban notice in the ban's own transaction; the banned account sees
 * exactly one page; IP bans stay a bare 404; and a minimal moderation record
 * outlives self-serve erasure so "warned before" shows on a new sign-up.
 */
function banAdmin(): User
{
    return User::factory()->create(['role' => 'admin']);
}

function banTarget(array $attrs = []): User
{
    return User::factory()->create(['twitch_id' => (string) fake()->unique()->randomNumber(9)] + $attrs);
}

function banNoticesOf(User $user)
{
    return $user->notifications()->where('kind', NotificationKinds::BAN_NOTICE);
}

it('bans an account with a notice to it, and refuses to without a reason', function () {
    $target = banTarget();
    $admin = banAdmin();

    $this->actingAs($admin)->post(route('admin.bans.store'), ['type' => 'user', 'user_id' => $target->id, 'duration' => 'permanent'])
        ->assertSessionHasErrors(['rule', 'facts']);
    expect($target->fresh()->isBanned())->toBeFalse();

    $this->actingAs($admin)->post(route('admin.bans.store'), [
        'type' => 'user', 'user_id' => $target->id, 'duration' => '7d', 'comment' => 'internal note',
        'rule' => 'Terms, section 4.2', 'facts' => 'Hate speech in an overlay.',
    ])->assertRedirect();

    $notice = banNoticesOf($target)->sole();
    expect($target->fresh()->isBanned())->toBeTrue()
        ->and($notice->data['title'])->toBe(BanNotices::TITLE)
        ->and($notice->data['tone'])->toBe('removal')
        ->and($notice->data['details']['rule'])->toBe('Terms, section 4.2')
        ->and($notice->data['details']['facts'])->toBe('Hate speech in an overlay.')
        ->and($notice->data['details']['until'])->not->toBeNull()
        // The admin's comment is an internal note and never reaches the notice.
        ->and(json_encode($notice->data))->not->toContain('internal note');
});

it('bans from a session with a notice, and needs no reason to ban only the IP', function () {
    $target = banTarget();
    $admin = banAdmin();
    foreach (['s-user', 's-ip'] as $id) {
        DB::table('sessions')->insert(['id' => $id, 'user_id' => $target->id, 'ip_address' => '5.6.7.'.strlen($id), 'payload' => '', 'last_activity' => time()]);
    }

    $this->actingAs($admin)->post(route('admin.bans.from-session'), ['session_id' => 's-user', 'ban_user' => true])
        ->assertSessionHasErrors(['rule', 'facts']);

    $this->actingAs($admin)->post(route('admin.bans.from-session'), ['session_id' => 's-ip', 'ban_ip' => true])->assertRedirect();
    expect(IP::isBanned('5.6.7.4'))->toBeTrue()
        ->and(banNoticesOf($target)->count())->toBe(0);

    $this->actingAs($admin)->post(route('admin.bans.from-session'), ['session_id' => 's-user', 'ban_user' => true, 'rule' => 'r', 'facts' => 'f'])
        ->assertRedirect();
    expect($target->fresh()->isBanned())->toBeTrue()
        ->and(banNoticesOf($target)->count())->toBe(1);
});

it('writes neither the ban nor the notice when the ban fails', function () {
    $target = banTarget();
    // The notice is the last write of the ban: failing it must take the ban,
    // the audit row and the moderation record down with it.
    DB::listen(function ($query) {
        if (str_contains($query->sql, 'insert into "notifications"')) {
            throw new RuntimeException('the notice write failed');
        }
    });

    expect(fn () => $this->withoutExceptionHandling()->actingAs(banAdmin())->post(route('admin.bans.store'), [
        'type' => 'user', 'user_id' => $target->id, 'rule' => 'r', 'facts' => 'f',
    ]))->toThrow(RuntimeException::class);

    expect($target->fresh()->isBanned())->toBeFalse()
        ->and(banNoticesOf($target)->count())->toBe(0)
        ->and(ModerationRecord::where('twitch_id', $target->twitch_id)->count())->toBe(0);
});

it('shows a banned account its ban, its reason and its removal notices on one page', function () {
    $target = banTarget();
    RemovalNotices::send($target, 'removed', 'your overlay "Neon"', 'Terms, section 4.2', 'A logo.');
    DB::transaction(function () use ($target) {
        $target->ban();
        BanNotices::send($target, 'Terms, section 4.3', 'Did it again.', null);
    });

    $this->actingAs($target)->get(route('notices.banned'))->assertOk()
        ->assertInertia(fn ($page) => $page->component('notices/banned')
            ->has('bans', 1)
            ->where('bans.0.details.rule', 'Terms, section 4.3')
            ->has('removals', 1)
            ->where('removals.0.details.subject', 'your overlay "Neon"')
            ->where('until', null)
            ->has('contact.email'));
});

it('answers every other route a banned account asks for with the bare 404', function () {
    $target = banTarget();
    $target->ban();
    $reached = [];

    foreach (Route::getRoutes() as $route) {
        $middleware = $route->gatherMiddleware();
        if (! in_array('GET', $route->methods(), true) || str_contains($route->uri(), '{')
            || (! in_array('web', $middleware, true) && ! in_array('api', $middleware, true))
            || in_array($route->getName(), CheckBanned::BANNED_ROUTES, true)
            // Machine endpoints: webhooks are exempt from bans on purpose, and the
            // bot's internal doors answer their own secret check first. No
            // person's session means anything to either.
            || $route->uri() === 'api/twitch/webhook' || str_starts_with($route->uri(), 'api/webhooks/')
            || str_starts_with($route->uri(), 'api/internal/')) {
            continue;
        }

        $status = $this->actingAs($target)->get('/'.ltrim($route->uri(), '/'))->getStatusCode();
        if ($status !== 404) {
            $reached[] = $route->uri().' '.$status;
        }
    }

    expect($reached)->toBe([])
        ->and(CheckBanned::BANNED_ROUTES)->toBe(['notices.banned', 'logout']);
    $this->actingAs($target)->get(route('notices.banned'))->assertOk();
    $this->actingAs($target)->post(route('logout'))->assertRedirect();
});

it('shows an impersonating admin the ban page, and lets them stop impersonating', function () {
    $admin = banAdmin();
    $target = banTarget();
    $target->ban();
    $session = ['impersonating_user_id' => $target->id, 'real_admin_id' => $admin->id];

    $this->actingAs($admin)->withSession($session)->get('/dashboard')->assertNotFound();
    $this->actingAs($admin)->withSession($session)->get('/banned')->assertOk();
    $this->actingAs($admin)->withSession($session)->post(route('admin.impersonate.stop'))->assertRedirect();

    // The exemption is the impersonating admin's alone, never the banned account's.
    $this->actingAs($target)->post(route('admin.impersonate.stop'))->assertNotFound();
});

it('leaves IP bans a bare 404, the ban page included', function () {
    IP::ban('192.168.77.77');
    $target = banTarget();
    $target->ban();

    $this->get('/banned', ['REMOTE_ADDR' => '192.168.77.77'])->assertNotFound();
    $this->actingAs($target)->withServerVariables(['REMOTE_ADDR' => '192.168.77.77'])->get('/banned')->assertNotFound();
});

it('keeps a minimal moderation record past self-serve erasure, and nothing else of the user', function () {
    $target = banTarget();
    $twitchId = $target->twitch_id;
    RemovalNotices::send($target, 'removed', 'your overlay "Neon"', 'Terms, section 4.2', 'A logo the owner has no rights to.');

    app(UserDeletionService::class)->eraseAccount($target, redactAuditTrail: true);

    $record = ModerationRecord::where('twitch_id', $twitchId)->sole();
    expect(User::withTrashed()->find($target->id))->toBeNull()
        ->and(DB::table('notifications')->where('notifiable_id', $target->id)->where('notifiable_type', User::class)->count())->toBe(0)
        ->and(array_keys($record->getAttributes()))->toEqualCanonicalizing(['id', 'twitch_id', 'kind', 'rule', 'created_at'])
        ->and($record->kind)->toBe(NotificationKinds::REMOVAL_NOTICE)
        ->and($record->rule)->toBe('Terms, section 4.2');
});

it('prunes the moderation record after two years', function () {
    $target = banTarget();
    RemovalNotices::send($target, 'removed', 'your overlay "Old"', 'old rule', 'f');
    RemovalNotices::send($target, 'removed', 'your overlay "New"', 'new rule', 'f');
    ModerationRecord::where('rule', 'old rule')->update(['created_at' => now()->subDays(ModerationRecord::KEEP_DAYS + 1)]);

    ModerationRecord::prune();

    expect(ModerationRecord::where('twitch_id', $target->twitch_id)->pluck('rule')->all())->toBe(['new rule']);
});

it('shows "warned before" when the same Twitch id signs up again, and never blocks it', function () {
    $first = banTarget();
    $twitchId = $first->twitch_id;
    RemovalNotices::send($first, 'removed', 'your overlay "Neon"', 'Terms, section 4.2', 'f');
    app(UserDeletionService::class)->eraseAccount($first, redactAuditTrail: true);

    $this->travel(1)->minutes();
    $again = User::factory()->create(['twitch_id' => $twitchId]);
    $other = banTarget();
    $admin = banAdmin();

    $this->actingAs($again)->get('/dashboard')->assertOk();

    $this->actingAs($admin)->get(route('admin.users.show', $again->id))
        ->assertInertia(fn ($page) => $page->has('warnedBefore', 1)->where('warnedBefore.0.rule', 'Terms, section 4.2'));
    $this->actingAs($admin)->get(route('admin.users.show', $other->id))
        ->assertInertia(fn ($page) => $page->has('warnedBefore', 0));

    $this->actingAs($admin)->get(route('admin.users.index', ['search' => $twitchId]))
        ->assertInertia(fn ($page) => $page->where('users.data.0.id', $again->id)->where('users.data.0.warned_before', 1));
});

it('does not call a warning to this same account "warned before"', function () {
    $target = banTarget();
    RemovalNotices::send($target, 'removed', 'your overlay "Neon"', 'r', 'f');

    expect(ModerationRecord::warnedBefore($target)->count())->toBe(0);
});
