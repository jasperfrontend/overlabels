<?php

use App\Models\DuckDesign;
use App\Models\User;
use App\Services\Ducks\DuckNumbers;
use App\Services\Ducks\Extension\ExtensionJwt;
use App\Services\Ducks\PendingMints;
use App\Services\TwitchApiService;
use App\Services\TwitchEventSubService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;

uses(DatabaseTransactions::class);

/**
 * XP3: owning a duck inside the panel. The number check, the three picks and
 * the hold go through the same PendingMints code as /ducks, and the Bits
 * receipt mints the hold the panel made.
 */
beforeEach(function () {
    config([
        'services.twitch_extension.secrets' => base64_encode('test-extension-secret-'.Str::random(8)),
        'services.twitch_extension.mint_sku' => 'duck-mint',
        'services.twitch_extension.mint_bits' => 100,
        'services.twitch_extension.allow_in_development' => false,
    ]);
    $this->mock(TwitchEventSubService::class)->shouldReceive('getAppAccessToken')->andReturn('app-token');
    $this->mock(TwitchApiService::class)->shouldReceive('getUserInfo')->andReturnUsing(fn (string $token, string $id) => [
        'id' => $id, 'login' => 'johnny56', 'display_name' => 'Johnny56', 'profile_image_url' => null,
    ]);
});

function panelOwnTwitchId(): string
{
    do {
        $id = (string) random_int(900000000, 999999999);
    } while (User::withTrashed()->where('twitch_id', $id)->exists());

    return $id;
}

function panelOwnToken(?string $twitchId): string
{
    return ExtensionJwt::sign([
        'exp' => time() + 300,
        'opaque_user_id' => $twitchId ? 'U'.$twitchId : 'A'.Str::random(10),
        'channel_id' => '73327367',
        'role' => 'viewer',
        ...($twitchId ? ['user_id' => $twitchId] : []),
    ]);
}

function panelOwnReceipt(string $twitchId): string
{
    return ExtensionJwt::sign([
        'topic' => 'bits_transaction_receipt',
        'exp' => time() + 300,
        'data' => [
            'transactionId' => 'tx-'.Str::random(12),
            'time' => now()->toIso8601String(),
            'userId' => $twitchId,
            'product' => ['domainId' => 'twitch.ext.test', 'sku' => 'duck-mint', 'displayName' => 'Own a duck', 'cost' => ['amount' => 100, 'type' => 'bits']],
        ],
    ]);
}

function panelOwnFreeNumber(): int
{
    do {
        $number = random_int(10_000_000, 99_999_999_999);
    } while (! DuckNumbers::availableFor($number));

    return $number;
}

function panelOwnViewer(): User
{
    return User::factory()->create(['twitch_id' => panelOwnTwitchId(), 'role' => User::ROLE_DUCK_DESIGNER]);
}

it('checks a number the same way /ducks does', function () {
    $free = panelOwnFreeNumber();
    $held = panelOwnFreeNumber();
    $other = panelOwnViewer();
    PendingMints::pick($other, $held);
    PendingMints::open($other, DuckDesign::factory()->create(['user_id' => $other->id]));

    $this->getJson(route('api.extension.numbers.check', $free))->assertUnauthorized();

    $token = panelOwnToken(panelOwnTwitchId());
    $this->withToken($token)->getJson(route('api.extension.numbers.check', $free))->assertOk()->assertExactJson(['available' => true]);
    $this->withToken($token)->getJson(route('api.extension.numbers.check', $held))->assertOk()->assertExactJson(['available' => false]);
});

it('picks a number on the same three picks as /ducks', function () {
    $viewer = panelOwnViewer();
    $token = panelOwnToken($viewer->twitch_id);
    $number = panelOwnFreeNumber();

    $this->withToken($token)->postJson(route('api.extension.pick'), ['number' => $number])
        ->assertOk()
        ->assertJsonPath('picks.number', $number)
        ->assertJsonPath('picks.picks_left', PendingMints::PICKS);

    $this->withToken($token)->postJson(route('api.extension.pick'), ['number' => 0])->assertUnprocessable()->assertJsonValidationErrors('number');

    expect(PendingMints::picks($viewer)['number'])->toBe($number);
});

