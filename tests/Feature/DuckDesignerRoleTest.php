<?php

use App\Console\Commands\PruneIdleDuckDesigners;
use App\Events\UserRegistered;
use App\Http\Controllers\Ducks\DuckDesignerAuthController;
use App\Http\Middleware\RestrictDuckDesigners;
use App\Jobs\SetupUserEventSubSubscriptions;
use App\Models\DuckDesign;
use App\Models\User;
use App\Services\Ducks\DuckNumbers;
use App\Services\IdleAccountSweep;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Laravel\Socialite\Contracts\Provider;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;

uses(RefreshDatabase::class);

/*
 * Duck Designer D2 (2026-11-30): viewers log in with Twitch asking for no
 * scopes, as role duck_designer, with none of the streamer setup, and reach
 * nothing in the app but the duck pages.
 */

function duckTwitchUser(string $twitchId = '555000111', string $login = 'quietfox'): void
{
    Http::fake();
    Queue::fake();

    $socialiteUser = (new SocialiteUser)->map([
        'id' => $twitchId,
        'nickname' => $login,
        'name' => ucfirst($login),
        'avatar' => 'https://example.test/'.$login.'.png',
    ]);
    $socialiteUser->user = ['id' => $twitchId, 'login' => $login];
    $socialiteUser->token = 'viewer-token';
    $socialiteUser->refreshToken = 'viewer-refresh';
    $socialiteUser->expiresIn = 3600;
    $socialiteUser->approvedScopes = [];

    $provider = Mockery::mock(Provider::class);
    $provider->shouldReceive('user')->andReturn($socialiteUser);
    Socialite::shouldReceive('driver')->with('twitch')->andReturn($provider);
}

/** A round trip that started at /ducks/login. */
function duckCallback()
{
    return test()->withSession([DuckDesignerAuthController::FLOW_KEY => true])->get('/auth/callback/twitch');
}

test('the viewer login asks Twitch for no scopes at all, not even email', function () {
    $response = $this->get('/ducks/login')->assertRedirect();

    parse_str((string) parse_url($response->headers->get('Location'), PHP_URL_QUERY), $query);
    expect($response->headers->get('Location'))->toStartWith('https://id.twitch.tv/oauth2/authorize')
        ->and($query['scope'] ?? '')->toBe('')
        ->and(session(DuckDesignerAuthController::FLOW_KEY))->toBeTrue();
});

test('a new viewer becomes a duck_designer with none of the streamer setup', function () {
    Event::fake([UserRegistered::class]);
    duckTwitchUser();

    duckCallback()->assertRedirect(route('ducks.designer'));

    $user = User::where('twitch_id', '555000111')->sole();
    expect($user->role)->toBe(User::ROLE_DUCK_DESIGNER)
        ->and($user->name)->toBe('quietfox')
        ->and($user->access_token)->toBeNull()
        ->and($user->refresh_token)->toBeNull()
        ->and($user->webhook_secret)->toBeNull()
        ->and($user->twitch_scopes)->toBeNull()
        ->and($user->twitch_data)->toBeNull()
        ->and($user->eventsub_auto_connect)->toBeFalse()
        ->and(auth()->id())->toBe($user->id);
    Event::assertNotDispatched(UserRegistered::class);
    Queue::assertNotPushed(SetupUserEventSubSubscriptions::class);
    Http::assertNothingSent();
});

test('a streamer through the duck door is logged in and left exactly as they were', function () {
    $streamer = User::factory()->create([
        'twitch_id' => '555000111', 'access_token' => 'streamer-token', 'eventsub_auto_connect' => false,
    ]);
    duckTwitchUser();

    duckCallback()->assertRedirect(route('ducks.designer'));

    $fresh = $streamer->fresh();
    expect($fresh->role)->toBe('user')
        ->and($fresh->access_token)->toBe('streamer-token')
        ->and(auth()->id())->toBe($streamer->id);
});

test('a banned viewer is sent to the ban page and nowhere else', function () {
    $viewer = User::factory()->create(['twitch_id' => '555000111', 'role' => User::ROLE_DUCK_DESIGNER]);
    $viewer->ban();
    duckTwitchUser();

    duckCallback()->assertRedirect(route('notices.banned'));

    $this->get('/ducks')->assertNotFound();
    $this->get('/banned')->assertOk();
});

