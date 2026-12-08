<?php

use App\Http\Controllers\Api\Internal\BotDuckController;
use App\Models\DuckDesign;
use App\Models\User;
use App\Services\Ducks\DuckNumbers;
use App\Services\Ducks\DuckSheens;
use App\Services\Ducks\Extension\ExtensionJwt;
use App\Services\Ducks\PendingMints;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;

uses(DatabaseTransactions::class);

/**
 * What a minted duck wears (Part D, E6): a sheen from the viewer's closet and
 * a border colour, picked on the website before the mint and fixed for good
 * once the duck is minted. The card, the pond and the bot all show it.
 */
function sheenViewer(): User
{
    return User::factory()->create(['twitch_id' => (string) fake()->unique()->numberBetween(500000000, 599999999), 'role' => 'duck_designer']);
}

function sheenFreeNumber(): int
{
    do {
        $number = random_int(10_000_000, 99_999_999_999);
    } while (! DuckNumbers::availableFor($number));

    return $number;
}

it('holds the sheen and border colour on the pending mint', function () {
    $viewer = sheenViewer();
    $design = DuckDesign::factory()->create(['user_id' => $viewer->id]);

    $this->actingAs($viewer)->post(route('ducks.mint.store'), ['id' => $design->public_id, 'sheen' => 'cat_eye', 'outline_color' => '#A78BFA'])
        ->assertSessionHasNoErrors();

    $pending = PendingMints::openFor($viewer);
    expect($pending['sheen'])->toBe('cat_eye')
        ->and($pending['outline_color'])->toBe('#a78bfa');
});

it('starts from the plain sheen and the default colour when none is picked', function () {
    $viewer = sheenViewer();
    PendingMints::open($viewer, DuckDesign::factory()->create(['user_id' => $viewer->id]));

    expect(PendingMints::openFor($viewer))
        ->sheen->toBe(DuckSheens::DEFAULT)
        ->outline_color->toBe(DuckSheens::DEFAULT_COLOR);
});

it('refuses a sheen outside the closet and a colour that is not one', function (array $input, string $field) {
    $viewer = sheenViewer();
    $design = DuckDesign::factory()->create(['user_id' => $viewer->id]);

    $this->actingAs($viewer)->post(route('ducks.mint.store'), ['id' => $design->public_id, ...$input])->assertSessionHasErrors($field);
    expect(PendingMints::openFor($viewer))->toBeNull();
})->with([
    'unknown sheen' => [['sheen' => 'gold_leaf'], 'sheen'],
    'colour name' => [['outline_color' => 'red'], 'outline_color'],
    'css smuggled in' => [['outline_color' => '#46e0f0;background:url(x)'], 'outline_color'],
    'short hex' => [['outline_color' => '#fff'], 'outline_color'],
]);

it('puts what was picked on the duck when the mint is fulfilled, and it never changes after', function () {
    config([
        'services.twitch_extension.secrets' => base64_encode('sheen-extension-secret'),
        'services.twitch_extension.mint_sku' => 'duck-mint',
        'services.twitch_extension.allow_in_development' => false,
    ]);
    $viewer = sheenViewer();
    $design = DuckDesign::factory()->create(['user_id' => $viewer->id]);
    PendingMints::pick($viewer, $number = sheenFreeNumber());
    PendingMints::open($viewer, $design, 'horizon', '#ff3366');

    $token = ExtensionJwt::sign(['exp' => time() + 300, 'opaque_user_id' => 'U'.$viewer->twitch_id, 'user_id' => (string) $viewer->twitch_id, 'channel_id' => '73327367', 'role' => 'viewer']);
    $receipt = ExtensionJwt::sign(['topic' => 'bits_transaction_receipt', 'exp' => time() + 300, 'data' => [
        'transactionId' => 'tx-'.Str::random(12), 'time' => now()->toIso8601String(), 'userId' => (string) $viewer->twitch_id,
        'product' => ['domainId' => 'twitch.ext.test', 'sku' => 'duck-mint', 'displayName' => 'Mint a duck', 'cost' => ['amount' => 100, 'type' => 'bits']],
    ]]);
    $this->withToken($token)->postJson(route('api.extension.mint'), ['receipt' => $receipt])->assertOk()->assertJsonPath('number', $number);

    $minted = $design->fresh();
    expect($minted->sheen)->toBe('horizon')
        ->and($minted->outline_color)->toBe('#ff3366')
        ->and(DuckSheens::worn($minted))->toBe(['key' => 'horizon', 'name' => 'Horizon', 'pattern' => 7, 'color' => '#ff3366']);

    expect(fn () => $minted->forceFill(['sheen' => 'glitter'])->save())->toThrow(LogicException::class);
});

it('shows the sheen on the card, to the pond and in the bot\'s lines; an unminted duck wears none', function () {
    $owner = sheenViewer();
    $owner->forceFill(['name' => 'QuietFox'])->save();
    $design = DuckDesign::factory()->create(['user_id' => $owner->id]);

    $this->getJson(route('api.overlay.duck-design', $design->public_id))->assertOk()
        ->assertJsonPath('sheen', null)
        ->assertHeader('Cache-Control', 'max-age=300, public');

    $design->markMinted($number = sheenFreeNumber(), 'glitter', '#22cc88');
    $owner->forceFill(['active_duck_design_id' => $design->id])->save();

    $this->getJson(route('api.overlay.duck-design', $design->public_id))->assertOk()
        ->assertJsonPath('sheen', ['key' => 'glitter', 'name' => 'Glitter', 'pattern' => 4, 'color' => '#22cc88'])
        ->assertHeader('Cache-Control', 'immutable, max-age=31536000, public');

    $page = $this->get(route('ducks.minted.show', $number))->assertOk()->getContent();
    $card = json_decode(Str::between($page, '<script type="application/json" id="duck-card-data">', '</script>'), true);
    expect($card['sheen'])->toBe(['key' => 'glitter', 'name' => 'Glitter', 'pattern' => 4, 'color' => '#22cc88']);

    // The chat lines name no sheen since the extension's own words (XP8); the card shows it.
    expect(BotDuckController::showDuckReply((string) $number, 'X'))->toBe('Duck #'.number_format($number).' is owned by QuietFox. '.route('ducks.minted.show', $number))
        ->and(BotDuckController::myDuckReply((string) $owner->twitch_id, 'QuietFox'))->toBe('@QuietFox your duck is #'.number_format($number).'. '.route('ducks.minted.show', $number));
});

it('offers the closet on the designer page', function () {
    $viewer = sheenViewer();

    $this->actingAs($viewer)->get(route('ducks.designer'))->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('mint.default_color', DuckSheens::DEFAULT_COLOR)
            ->where('mint.closet.0', ['key' => 'smooth', 'name' => 'Smooth'])
            ->has('mint.closet', count(DuckSheens::CATALOGUE)));
});
