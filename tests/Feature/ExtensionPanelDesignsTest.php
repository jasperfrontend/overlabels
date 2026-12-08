<?php

use App\Models\DuckDesign;
use App\Models\User;
use App\Services\Ducks\DuckDesigns;
use App\Services\Ducks\Extension\ExtensionJwt;
use App\Services\TwitchApiService;
use App\Services\TwitchEventSubService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;

uses(DatabaseTransactions::class);

/**
 * XP2: save, delete and "make it swim" through the extension panel, on the
 * same rules as the Duck Designer on /ducks (DuckDesigns).
 */
beforeEach(function () {
    config([
        'services.twitch_extension.secrets' => base64_encode('test-extension-secret-'.Str::random(8)),
        'services.twitch_extension.mint_sku' => 'duck-mint',
        'services.twitch_extension.mint_required' => false,
    ]);
    $this->mock(TwitchEventSubService::class)->shouldReceive('getAppAccessToken')->andReturn('app-token');
    $this->mock(TwitchApiService::class)->shouldReceive('getUserInfo')->andReturnUsing(fn (string $token, string $id) => [
        'id' => $id, 'login' => 'johnny56', 'display_name' => 'Johnny56', 'profile_image_url' => null,
    ]);
});

function panelDesignsTwitchId(): string
{
    do {
        $id = (string) random_int(800000000, 899999999);
    } while (User::withTrashed()->where('twitch_id', $id)->exists());

    return $id;
}

function panelDesignsToken(?string $twitchId, array $claims = []): string
{
    return ExtensionJwt::sign([
        'exp' => time() + 300,
        'opaque_user_id' => $twitchId ? 'U'.$twitchId : 'A'.Str::random(10),
        'channel_id' => '73327367',
        'role' => 'viewer',
        ...($twitchId ? ['user_id' => $twitchId] : []),
        ...$claims,
    ]);
}

function panelDesign(array $overrides = []): array
{
    return [
        'H' => '#1f6a3a', 'K' => '#1f5a30', 'N' => '#ffffff', 'R' => '#6a3a24', 'F' => '#c8c8c4',
        'W' => '#8a8478', 'S' => '#3a5fd0', 'T' => '#1d1d1d', 'B' => '#e8c83a', 'preset' => 'mallard',
        ...$overrides,
    ];
}

function panelViewer(): User
{
    return User::factory()->create(['twitch_id' => panelDesignsTwitchId(), 'role' => User::ROLE_DUCK_DESIGNER]);
}

it('shows a viewer who only looks their state, and makes no account', function () {
    $id = panelDesignsTwitchId();

    $this->withToken(panelDesignsToken($id))->getJson(route('api.extension.state'))
        ->assertOk()
        ->assertJson(['identity' => true, 'saved' => [], 'max_saved' => DuckDesigns::MAX_SAVED]);

    expect(User::withTrashed()->where('twitch_id', $id)->exists())->toBeFalse();
});

it('makes the account on the first save, with the Twitch name, and reuses it on the next', function () {
    $id = panelDesignsTwitchId();

    $first = $this->withToken(panelDesignsToken($id))->postJson(route('api.extension.designs.store'), ['design' => panelDesign()])
        ->assertCreated()
        ->assertJsonPath('identity', true)
        ->assertJsonCount(1, 'saved');

    $user = User::where('twitch_id', $id)->firstOrFail();
    expect($user->name)->toBe('Johnny56')
        ->and($user->role)->toBe(User::ROLE_DUCK_DESIGNER)
        ->and($first->json('saved.0.design'))->toEqual(panelDesign())
        ->and($first->json('saved.0.active'))->toBeFalse()
        ->and($first->json('saved.0.number'))->toBeNull()
        ->and($first->json('saved.0.saved_at'))->not->toBeNull();

    $this->withToken(panelDesignsToken($id))->postJson(route('api.extension.designs.store'), ['design' => panelDesign(['B' => '#ff8800'])])
        ->assertCreated()
        ->assertJsonCount(2, 'saved')
        ->assertJsonPath('saved.0.design.B', '#ff8800');

    expect(User::where('twitch_id', $id)->count())->toBe(1);
});

it('lets nobody write without a Twitch token, or without sharing their identity', function () {
    $this->postJson(route('api.extension.designs.store'), ['design' => panelDesign()])->assertUnauthorized();

    $this->withToken(panelDesignsToken(null))->postJson(route('api.extension.designs.store'), ['design' => panelDesign()])
        ->assertForbidden()->assertExactJson(['error' => 'identity']);
});

