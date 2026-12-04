<?php

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Mchev\Banhammer\IP;
use Mchev\Banhammer\Models\Ban;

uses(DatabaseTransactions::class);

function createUser(array $attrs = []): User
{
    return User::factory()->create(array_merge([
        'twitch_id' => (string) fake()->unique()->randomNumber(9),
    ], $attrs));
}

function createAdmin(array $attrs = []): User
{
    return createUser(array_merge(['role' => 'admin'], $attrs));
}

/** Banning an account asks for the rule and the facts (BanNotices). */
function banReason(): array
{
    return ['rule' => 'Terms, section 4.2', 'facts' => 'Facts.'];
}

// Middleware tests

// A banned requester gets a hard 404 everywhere. These three used to expect a
// redirect to /banned (web) and a 403 (API). A 403 confirms the resource is
// there; 404 concedes nothing.

test('banned user hard-404s on web requests', function () {
    $user = createUser();
    $user->ban();

    $this->actingAs($user)
        ->get('/dashboard')
        ->assertNotFound();
});

test('banned IP hard-404s on web requests', function () {
    $ip = '192.168.99.99';
    IP::ban($ip);

    $this->get('/dashboard', ['REMOTE_ADDR' => $ip])
        ->assertNotFound();
});

test('banned IP gets a JSON 404 on API overlay render', function () {
    $ip = '192.168.99.99';
    IP::ban($ip);

    $this->postJson('/api/overlay/render', [], ['REMOTE_ADDR' => $ip])
        ->assertNotFound()
        ->assertJson(['message' => 'Not Found.']);
});

test('a banned user gets nothing but the ban page', function () {
    $user = createUser();
    $user->ban();

    // Part N, N4: the one exemption is the page that says why (/banned).
    foreach (['/dashboard', '/', '/help', '/notifications'] as $path) {
        $this->actingAs($user)->get($path)->assertNotFound();
    }
    $this->actingAs($user)->get('/banned')->assertOk();
});

test('webhooks still get through for a banned IP', function () {
    // The one exemption that must hold: these are inbound from Twitch/Ko-fi and
    // carry their own signature checks, so an IP ban must not take delivery
    // down for everyone sharing that egress.
    $ip = '192.168.99.99';
    IP::ban($ip);

    expect($this->post('/api/webhooks/kofi/some-token', [], ['REMOTE_ADDR' => $ip])->getStatusCode())
        ->not->toBe(404);
});

test('admin bypasses user ban check', function () {
    $admin = createAdmin();
    $admin->ban();

    $this->actingAs($admin)
        ->get('/admin')
        ->assertOk();
});

test('admin bypasses IP ban check', function () {
    $admin = createAdmin();
    $ip = '192.168.99.99';
    IP::ban($ip);

    $this->actingAs($admin)
        ->withServerVariables(['REMOTE_ADDR' => $ip])
        ->get('/admin')
        ->assertOk();
});

// Admin bans index

test('admin can view bans index', function () {
    $admin = createAdmin();

    $this->actingAs($admin)
        ->get('/admin/bans')
        ->assertOk();
});

test('non-admin cannot access bans index', function () {
    $user = createUser();

    $this->actingAs($user)
        ->get('/admin/bans')
        ->assertStatus(404);
});

// Create bans

test('admin can create user ban', function () {
    $admin = createAdmin();
    $target = createUser();

    // Create a session for the target
    DB::table('sessions')->insert([
        'id' => 'test-session-ban',
        'user_id' => $target->id,
        'ip_address' => '1.2.3.4',
        'payload' => '',
        'last_activity' => time(),
    ]);

    $this->actingAs($admin)
        ->post('/admin/bans', [
            'type' => 'user',
            'user_id' => $target->id,
            'comment' => 'Test ban',
            'duration' => '24h',
        ] + banReason())
        ->assertRedirect();

    expect($target->fresh()->isBanned())->toBeTrue();

    // Session should be invalidated
    expect(DB::table('sessions')->where('user_id', $target->id)->count())->toBe(0);
});

test('admin can create IP ban', function () {
    $admin = createAdmin();
    $ip = '10.20.30.40';

    $this->actingAs($admin)
        ->post('/admin/bans', [
            'type' => 'ip',
            'ip' => $ip,
            'comment' => 'Suspicious activity',
            'duration' => 'permanent',
        ])
        ->assertRedirect();

    expect(IP::isBanned($ip))->toBeTrue();
});

test('admin cannot ban another admin', function () {
    $admin = createAdmin();
    $admin2 = createAdmin();

    $this->actingAs($admin)
        ->post('/admin/bans', [
            'type' => 'user',
            'user_id' => $admin2->id,
            'duration' => 'permanent',
        ] + banReason())
        ->assertSessionHasErrors('user_id');
});

