<?php

use App\Models\ExternalIntegration;
use App\Models\User;
use App\Services\TwitchScopeService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * A product's extra Twitch scope is asked only of streamers who installed it
 * (Jasper, 2026-11-29: VIP scoped to installs), and on EVERY later login of
 * theirs, because a Twitch login grants exactly what it asks for.
 */
beforeEach(function () {
    $this->user = User::factory()->create(['twitch_id' => '555', 'twitch_scopes' => TwitchScopeService::REQUIRED_SCOPES]);
});

function installDucksFor(User $user): void
{
    ExternalIntegration::create(['user_id' => $user->id, 'service' => 'ducks', 'enabled' => true, 'settings' => []]);
}

test('a streamer without the product is asked for nothing extra and misses nothing', function () {
    $scopes = app(TwitchScopeService::class);

    expect($scopes->scopesFor($this->user))->not->toContain('channel:read:vips')
        ->and($scopes->getMissingScopes($this->user))->toBe([]);
});

test('installing Duck\'n Quack adds the VIP scope to what a login asks for, and to what the banner says is missing', function () {
    installDucksFor($this->user);
    $scopes = app(TwitchScopeService::class);

    expect($scopes->scopesFor($this->user))->toContain('channel:read:vips')
        ->and($scopes->getMissingScopes($this->user))->toBe(['channel:read:vips']);

    $this->user->update(['twitch_scopes' => [...TwitchScopeService::REQUIRED_SCOPES, 'channel:read:vips']]);
    expect($scopes->getMissingScopes($this->user->fresh()))->toBe([]);
});

test('a switched-off install asks for nothing extra', function () {
    installDucksFor($this->user);
    ExternalIntegration::where('user_id', $this->user->id)->update(['enabled' => false]);

    expect(app(TwitchScopeService::class)->scopesFor($this->user))->not->toContain('channel:read:vips');
});

test('the install cookie carries a logged-out login, and an unknown product in it is ignored', function () {
    $scopes = app(TwitchScopeService::class);

    expect($scopes->scopesFor(null, TwitchScopeService::productsFromCookie('ducks')))->toContain('channel:read:vips')
        ->and(TwitchScopeService::productsFromCookie('ducks,hacker,'))->toBe(['ducks'])
        ->and(TwitchScopeService::productsFromCookie(null))->toBe([]);
});

test('the login redirect asks a logged-in Duck\'n Quack streamer for the VIP scope, and nobody else', function () {
    $redirect = fn () => test()->get('/auth/redirect/twitch')->headers->get('Location');

    expect(urldecode((string) $redirect()))->not->toContain('channel:read:vips');

    installDucksFor($this->user);
    $this->actingAs($this->user);
    expect(urldecode((string) $redirect()))->toContain('channel:read:vips');
});
