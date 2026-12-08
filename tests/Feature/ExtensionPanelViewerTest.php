<?php

use App\Console\Commands\PruneIdleDuckDesigners;
use App\Models\User;
use App\Services\Ducks\Extension\ExtensionViewers;
use App\Services\TwitchApiService;
use App\Services\TwitchEventSubService;
use Illuminate\Foundation\Testing\DatabaseTransactions;

uses(DatabaseTransactions::class);

/**
 * XP1: a panel viewer becomes an Overlabels viewer account, made on the first
 * write only, from the Twitch id they shared (Jasper, 2026-12-08).
 */
function panelViewerClaims(string $twitchId, array $claims = []): array
{
    return ['exp' => time() + 300, 'opaque_user_id' => 'U'.$twitchId, 'user_id' => $twitchId, 'channel_id' => '73327367', 'role' => 'viewer', ...$claims];
}

function panelFreeTwitchId(): string
{
    do {
        $id = (string) random_int(700000000, 799999999);
    } while (User::withTrashed()->where('twitch_id', $id)->exists());

    return $id;
}

beforeEach(function () {
    $this->mock(TwitchEventSubService::class)->shouldReceive('getAppAccessToken')->andReturn('app-token');
    $this->mock(TwitchApiService::class)->shouldReceive('getUserInfo')->andReturnUsing(fn (string $token, string $id) => [
        'id' => $id,
        'login' => 'johnny56',
        'display_name' => 'Johnny56',
        'profile_image_url' => 'https://static-cdn.jtvnw.net/jtv_user_pictures/johnny56.png',
    ]);
});

it('makes no account when a viewer only looks', function () {
    $id = panelFreeTwitchId();

    expect(app(ExtensionViewers::class)->find(panelViewerClaims($id)))->toBeNull()
        ->and(User::withTrashed()->where('twitch_id', $id)->exists())->toBeFalse();
});

it('makes a viewer account on the first write, with the Twitch name, and reuses it after', function () {
    $id = panelFreeTwitchId();
    $viewers = app(ExtensionViewers::class);

    $first = $viewers->forWrite(panelViewerClaims($id));

    expect($first)->not->toBeNull()
        ->and($first->name)->toBe('Johnny56')
        ->and($first->avatar)->toBe('https://static-cdn.jtvnw.net/jtv_user_pictures/johnny56.png')
        ->and($first->role)->toBe(User::ROLE_DUCK_DESIGNER)
        ->and($viewers->forWrite(panelViewerClaims($id))->id)->toBe($first->id)
        ->and($viewers->find(panelViewerClaims($id))->id)->toBe($first->id)
        ->and(User::where('twitch_id', $id)->count())->toBe(1);
});

it('falls back to the Twitch id as the name when Twitch does not answer', function () {
    $this->mock(TwitchApiService::class)->shouldReceive('getUserInfo')->andThrow(new Exception('helix down'));
    $id = panelFreeTwitchId();

    expect(app(ExtensionViewers::class)->forWrite(panelViewerClaims($id))->name)->toBe($id);
});

it('never ties an anonymous or unshared viewer to an account', function (array $claims) {
    $id = panelFreeTwitchId();

    expect(app(ExtensionViewers::class)->forWrite(panelViewerClaims($id, $claims)))->toBeNull()
        ->and(User::withTrashed()->where('twitch_id', $id)->exists())->toBeFalse();
})->with([
    'identity not shared' => [['user_id' => null]],
    'anonymous session' => [['opaque_user_id' => 'Aabc123']],
    'not a Twitch id' => [['user_id' => '12ab']],
]);

it('refuses a banned account and never revives a deleted one', function () {
    $banned = User::factory()->create(['twitch_id' => panelFreeTwitchId(), 'role' => User::ROLE_DUCK_DESIGNER]);
    $banned->ban();
    $deleted = User::factory()->create(['twitch_id' => panelFreeTwitchId(), 'role' => User::ROLE_DUCK_DESIGNER]);
    $deleted->delete();
    $viewers = app(ExtensionViewers::class);

    expect($viewers->forWrite(panelViewerClaims($banned->twitch_id)))->toBeNull()
        ->and($viewers->find(panelViewerClaims($banned->twitch_id)))->toBeNull()
        ->and($viewers->forWrite(panelViewerClaims($deleted->twitch_id)))->toBeNull()
        ->and($deleted->fresh()->trashed())->toBeTrue()
        ->and(User::withTrashed()->where('twitch_id', $deleted->twitch_id)->count())->toBe(1);
});

it('counts a panel write as activity, so the idle prune leaves the account alone', function () {
    $viewer = User::factory()->create(['twitch_id' => panelFreeTwitchId(), 'role' => User::ROLE_DUCK_DESIGNER]);
    $viewer->forceFill(['updated_at' => now()->subDays(PruneIdleDuckDesigners::DAYS + 5)])->saveQuietly();

    expect(PruneIdleDuckDesigners::idle()->whereKey($viewer->id)->exists())->toBeTrue();

    app(ExtensionViewers::class)->forWrite(panelViewerClaims($viewer->twitch_id));

    expect(PruneIdleDuckDesigners::idle()->whereKey($viewer->id)->exists())->toBeFalse();
});