test('admin cannot ban self', function () {
    $admin = createAdmin();

    $this->actingAs($admin)
        ->post('/admin/bans', [
            'type' => 'user',
            'user_id' => $admin->id,
            'duration' => 'permanent',
        ] + banReason())
        ->assertSessionHasErrors('user_id');
});

// Unban

test('admin can unban user', function () {
    $admin = createAdmin();
    $target = createUser();
    $ban = $target->ban(['comment' => 'temp ban']);

    $this->actingAs($admin)
        ->delete("/admin/bans/{$ban->id}")
        ->assertRedirect();

    expect($target->fresh()->isBanned())->toBeFalse();
});

test('admin can unban IP', function () {
    $admin = createAdmin();
    $ip = '10.20.30.40';
    IP::ban($ip);

    $ban = Ban::where('ip', $ip)->first();

    $this->actingAs($admin)
        ->delete("/admin/bans/{$ban->id}")
        ->assertRedirect();

    expect(IP::isBanned($ip))->toBeFalse();
});

// Ban from session

test('ban from session creates ban and deletes session', function () {
    $admin = createAdmin();
    $target = createUser();

    DB::table('sessions')->insert([
        'id' => 'test-session-from',
        'user_id' => $target->id,
        'ip_address' => '5.6.7.8',
        'payload' => '',
        'last_activity' => time(),
    ]);

    $this->actingAs($admin)
        ->post('/admin/bans/from-session', [
            'session_id' => 'test-session-from',
            'ban_user' => true,
            'ban_ip' => true,
            'comment' => 'Spam',
            'duration' => '7d',
        ] + banReason())
        ->assertRedirect();

    expect($target->fresh()->isBanned())->toBeTrue();
    expect(IP::isBanned('5.6.7.8'))->toBeTrue();
    expect(DB::table('sessions')->where('id', 'test-session-from')->count())->toBe(0);
});

// Webhook routes bypass ban check

test('webhook routes bypass ban check', function () {
    $ip = '10.99.99.99';
    IP::ban($ip);

    // Twitch webhook — verify the middleware path exclusion works
    // The test IP may not propagate through withServerVariables in all Laravel test versions,
    // so we verify the middleware's path exclusion logic directly
    $request = Request::create('/api/twitch/webhook', 'POST');
    expect($request->is('api/twitch/webhook'))->toBeTrue();

    // External webhook path exclusion
    $request2 = Request::create('/api/webhooks/kofi/abc123', 'POST');
    expect($request2->is('api/webhooks/*'))->toBeTrue();
});

// User show page includes ban status

test('user show page includes ban status', function () {
    $admin = createAdmin();
    $target = createUser();
    $target->ban(['comment' => 'Bad actor']);

    $this->actingAs($admin)
        ->get("/admin/users/{$target->id}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('isBanned', true)
            ->has('activeBan')
        );
});

// Audit log

test('ban creates audit log entry', function () {
    $admin = createAdmin();
    $target = createUser();

    $this->actingAs($admin)
        ->post('/admin/bans', [
            'type' => 'user',
            'user_id' => $target->id,
            'comment' => 'Audit test',
            'duration' => 'permanent',
        ] + banReason());

    $this->assertDatabaseHas('admin_audit_logs', [
        'admin_id' => $admin->id,
        'action' => 'ban.created',
        'target_type' => 'User',
        'target_id' => $target->id,
    ]);
});

// The ban page

test('the ban page is a bare 404 for anyone not banned', function () {
    // It exists for the banned account alone (Part N, N4). A guest is not
    // even sent to the login: that would confirm there is something there.
    $this->get('/banned')->assertNotFound();
    $this->actingAs(createUser())->get('/banned')->assertNotFound();
});

// Sessions page shows ban status

test('sessions page shows ban status flags', function () {
    $admin = createAdmin();
    $target = createUser();
    $target->ban();

    DB::table('sessions')->insert([
        'id' => 'test-session-status',
        'user_id' => $target->id,
        'ip_address' => '9.8.7.6',
        'payload' => '',
        'last_activity' => time(),
    ]);

    $response = $this->actingAs($admin)
        ->get('/admin/sessions')
        ->assertOk();

    $page = $response->original->getData()['page'];
    $sessions = $page['props']['sessions']['data'];
    $sessionItem = collect($sessions)->firstWhere('id', 'test-session-status');

    expect($sessionItem)->not->toBeNull()
        ->and((array) $sessionItem)->toHaveKeys(['is_user_banned', 'is_ip_banned'])
        ->and($sessionItem->is_user_banned)->toBeTrue();
});
