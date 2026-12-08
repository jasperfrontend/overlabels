<?php

use App\Events\DuckPondUpdated;
use App\Models\BotChatOutbox;
use App\Models\DuckDesign;
use App\Models\RecipeInstance;
use App\Models\User;
use App\Services\BotModeratedChannels;
use App\Services\Ducks\DuckNumbers;
use App\Services\Ducks\DuckProduct;
use App\Services\Ducks\Extension\ExtensionJwt;
use App\Services\Ducks\PendingMints;
use App\Services\Recipes\RecipeCatalog;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;

uses(DatabaseTransactions::class);

/**
 * The extension's backend (Part D, E2): Twitch-signed tokens on every
 * request, the viewer's waiting duck, and a mint fulfilled from a signed
 * Bits receipt exactly once.
 */
beforeEach(function () {
    config([
        'services.twitch_extension.secrets' => base64_encode('test-extension-secret-'.Str::random(8)),
        'services.twitch_extension.mint_sku' => 'duck-mint',
        'services.twitch_extension.allow_in_development' => false,
    ]);
});

function extViewer(): User
{
    return User::factory()->create(['twitch_id' => (string) fake()->unique()->numberBetween(600000000, 699999999), 'role' => 'duck_designer']);
}

function extToken(?User $viewer, array $claims = []): string
{
    return ExtensionJwt::sign([
        'exp' => time() + 300,
        'opaque_user_id' => $viewer ? 'U'.$viewer->twitch_id : 'A'.Str::random(10),
        'channel_id' => '73327367',
        'role' => 'viewer',
        ...($viewer ? ['user_id' => (string) $viewer->twitch_id] : []),
        ...$claims,
    ]);
}

function extReceipt(User $viewer, string $transactionId, array $product = []): string
{
    return ExtensionJwt::sign([
        'topic' => 'bits_transaction_receipt',
        'exp' => time() + 300,
        'data' => [
            'transactionId' => $transactionId,
            'time' => now()->toIso8601String(),
            'userId' => (string) $viewer->twitch_id,
            'product' => ['domainId' => 'twitch.ext.test', 'sku' => 'duck-mint', 'displayName' => 'Mint a duck', 'cost' => ['amount' => 100, 'type' => 'bits'], ...$product],
        ],
    ]);
}

function extFreeNumber(): int
{
    do {
        $number = random_int(10_000_000, 99_999_999_999);
    } while (! DuckNumbers::availableFor($number));

    return $number;
}

/** A viewer with a duck readied on the website, holding $number. */
function extReady(?int $number = null): array
{
    $viewer = extViewer();
    $design = DuckDesign::factory()->create(['user_id' => $viewer->id]);
    $number ??= extFreeNumber();
    PendingMints::pick($viewer, $number);
    PendingMints::open($viewer, $design);

    return [$viewer, $design, $number];
}

it('refuses a request without a valid Twitch-signed token', function (?string $token) {
    $request = $token === null ? $this->getJson(route('api.extension.state')) : $this->withToken($token)->getJson(route('api.extension.state'));

    $request->assertUnauthorized();
})->with([
    'no token' => [null],
    'garbage' => ['not.a.jwt'],
    'wrong secret' => [fn () => (function () {
        $token = extToken(extViewer());
        config(['services.twitch_extension.secrets' => base64_encode('another-secret')]);

        return $token;
    })()],
    'expired' => [fn () => extToken(extViewer(), ['exp' => time() - 5])],
    'alg none' => [fn () => rtrim(strtr(base64_encode('{"alg":"none"}'), '+/', '-_'), '=').'.'.rtrim(strtr(base64_encode('{"exp":9999999999,"role":"viewer"}'), '+/', '-_'), '=').'.'],
]);

it('asks for the identity first, and then shows the duck waiting to be minted', function () {
    $this->withToken(extToken(null))->getJson(route('api.extension.state'))
        ->assertOk()->assertJson(['identity' => false, 'pending' => null])
        ->assertJsonPath('products.0', ['kind' => 'mint', 'sku' => 'duck-mint', 'bits' => 100]);

    [$viewer, $design, $number] = extReady();

    $this->withToken(extToken($viewer))->getJson(route('api.extension.state'))
        ->assertOk()
        ->assertJsonPath('identity', true)
        ->assertJsonPath('pending.number', $number)
        ->assertJsonPath('ducks', []);
    expect($this->withToken(extToken($viewer))->getJson(route('api.extension.state'))->json('pending.design'))->toEqual($design->design);
});

