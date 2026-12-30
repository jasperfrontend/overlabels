<?php

use App\Models\SignupJourney;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Laravel\Socialite\Contracts\Provider;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;

uses(RefreshDatabase::class);

/**
 * After a Twitch login the callback sends you back to where you were going,
 * which the login page stores from ?redirect_to=. Anyone can write that into a
 * link, so the callback follows it only when it is on our own site: otherwise
 * /login?redirect_to=https://evil.example was an open redirect that landed
 * people on a foreign site straight after a genuine login.
 */
function loginThroughTwitchAfterVisiting(?string $redirectTo, bool $newAccount = false)
{
    if (! $newAccount) {
        User::factory()->create([
            'twitch_id' => '123456789',
            'eventsub_auto_connect' => false,
            'eventsub_connected_at' => now(),
        ]);
    }

    Http::fake();
    Queue::fake();

    $socialiteUser = (new SocialiteUser)->map([
        'id' => '123456789',
        'nickname' => 'testbroadcaster',
        'name' => 'Test Broadcaster',
        'avatar' => 'https://example.test/avatar.png',
    ]);
    $socialiteUser->user = ['id' => '123456789', 'login' => 'testbroadcaster'];
    $socialiteUser->token = 'access-token';
    $socialiteUser->refreshToken = 'refresh-token';
    $socialiteUser->expiresIn = 3600;
    $socialiteUser->approvedScopes = ['channel:read:subscriptions'];

    $provider = Mockery::mock(Provider::class);
    $provider->shouldReceive('user')->andReturn($socialiteUser);
    Socialite::shouldReceive('driver')->with('twitch')->andReturn($provider);

    if ($redirectTo !== null) {
        test()->get('/login?redirect_to='.urlencode($redirectTo))->assertOk();
    }

    return test()->get('/auth/callback/twitch');
}

it('returns to a page on our own site after logging in', function () {
    $target = url('/products/chat-plinko/install');

    loginThroughTwitchAfterVisiting($target)->assertRedirect($target);
});

it('returns to a site-relative path after logging in', function () {
    loginThroughTwitchAfterVisiting('/products/chat-plinko/install')
        ->assertRedirect(url('/products/chat-plinko/install'));
});

it('sends you to the dashboard instead of another site', function (string $redirectTo) {
    loginThroughTwitchAfterVisiting($redirectTo)->assertRedirect('/dashboard');
})->with([
    'another host' => 'https://evil.example/products/chat-plinko/install',
    'protocol-relative host' => '//evil.example/phish',
]);

// These are not foreign URLs to url(): it reads them as paths and puts our own
// host in front, so the worst they do is open a 404 on Overlabels. What matters
// is that the Location the browser follows never names another host.
it('keeps tricky addresses on our own host', function (string $redirectTo) {
    $location = loginThroughTwitchAfterVisiting($redirectTo)->headers->get('Location');

    expect(parse_url($location, PHP_URL_HOST))->toBe(parse_url(url('/'), PHP_URL_HOST));
})->with([
    'backslash host' => '/\\evil.example/phish',
    'another scheme' => 'javascript:alert(1)',
]);

it('still refuses a JSON endpoint on our own site', function () {
    loginThroughTwitchAfterVisiting(url('/api/overlay/render'))->assertRedirect('/dashboard');
});

it('remembers which page a new account was heading to', function (?string $redirectTo, string $route, ?string $slug) {
    loginThroughTwitchAfterVisiting($redirectTo, newAccount: true)->assertRedirect();

    expect(SignupJourney::sole()->only(['entry_route', 'entry_slug']))->toBe(['entry_route' => $route, 'entry_slug' => $slug]);
})->with([
    'an install page' => ['/products/chat-plinko/install', 'products.manage', 'chat-plinko'],
    'an install page of no product we have' => ['/products/not-a-product/install', 'products.manage', null],
    'nowhere in particular' => [null, 'dashboard.index', null],
    'another site' => ['https://evil.example/products/chat-plinko/install', 'dashboard.index', null],
]);

it('records no entrance for an account that already existed', function () {
    loginThroughTwitchAfterVisiting('/products/chat-plinko/install');

    expect(SignupJourney::whereNotNull('entry_route')->count())->toBe(0);
});