test('a viewer who logs in as a streamer is upgraded, set up as new, and keeps their ducks', function () {
    Event::fake([UserRegistered::class]);
    $viewer = User::factory()->create([
        'twitch_id' => '555000111', 'role' => User::ROLE_DUCK_DESIGNER, 'eventsub_auto_connect' => false,
        'webhook_secret' => null, 'access_token' => null,
    ]);
    DuckDesign::factory()->create(['user_id' => $viewer->id]);
    duckTwitchUser();

    $this->get('/auth/callback/twitch')->assertRedirect('/dashboard');

    $fresh = $viewer->fresh();
    expect($fresh->role)->toBe('user')
        ->and($fresh->access_token)->toBe('viewer-token')
        ->and($fresh->webhook_secret)->not->toBeNull()
        ->and($fresh->eventsub_auto_connect)->toBeTrue()
        ->and($fresh->duckDesigns()->count())->toBe(1)
        ->and(User::count())->toBe(1);
    Event::assertDispatched(UserRegistered::class);
    Queue::assertPushed(SetupUserEventSubSubscriptions::class);
});

test('every route behind a login is closed to a viewer, except the duck pages, their notices and logout', function () {
    $closed = 0;
    foreach (Route::getRoutes() as $route) {
        $request = Request::create('/'.ltrim($route->uri(), '/'));
        $request->setRouteResolver(fn () => $route);
        $name = (string) $route->getName();
        $needsLogin = collect($route->gatherMiddleware())->contains(
            fn ($m) => is_string($m) && (in_array($m, RestrictDuckDesigners::LOGIN_MIDDLEWARE, true) || str_starts_with($m, 'auth:'))
        );

        $expected = $needsLogin && ! str_starts_with($name, 'ducks.') && ! str_starts_with($name, 'notices.') && $name !== 'logout';
        expect(RestrictDuckDesigners::closedToViewers($request))->toBe($expected, $route->uri());
        $closed += $expected ? 1 : 0;
    }
    expect($closed)->toBeGreaterThan(100);
});

test('a viewer sees public pages and the designer, and 404s on the app', function () {
    $viewer = User::factory()->create(['role' => User::ROLE_DUCK_DESIGNER]);

    $this->actingAs($viewer)->get('/ducks')->assertOk();
    $this->actingAs($viewer)->get('/products')->assertOk();
    $this->actingAs($viewer)->get('/dashboard')->assertNotFound();
    $this->actingAs($viewer)->get('/settings/integrations')->assertNotFound();
    $this->actingAs($viewer)->get('/templates')->assertNotFound();
});

test('a streamer is untouched by the viewer rule', function () {
    $streamer = User::factory()->create(['eventsub_auto_connect' => false, 'eventsub_connected_at' => now()]);

    $this->actingAs($streamer)->get('/dashboard')->assertOk();
});

test('the 48-hour idle sweep never deletes a viewer', function () {
    $viewer = User::factory()->create(['role' => User::ROLE_DUCK_DESIGNER, 'created_at' => now()->subDays(10)]);

    expect(app(IdleAccountSweep::class)->idle()->pluck('id'))->not->toContain($viewer->id);
});

test('viewers idle for 90 days are deleted with their ducks; active and banned ones stay', function () {
    $old = now()->subDays(PruneIdleDuckDesigners::DAYS + 1);
    $idle = User::factory()->create(['role' => User::ROLE_DUCK_DESIGNER]);
    $recentLogin = User::factory()->create(['role' => User::ROLE_DUCK_DESIGNER]);
    $recentDesign = User::factory()->create(['role' => User::ROLE_DUCK_DESIGNER]);
    $banned = User::factory()->create(['role' => User::ROLE_DUCK_DESIGNER]);
    $streamer = User::factory()->create();
    DuckDesign::factory()->create(['user_id' => $idle->id, 'created_at' => $old]);
    DuckDesign::factory()->create(['user_id' => $recentDesign->id]);
    $banned->ban();
    User::whereKey([$idle->id, $recentDesign->id, $banned->id, $streamer->id])->update(['updated_at' => $old]);

    $this->artisan('ducks:prune-designers')->assertSuccessful();

    expect(User::withTrashed()->find($idle->id))->toBeNull()
        ->and(DuckDesign::where('user_id', $idle->id)->count())->toBe(0)
        ->and(User::find($recentLogin->id))->not->toBeNull()
        ->and(User::find($recentDesign->id))->not->toBeNull()
        ->and(User::find($banned->id))->not->toBeNull()
        ->and(User::find($streamer->id))->not->toBeNull();
});