it('mints the duck from a signed receipt: its number, swimming, the hold closed', function () {
    [$viewer, $design, $number] = extReady();

    $this->withToken(extToken($viewer))->postJson(route('api.extension.mint'), ['receipt' => extReceipt($viewer, 'tx-'.Str::random(12))])
        ->assertOk()->assertExactJson(['outcome' => 'minted', 'number' => $number, 'design_id' => $design->public_id]);

    expect($design->fresh()->number)->toBe($number)
        ->and($viewer->fresh()->active_duck_design_id)->toBe($design->id)
        ->and(PendingMints::openFor($viewer))->toBeNull()
        ->and(DuckNumbers::availableFor($number, extViewer()))->toBeFalse();

    $this->withToken(extToken($viewer))->getJson(route('api.extension.state'))
        ->assertJsonPath('pending', null)
        ->assertJsonPath('ducks.0.number', $number)
        ->assertJsonPath('ducks.0.swimming', true)
        // The panel draws the card itself (XP3, XP6): no website address.
        ->assertJsonPath('ducks.0.designedBy', $viewer->name);
});

it('never mints the same transaction twice', function () {
    [$viewer, $design, $number] = extReady();
    $receipt = extReceipt($viewer, 'tx-replayed');

    $first = $this->withToken(extToken($viewer))->postJson(route('api.extension.mint'), ['receipt' => $receipt])->assertOk()->json();

    // A second duck readied, then the old receipt sent again: it mints nothing new.
    $second = DuckDesign::factory()->create(['user_id' => $viewer->id]);
    PendingMints::open($viewer, $second);
    $again = $this->withToken(extToken($viewer))->postJson(route('api.extension.mint'), ['receipt' => $receipt])->assertOk()->json();

    expect($again)->toBe($first)
        ->and($second->fresh()->number)->toBeNull()
        ->and(DB::table('extension_transactions')->where('transaction_id', 'tx-replayed')->count())->toBe(1);
});

it('refuses a forged receipt, someone else\'s, another product and a test purchase', function (Closure $receipt) {
    [$viewer, $design] = extReady();

    $this->withToken(extToken($viewer))->postJson(route('api.extension.mint'), ['receipt' => $receipt($viewer)])
        ->assertUnprocessable()->assertJsonValidationErrors('receipt');

    expect($design->fresh()->number)->toBeNull()
        ->and(DB::table('extension_transactions')->where('twitch_user_id', $viewer->twitch_id)->exists())->toBeFalse();
})->with([
    'forged' => [function (User $viewer) {
        $real = extReceipt($viewer, 'tx-forged');
        [$header, $payload] = explode('.', $real);

        return $header.'.'.$payload.'.'.rtrim(strtr(base64_encode(hash_hmac('sha256', $header.'.'.$payload, 'guessed', true)), '+/', '-_'), '=');
    }],
    'someone else\'s' => [fn (User $viewer) => extReceipt(extViewer(), 'tx-other')],
    'another product' => [fn (User $viewer) => extReceipt($viewer, 'tx-sku', ['sku' => 'something-else'])],
    'a cheaper price' => [fn (User $viewer) => extReceipt($viewer, 'tx-cheap', ['cost' => ['amount' => 1, 'type' => 'bits']])],
    'a test purchase' => [fn (User $viewer) => extReceipt($viewer, 'tx-dev', ['inDevelopment' => true])],
    'not a receipt' => [fn (User $viewer) => extToken($viewer)],
]);

it('accepts a test purchase where in-development products are allowed', function () {
    config(['services.twitch_extension.allow_in_development' => true]);
    [$viewer, $design] = extReady();

    $this->withToken(extToken($viewer))->postJson(route('api.extension.mint'), ['receipt' => extReceipt($viewer, 'tx-hosted-test', ['inDevelopment' => true])])
        ->assertOk();

    expect($design->fresh()->number)->not->toBeNull()
        ->and(DB::table('extension_transactions')->where('transaction_id', 'tx-hosted-test')->value('in_development'))->toBeTrue();
});

it('still gives a duck when the hold expired before the purchase', function () {
    [$viewer, $design, $number] = extReady();
    $this->travel(2)->hours();

    $this->withToken(extToken($viewer))->postJson(route('api.extension.mint'), ['receipt' => extReceipt($viewer, 'tx-late')])
        ->assertOk()->assertJsonPath('number', $number);

    expect($design->fresh()->number)->toBe($number);
});

it('gives a drawn number when the expired hold\'s number was taken meanwhile', function () {
    [$viewer, $design, $number] = extReady();
    $this->travel(2)->hours();
    [$other] = extReady($number);

    $minted = $this->withToken(extToken($viewer))->postJson(route('api.extension.mint'), ['receipt' => extReceipt($viewer, 'tx-taken')])
        ->assertOk()->json('number');

    expect($minted)->not->toBe($number)
        ->and($design->fresh()->number)->toBe($minted);
});

