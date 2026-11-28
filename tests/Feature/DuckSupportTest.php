<?php

use App\Models\Duck;
use App\Models\ExternalIntegration;
use App\Models\User;
use App\Services\Ducks\DuckPondGate;
use App\Services\Ducks\DuckService;
use App\Services\Ducks\DuckSupport;
use App\Services\TwitchApiService;
use App\Services\TwitchScopeService;
use App\Services\TwitchTokenService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;

uses(RefreshDatabase::class);

beforeEach(function () {
    Cache::flush();
    $this->user = User::factory()->create(['twitch_id' => '777000', 'access_token' => 'tok']);
    // Keep rounds out of these tests: the gate stays closed.
    $this->app->instance(DuckPondGate::class, new class extends DuckPondGate
    {
        public function isOpen(User $streamer): bool
        {
            return false;
        }
    });
    $this->mock(TwitchTokenService::class, fn ($m) => $m->shouldReceive('ensureValidToken')->andReturnTrue());
    ExternalIntegration::create(['user_id' => $this->user->id, 'service' => 'ducks', 'enabled' => true, 'settings' => []]);
    $this->ducks = app(DuckService::class);
});

function supportPops(string $login): ?int
{
    return Duck::where('chatter_login', $login)->value('pops');
}

function setPops(string $login, int $pops): void
{
    Duck::where('chatter_login', $login)->update(['pops' => $pops]);
}

test('a follow refills every duck in play by one, up to the magazine', function () {
    $this->ducks->join($this->user, 'a', 'a');
    $this->ducks->join($this->user, 'b', 'b');
    setPops('a', 0);
    setPops('b', 3);

    app(DuckSupport::class)->note($this->user, 'channel.follow', ['user_login' => 'newfollower']);

    expect(supportPops('a'))->toBe(1)->and(supportPops('b'))->toBe(3)
        ->and(Duck::where('chatter_login', 'newfollower')->exists())->toBeFalse(); // a follow is a gift to the pond, not a duck
});

test('a counted flood of follows tops every duck up once, never past the magazine', function () {
    $this->ducks->join($this->user, 'a', 'a');
    setPops('a', 0);

    app(DuckSupport::class)->note($this->user, 'channel.follow', [], 400);

    expect(supportPops('a'))->toBe(DuckSupport::MAGAZINE);
});

test('a sub refills the subscriber by tier, and tier 3 gets the extra stack', function () {
    $this->ducks->join($this->user, 'tierone', 'tierone');
    $this->ducks->join($this->user, 'tiertwo', 'tiertwo');
    $this->ducks->join($this->user, 'tierthree', 'tierthree');
    foreach (['tierone', 'tiertwo', 'tierthree'] as $l) {
        setPops($l, 0);
    }
    $support = app(DuckSupport::class);

    $support->note($this->user, 'channel.subscribe', ['user_login' => 'tierone', 'tier' => '1000', 'is_gift' => false]);
    $support->note($this->user, 'channel.subscription.message', ['user_login' => 'tiertwo', 'tier' => '2000']);
    $support->note($this->user, 'channel.subscribe', ['user_login' => 'tierthree', 'tier' => '3000', 'is_gift' => false]);

    expect(supportPops('tierone'))->toBe(1)
        ->and(supportPops('tiertwo'))->toBe(2)
        ->and(supportPops('tierthree'))->toBe(DuckSupport::TIER3_STACK);
});

test('a resub with a magazine of 2 only tops up to 3, once', function () {
    $this->ducks->join($this->user, 'resubber', 'resubber');
    setPops('resubber', 2);

    app(DuckSupport::class)->note($this->user, 'channel.subscription.message', ['user_login' => 'resubber', 'tier' => '2000']);

    expect(supportPops('resubber'))->toBe(DuckSupport::MAGAZINE);
});

test('subscribing without a duck brings the subscriber\'s duck into the pond, holding the pops', function () {
    app(DuckSupport::class)->note($this->user, 'channel.subscribe', ['user_login' => 'brandnew', 'user_name' => 'BrandNew', 'user_id' => '5', 'tier' => '2000', 'is_gift' => false]);

    $duck = Duck::where('chatter_login', 'brandnew')->first();
    expect($duck)->not->toBeNull()
        ->and($duck->chatter_display_name)->toBe('BrandNew')
        ->and($duck->pops)->toBe(2);
});