it('holds the number for one of the viewer\'s own ducks, with its sheen and border', function () {
    $viewer = panelOwnViewer();
    $design = DuckDesign::factory()->create(['user_id' => $viewer->id]);
    $theirs = DuckDesign::factory()->create();
    $token = panelOwnToken($viewer->twitch_id);
    $number = panelOwnFreeNumber();
    PendingMints::pick($viewer, $number);

    $this->withToken($token)->postJson(route('api.extension.hold'), ['id' => $theirs->public_id])->assertNotFound();
    $this->withToken($token)->postJson(route('api.extension.hold'), ['id' => $design->public_id, 'sheen' => 'not-a-sheen'])
        ->assertUnprocessable()->assertJsonValidationErrors('sheen');

    $this->withToken($token)->postJson(route('api.extension.hold'), ['id' => $design->public_id, 'sheen' => 'cracked_ice', 'outline_color' => '#BE185D'])
        ->assertOk()
        ->assertJsonPath('pending.design_id', $design->public_id)
        ->assertJsonPath('pending.number', $number)
        ->assertJsonPath('pending.sheen', 'cracked_ice')
        ->assertJsonPath('pending.outline_color', '#be185d');
});

it('owns a duck entirely inside the panel: save, pick, hold, and the Bits receipt', function () {
    $id = panelOwnTwitchId();
    $token = panelOwnToken($id);
    $design = ['H' => '#1f6a3a', 'K' => '#1f5a30', 'N' => '#ffffff', 'R' => '#6a3a24', 'F' => '#c8c8c4', 'W' => '#8a8478', 'S' => '#3a5fd0', 'T' => '#1d1d1d', 'B' => '#e8c83a', 'preset' => 'mallard'];
    $number = panelOwnFreeNumber();

    $saved = $this->withToken($token)->postJson(route('api.extension.designs.store'), ['design' => $design])->assertCreated()->json('saved.0.id');
    $this->withToken($token)->postJson(route('api.extension.pick'), ['number' => $number])->assertOk();
    $this->withToken($token)->postJson(route('api.extension.hold'), ['id' => $saved, 'sheen' => 'glitter'])->assertOk()->assertJsonPath('pending.number', $number);

    $this->withToken($token)->postJson(route('api.extension.mint'), ['receipt' => panelOwnReceipt($id)])
        ->assertOk()->assertJson(['outcome' => 'minted', 'number' => $number, 'design_id' => $saved]);

    $state = $this->withToken($token)->getJson(route('api.extension.state'))->assertOk();
    $state->assertJsonPath('pending', null)
        ->assertJsonPath('ducks.0.id', $saved)
        ->assertJsonPath('ducks.0.number', $number)
        ->assertJsonPath('ducks.0.designedBy', 'Johnny56')
        ->assertJsonPath('ducks.0.sheen.key', 'glitter')
        ->assertJsonPath('ducks.0.swimming', true)
        ->assertJsonPath('saved.0.number', $number);
    expect($state->json('ducks.0.mintedAt'))->not->toBeNull();
});

it('sends the panel no website address any more', function () {
    $viewer = panelOwnViewer();
    $minted = DuckDesign::factory()->create(['user_id' => $viewer->id]);
    $minted->markMinted(panelOwnFreeNumber());

    foreach ([panelOwnToken($viewer->twitch_id), panelOwnToken(null)] as $token) {
        $json = $this->withToken($token)->getJson(route('api.extension.state'))->assertOk()->json();

        expect($json)->not->toHaveKey('designer_url')
            ->and(json_encode($json))->not->toContain('card_url')
            ->and(json_encode($json))->not->toContain('overlabels');
    }
});

it('tells the panel what it needs to draw the own screen', function () {
    $viewer = panelOwnViewer();

    $this->withToken(panelOwnToken($viewer->twitch_id))->getJson(route('api.extension.state'))
        ->assertOk()
        ->assertJsonPath('picks', ['number' => null, 'random' => false, 'picks_left' => PendingMints::PICKS])
        ->assertJsonPath('left_today', PendingMints::DAILY_LIMIT)
        ->assertJsonPath('closet.0.key', 'smooth')
        ->assertJsonPath('closet.0.pattern', 0)
        ->assertJsonPath('viewer.name', $viewer->name)
        ->assertJsonStructure(['default_color', 'max_saved', 'products']);
});