it('records Bits spent with nothing to mint, and mints nothing', function () {
    $viewer = extViewer();

    $this->withToken(extToken($viewer))->postJson(route('api.extension.mint'), ['receipt' => extReceipt($viewer, 'tx-nothing')])
        ->assertStatus(409)->assertJsonPath('outcome', 'unfulfilled');

    expect(DB::table('extension_transactions')->where('transaction_id', 'tx-nothing')->value('outcome'))->toBe('unfulfilled');
});

/*
 * After the mint (E4): the bot's one line in the channel where it happened,
 * and the mint splash in that channel's pond.
 */

/** A streamer whose channel the viewer mints in; $moderated null = mod status unknown. */
function extChannel(bool $botEnabled = true, ?bool $moderated = true, bool $pond = true): User
{
    $streamer = User::factory()->create(['twitch_id' => (string) fake()->unique()->numberBetween(700000000, 799999999), 'bot_enabled' => $botEnabled]);
    $id = (string) $streamer->twitch_id;
    app()->instance(BotModeratedChannels::class, new class($moderated === null ? null : ($moderated ? [$id] : [])) extends BotModeratedChannels
    {
        public function __construct(private readonly ?array $ids) {}

        public function broadcasterIds(): ?array
        {
            return $this->ids;
        }
    });
    if ($pond) {
        $catalog = app(RecipeCatalog::class);
        $recipe = $catalog->sync($catalog->find(DuckProduct::SLUG));
        RecipeInstance::create(['recipe_id' => $recipe->id, 'user_id' => $streamer->id, 'instance_slug' => 'ducks_'.$streamer->id]);
    }

    return $streamer;
}

function extMintIn(User $channel, User $viewer, string $transactionId): void
{
    test()->withToken(extToken($viewer, ['channel_id' => (string) $channel->twitch_id]))
        ->postJson(route('api.extension.mint'), ['receipt' => extReceipt($viewer, $transactionId)])
        ->assertOk();
}

it('announces a mint once in that channel: one bot line and one mint splash', function () {
    Event::fake([DuckPondUpdated::class]);
    $channel = extChannel();
    [$viewer, , $number] = extReady();

    extMintIn($channel, $viewer, 'tx-announced');
    extMintIn($channel, $viewer, 'tx-announced'); // the same receipt again announces nothing

    $lines = BotChatOutbox::where('user_id', $channel->id)->pluck('message');
    expect($lines)->toHaveCount(1)
        ->and($lines[0])->toBe($viewer->name.' just minted duck #'.number_format($number).' here for 100 Bits! '.url('/ducks/minted/'.$number));

    Event::assertDispatchedTimes(DuckPondUpdated::class, 1);
    Event::assertDispatched(DuckPondUpdated::class, fn (DuckPondUpdated $e) => $e->broadcasterId === (string) $channel->twitch_id
        && $e->ducks === []
        && $e->broadcastWith()['mint']['number'] === $number
        && is_float($e->broadcastWith()['mint']['at']));
});

it('posts nothing where the bot is off, not a moderator, or its mod status is unknown', function (bool $botEnabled, ?bool $moderated) {
    Event::fake([DuckPondUpdated::class]);
    $channel = extChannel($botEnabled, $moderated);
    [$viewer] = extReady();

    extMintIn($channel, $viewer, 'tx-quiet-'.Str::random(6));

    expect(BotChatOutbox::where('user_id', $channel->id)->count())->toBe(0);
    Event::assertDispatchedTimes(DuckPondUpdated::class, 1); // the pond splashes all the same
})->with([
    'bot off' => [false, true],
    'not a moderator' => [true, false],
    'mod status unknown' => [true, null],
]);

it('splashes no pond where Duck\'n Quack is not installed, and announces nothing in a channel Overlabels does not know', function () {
    Event::fake([DuckPondUpdated::class]);
    $channel = extChannel(pond: false);
    [$viewer] = extReady();
    extMintIn($channel, $viewer, 'tx-no-pond');

    expect(BotChatOutbox::where('user_id', $channel->id)->count())->toBe(1);
    Event::assertNotDispatched(DuckPondUpdated::class);

    [$stranger] = extReady();
    $before = BotChatOutbox::count();
    test()->withToken(extToken($stranger, ['channel_id' => '799999999999']))
        ->postJson(route('api.extension.mint'), ['receipt' => extReceipt($stranger, 'tx-unknown-channel')])
        ->assertOk()->assertJsonPath('outcome', 'minted');

    expect(BotChatOutbox::count())->toBe($before);
    Event::assertNotDispatched(DuckPondUpdated::class);
});