test('a gift sub credits the gifter only, never the recipients; an anonymous gift credits nobody', function () {
    $support = app(DuckSupport::class);

    $support->note($this->user, 'channel.subscription.gift', ['user_login' => 'gifter', 'user_name' => 'Gifter', 'tier' => '1000', 'total' => 100, 'is_anonymous' => false]);
    $support->note($this->user, 'channel.subscribe', ['user_login' => 'recipient', 'tier' => '1000', 'is_gift' => true]);
    $support->note($this->user, 'channel.subscription.gift', ['user_login' => null, 'tier' => '3000', 'total' => 5, 'is_anonymous' => true]);

    expect(Duck::pluck('chatter_login')->all())->toBe(['gifter']);
});

test('a raid feeds every duck 1 pop per 100 raiders (1 to 3) and brings the raider\'s duck', function () {
    $this->ducks->join($this->user, 'a', 'a');
    setPops('a', 0);
    $support = app(DuckSupport::class);

    $support->note($this->user, 'channel.raid', ['from_broadcaster_user_login' => 'raider', 'from_broadcaster_user_name' => 'Raider', 'viewers' => 299]);

    expect(supportPops('a'))->toBe(2)
        ->and(supportPops('raider'))->toBe(2);

    setPops('a', 0);
    $support->note($this->user, 'channel.raid', ['from_broadcaster_user_login' => 'tiny', 'viewers' => 12]);
    expect(supportPops('a'))->toBe(1); // at least 1

    setPops('a', 0);
    $support->note($this->user, 'channel.raid', ['from_broadcaster_user_login' => 'huge', 'viewers' => 5000]);
    expect(supportPops('a'))->toBe(3); // at most 3
});

test('bits and donations never count, and a channel without the product is left alone', function () {
    $this->ducks->join($this->user, 'a', 'a');
    setPops('a', 0);
    $support = app(DuckSupport::class);

    $support->note($this->user, 'channel.cheer', ['user_login' => 'a', 'bits' => 1000]);
    expect(supportPops('a'))->toBe(0);

    ExternalIntegration::where('user_id', $this->user->id)->update(['enabled' => false]);
    $support->note($this->user, 'channel.follow', []);
    expect(supportPops('a'))->toBe(0);
});

test('a VIP starts with one more, over the magazine for a tier 3 sub, but only once the streamer granted the VIP scope', function () {
    $this->mock(TwitchApiService::class, function ($m) {
        $m->shouldReceive('getUserSubscriptionTier')->with('tok', '777000', 'viponly')->andReturnNull();
        $m->shouldReceive('getUserSubscriptionTier')->with('tok', '777000', 'vipt3')->andReturn('3000');
        $m->shouldReceive('isVip')->andReturnTrue();
    });

    // Without the scope the VIP check is never made.
    expect(app(DuckSupport::class)->startingPops($this->user, 'viponly'))->toBe(1);

    Cache::flush();
    $this->user->update(['twitch_scopes' => [...TwitchScopeService::REQUIRED_SCOPES, 'channel:read:vips']]);
    $support = app(DuckSupport::class);

    expect($support->startingPops($this->user->fresh(), 'viponly'))->toBe(2)
        ->and($support->startingPops($this->user->fresh(), 'vipt3'))->toBe(4);
});

test('starting pops follow the sub tier, and a failed lookup starts on 1', function () {
    $this->mock(TwitchApiService::class, function ($m) {
        $m->shouldReceive('getUserSubscriptionTier')->with('tok', '777000', 't3')->andReturn('3000');
        $m->shouldReceive('getUserSubscriptionTier')->with('tok', '777000', 't2')->andReturn('2000');
        $m->shouldReceive('getUserSubscriptionTier')->with('tok', '777000', 'none')->andReturnNull();
        $m->shouldReceive('getUserSubscriptionTier')->with('tok', '777000', 'boom')->andThrow(new RuntimeException('helix down'));
    });
    $support = app(DuckSupport::class);

    expect($support->startingPops($this->user, 't3'))->toBe(3)
        ->and($support->startingPops($this->user, 't2'))->toBe(2)
        ->and($support->startingPops($this->user, 'none'))->toBe(1)
        ->and($support->startingPops($this->user, 'boom'))->toBe(1)
        ->and($support->startingPops($this->user, null))->toBe(1);
});