it('refuses a banned viewer', function () {
    $viewer = panelViewer();
    $viewer->ban();

    $this->withToken(panelDesignsToken($viewer->twitch_id))->postJson(route('api.extension.designs.store'), ['design' => panelDesign()])
        ->assertForbidden()->assertExactJson(['error' => 'refused']);

    expect($viewer->duckDesigns()->count())->toBe(0);
});

it('holds the panel to the same rules as the website: a valid design, ten at most', function () {
    $viewer = panelViewer();
    $token = panelDesignsToken($viewer->twitch_id);

    $this->withToken($token)->postJson(route('api.extension.designs.store'), ['design' => panelDesign(['H' => 'green'])])
        ->assertUnprocessable()->assertJsonValidationErrors('design');
    $this->withToken($token)->postJson(route('api.extension.designs.store'), ['design' => 'a duck'])
        ->assertUnprocessable()->assertJsonValidationErrors('design');

    DuckDesign::factory()->count(DuckDesigns::MAX_SAVED)->create(['user_id' => $viewer->id]);
    $this->withToken($token)->postJson(route('api.extension.designs.store'), ['design' => panelDesign()])
        ->assertUnprocessable()->assertJsonValidationErrors('design');

    expect($viewer->duckDesigns()->count())->toBe(DuckDesigns::MAX_SAVED);
});

it('deletes only the viewer\'s own duck', function () {
    $viewer = panelViewer();
    $mine = DuckDesign::factory()->create(['user_id' => $viewer->id]);
    $theirs = DuckDesign::factory()->create();
    $token = panelDesignsToken($viewer->twitch_id);

    $this->withToken($token)->deleteJson(route('api.extension.designs.destroy', $theirs->public_id))->assertNotFound();
    $this->withToken($token)->deleteJson(route('api.extension.designs.destroy', $mine->public_id))
        ->assertOk()->assertJsonCount(0, 'saved');

    expect(DuckDesign::find($mine->id))->toBeNull()->and(DuckDesign::find($theirs->id))->not->toBeNull();
});

it('makes one of the viewer\'s own ducks swim, and only a minted one once minting is required', function () {
    $viewer = panelViewer();
    $plain = DuckDesign::factory()->create(['user_id' => $viewer->id]);
    $minted = DuckDesign::factory()->create(['user_id' => $viewer->id]);
    $minted->markMinted(random_int(10_000_000, 99_999_999_999));
    $theirs = DuckDesign::factory()->create();
    $token = panelDesignsToken($viewer->twitch_id);

    $this->withToken($token)->postJson(route('api.extension.active'), ['id' => $plain->public_id])->assertOk();
    expect($viewer->fresh()->active_duck_design_id)->toBe($plain->id);

    $this->withToken($token)->postJson(route('api.extension.active'), ['id' => $theirs->public_id])->assertNotFound();

    config(['services.twitch_extension.mint_required' => true]);
    $this->withToken($token)->postJson(route('api.extension.active'), ['id' => $plain->public_id])
        ->assertUnprocessable()->assertJsonValidationErrors('id');
    $response = $this->withToken($token)->postJson(route('api.extension.active'), ['id' => $minted->public_id])->assertOk();

    expect($viewer->fresh()->active_duck_design_id)->toBe($minted->id)
        ->and(collect($response->json('saved'))->firstWhere('id', $minted->public_id)['active'])->toBeTrue();

    $this->withToken($token)->postJson(route('api.extension.active'), ['id' => null])->assertOk();
    expect($viewer->fresh()->active_duck_design_id)->toBeNull();
});

it('never changes a minted duck: a save is always a new duck', function () {
    $viewer = panelViewer();
    $minted = DuckDesign::factory()->create(['user_id' => $viewer->id]);
    $number = random_int(10_000_000, 99_999_999_999);
    $minted->markMinted($number);
    $before = $minted->fresh()->design;

    $this->withToken(panelDesignsToken($viewer->twitch_id))
        ->postJson(route('api.extension.designs.store'), ['design' => panelDesign(['B' => '#00ff00']), 'id' => $minted->public_id])
        ->assertCreated()->assertJsonCount(2, 'saved');

    expect($minted->fresh()->design)->toEqual($before)->and($minted->fresh()->number)->toBe($number);
});