test('a viewer who owns a minted duck is never pruned, however long they stay away', function () {
    $old = now()->subDays(PruneIdleDuckDesigners::DAYS * 4);
    $owner = User::factory()->create(['role' => User::ROLE_DUCK_DESIGNER]);
    $minted = DuckDesign::factory()->create(['user_id' => $owner->id, 'created_at' => $old]);
    $minted->markMinted(random_int(100_000_000_000, 999_999_999_999));
    DuckDesign::factory()->create(['user_id' => $owner->id, 'created_at' => $old]); // an unminted one beside it
    User::whereKey($owner->id)->update(['updated_at' => $old]);

    $this->artisan('ducks:prune-designers')->assertSuccessful();

    expect(User::find($owner->id))->not->toBeNull()
        ->and($minted->fresh())->not->toBeNull()
        ->and(DuckDesign::where('user_id', $owner->id)->count())->toBe(2);
});

/*
 * "Delete my account" on /ducks (2026-12-05): a viewer deletes their own
 * account there; minted numbers stay retired and purchase records stay,
 * unlinked from the account.
 */

test('a viewer deletes their account from /ducks: ducks gone, numbers retired, receipts kept', function () {
    $viewer = User::factory()->create(['role' => User::ROLE_DUCK_DESIGNER]);
    $number = random_int(100_000_000_000, 999_999_999_999);
    $minted = DuckDesign::factory()->create(['user_id' => $viewer->id]);
    $minted->markMinted($number);
    DB::table('extension_transactions')->insert([
        'transaction_id' => 'tx-before-delete',
        'user_id' => $viewer->id,
        'twitch_user_id' => $viewer->twitch_id,
        'sku' => 'mint_duck',
        'bits' => 100,
        'duck_design_id' => $minted->id,
        'number' => $number,
        'outcome' => 'minted',
    ]);

    $this->actingAs($viewer)
        ->delete('/ducks/account', ['confirmation' => 'DELETE ACCOUNT'])
        ->assertRedirect(route('ducks.designer'));

    $receipt = DB::table('extension_transactions')->where('transaction_id', 'tx-before-delete')->first();
    expect(User::withTrashed()->find($viewer->id))->toBeNull()
        ->and(DuckDesign::where('user_id', $viewer->id)->count())->toBe(0)
        ->and(DuckNumbers::availableFor($number))->toBeFalse()
        ->and($receipt)->not->toBeNull()
        ->and($receipt->user_id)->toBeNull()
        ->and($receipt->number)->toBe($number);
    $this->assertGuest();
});

test('the delete needs DELETE ACCOUNT typed exactly', function () {
    $viewer = User::factory()->create(['role' => User::ROLE_DUCK_DESIGNER]);

    $this->actingAs($viewer)
        ->delete('/ducks/account', ['confirmation' => 'delete account'])
        ->assertSessionHasErrors('confirmation');

    expect(User::find($viewer->id))->not->toBeNull();
});

test('a streamer cannot delete their account from /ducks', function () {
    $streamer = User::factory()->create();

    $this->actingAs($streamer)->delete('/ducks/account', ['confirmation' => 'DELETE ACCOUNT'])->assertNotFound();

    expect(User::find($streamer->id))->not->toBeNull();
});

test('an impersonating admin cannot delete a viewer account', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $viewer = User::factory()->create(['role' => User::ROLE_DUCK_DESIGNER]);

    $this->actingAs($admin)
        ->withSession(['impersonating_user_id' => $viewer->id, 'real_admin_id' => $admin->id])
        ->delete('/ducks/account', ['confirmation' => 'DELETE ACCOUNT'])
        ->assertForbidden();

    expect(User::find($viewer->id))->not->toBeNull();
});

test('only a viewer is offered the delete button on /ducks', function () {
    $viewer = User::factory()->create(['role' => User::ROLE_DUCK_DESIGNER]);
    $streamer = User::factory()->create(['eventsub_auto_connect' => false, 'eventsub_connected_at' => now()]);

    $this->actingAs($viewer)->get('/ducks')->assertInertia(fn ($page) => $page->where('canDeleteAccount', true));
    $this->actingAs($streamer)->get('/ducks')->assertInertia(fn ($page) => $page->where('canDeleteAccount', false));
    auth()->logout();
    $this->get('/ducks')->assertInertia(fn ($page) => $page->where('canDeleteAccount', false));
});
