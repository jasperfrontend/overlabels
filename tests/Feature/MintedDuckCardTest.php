<?php

use App\Http\Controllers\Api\Internal\BotDuckController;
use App\Models\BotBuiltin;
use App\Models\BotCommand;
use App\Models\DuckDesign;
use App\Models\ExternalIntegration;
use App\Models\User;
use App\Services\Ducks\DuckNumbers;
use App\Services\Ducks\MintedDucks;
use App\Services\OgImageService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

uses(DatabaseTransactions::class);

/**
 * A minted duck's card (Part D, E5): the page at /ducks/owned/<n>, and the
 * bot's !myduck and !showduck. A number without a card answers the same way
 * whether it is unknown, blocked or retired.
 */
function cardFreeNumber(): int
{
    do {
        $number = random_int(100_000_000, 99_999_999_999);
    } while (! DuckNumbers::availableFor($number));

    return $number;
}

/** A viewer with a duck minted as $number, swimming. */
function cardMinted(?int $number = null, string $name = 'QuietFox'): array
{
    $owner = User::factory()->create(['twitch_id' => (string) fake()->unique()->numberBetween(800000000, 899999999), 'name' => $name, 'role' => 'duck_designer']);
    $design = DuckDesign::factory()->create(['user_id' => $owner->id]);
    $number ??= cardFreeNumber();
    $design->markMinted($number);
    $owner->forceFill(['active_duck_design_id' => $design->id])->save();

    return [$owner, $design->fresh(), $number];
}

function cardCommand(User $channel, string $action, User|string $chatter, string $args = ''): TestResponse
{
    $id = $chatter instanceof User ? (string) $chatter->twitch_id : $chatter;

    return test()->postJson('/api/internal/bot/duck/'.$channel->twitch_data['login'], [
        'action' => $action,
        'chatter_id' => $id,
        'chatter_login' => 'chatter'.$id,
        'chatter_display_name' => 'Chatter'.$id,
        'args' => $args,
    ], ['X-Internal-Secret' => 'card-bot-secret']);
}

function cardChannel(): User
{
    config(['services.twitchbot.listener_secret' => 'card-bot-secret']);
    $login = 'cardchannel'.fake()->unique()->numberBetween(1000, 9999);
    $user = User::factory()->create(['twitch_id' => (string) fake()->unique()->numberBetween(900000000, 999999999), 'bot_enabled' => true, 'twitch_data' => ['login' => $login]]);
    BotBuiltin::installFor($user, 'ducks');
    ExternalIntegration::create(['user_id' => $user->id, 'service' => 'ducks', 'enabled' => true, 'settings' => []]);

    return $user;
}

it('shows a minted duck\'s card: its number, its design and who designed it', function () {
    [, $design, $number] = cardMinted(name: 'QuietFox');

    $response = $this->get('/ducks/owned/'.$number)->assertOk()
        ->assertSee('Duck #'.number_format($number))
        ->assertSee('Owned by QuietFox')
        // "Own", never "mint", in anything a person reads (the URL and data keys keep their names).
        ->assertDontSee('Minted')
        ->assertDontSee('minted by')
        ->assertSee('<meta name="robots" content="noindex">', false);

    $json = json_decode(Str::between($response->getContent(), '<script type="application/json" id="duck-card-data">', '</script>'), true);
    expect($json['number'])->toBe($number)
        ->and($json['design'])->toEqual($design->design)
        ->and($json['designedBy'])->toBe('QuietFox');
});

it('gives a minted duck its own share picture, apart from the saved-duck one', function () {
    [, $design, $number] = cardMinted();

    $html = $this->get('/ducks/owned/'.$number)->assertOk()->getContent();

    // A rendered card is /og/<hash>.png; without resvg (CI) the render falls back to /ogimage.png.
    preg_match('#<meta property="og:image" content="([^"]+)"#', $html, $m);
    expect($m[1] ?? '')->toMatch('#/og/[0-9a-f]{64}\.png$|/ogimage\.png$#');

    // Where resvg runs, the minted picture is its own file, not the saved duck's.
    if (str_contains($m[1], '/og/')) {
        expect($m[1])->not->toEndWith(app(OgImageService::class)->urlForDuck($design->design));
    }
});

it('answers unknown, blocked and retired numbers with the same bare 404', function () {
    [, $design, $retired] = cardMinted();
    $design->delete(); // the duck is gone; its number stays used for good

    $bodies = collect([cardFreeNumber(), 1488, 88, $retired])
        ->map(fn ($n) => $this->get('/ducks/owned/'.$n)->assertNotFound()->getContent());

    expect($bodies->unique())->toHaveCount(1)
        ->and(DuckNumbers::availableFor($retired))->toBeFalse();
});

it('has one URL per card: no leading zeros, nothing past the highest number', function () {
    [, , $number] = cardMinted();

    $this->get('/ducks/owned/0'.$number)->assertNotFound();
    $this->get('/ducks/owned/10000000000000')->assertNotFound();
    $this->get('/ducks/owned/abc')->assertNotFound();
});

it('sends the old /ducks/minted/<n> address on to /ducks/owned/<n> for good', function () {
    [, , $number] = cardMinted();

    $this->get('/ducks/minted/'.$number)->assertStatus(301)->assertRedirect('/ducks/owned/'.$number);
    // The same number rules as the card itself: nothing to redirect for a number that cannot be one.
    $this->get('/ducks/minted/0'.$number)->assertNotFound();
    $this->get('/ducks/minted/abc')->assertNotFound();
});

it('answers !myduck with the chatter\'s card, or an invite when there is none', function () {
    $channel = cardChannel();
    [$owner, , $number] = cardMinted();
    $unminted = User::factory()->create(['twitch_id' => '777000111']);
    $unminted->forceFill(['active_duck_design_id' => DuckDesign::factory()->create(['user_id' => $unminted->id])->id])->save();

    cardCommand($channel, 'myduck', $owner)->assertOk()
        ->assertJsonPath('reply', '@Chatter'.$owner->twitch_id.' your duck is #'.number_format($number).'. '.route('ducks.owned.show', $number));

    // No website named: the panel is where a duck is made (extension XP8).
    $invite = "@Chatter%s you don't own a duck yet.";
    cardCommand($channel, 'myduck', $unminted)->assertJsonPath('reply', sprintf($invite, '777000111'));
    cardCommand($channel, 'myduck', '555000111')->assertJsonPath('reply', sprintf($invite, '555000111'));

    expect(DB::table('ducks')->whereIn('chatter_login', ['chatter'.$owner->twitch_id, 'chatter777000111'])->count())->toBe(0); // talking never joins the pond
});

it('answers !showduck with that card, the same line for any number without one, and asks for a number', function () {
    $channel = cardChannel();
    [, , $number] = cardMinted(name: 'TicanUK');
    [, $gone, $retired] = cardMinted();
    $gone->delete();

    cardCommand($channel, 'showduck', '1', (string) $number)
        ->assertJsonPath('reply', 'Duck #'.number_format($number).' is owned by TicanUK. '.route('ducks.owned.show', $number));
    cardCommand($channel, 'showduck', '1', '#'.number_format($number))
        ->assertJsonPath('reply', 'Duck #'.number_format($number).' is owned by TicanUK. '.route('ducks.owned.show', $number));

    foreach ([1488, $retired, cardFreeNumber()] as $none) {
        cardCommand($channel, 'showduck', '1', (string) $none)->assertJsonPath('reply', '@Chatter1 there is no duck #'.number_format($none).'.');
    }
    foreach (['', 'abc', '99999999999999'] as $bad) {
        cardCommand($channel, 'showduck', '1', $bad)->assertJsonPath('reply', '@Chatter1 which duck? Try !showduck 455');
    }
});

it('gives the card verbs to every new install and backfills existing ones, never over a streamer\'s own command', function () {
    $fresh = cardChannel();
    expect(BotBuiltin::where('user_id', $fresh->id)->whereIn('command', ['myduck', 'showduck'])->count())->toBe(2);

    // An install from before E5: the product's !duck, no card verbs, and a !showduck of its own.
    $old = User::factory()->create();
    BotBuiltin::create(['user_id' => $old->id, 'command' => 'duck', 'permission_level' => 'everyone', 'enabled' => true]);
    BotCommand::factory()->create(['user_id' => $old->id, 'command' => 'showduck']);

    (require database_path('migrations/2026_12_05_040000_backfill_duck_card_builtins.php'))->up();

    expect(BotBuiltin::where('user_id', $old->id)->pluck('command')->sort()->values()->all())->toBe(['duck', 'myduck']);
});

it('serves the card on ducks.cards/<n> and nothing else on that host', function () {
    [, , $number] = cardMinted(name: 'TicanUK');

    $html = $this->get('https://ducks.cards/'.$number)->assertOk()->getContent();
    expect($html)->toContain('TicanUK')
        // The one link on the card goes back to the site, not to the short host's 404s.
        ->toContain('href="'.rtrim((string) config('app.url'), '/').route('ducks.designer', [], false).'"');

    foreach (['/@quietfox', '/@'.$number, '/0'.$number, '/ducks/minted/'.$number, '/ducks/owned/'.$number, '/ducks', '/', '/login', '/api/extension/v1/state'] as $path) {
        $this->get('https://ducks.cards'.$path)->assertNotFound();
    }
    // A number without a card is the same 404 as on the site.
    $this->get('https://ducks.cards/'.cardFreeNumber())->assertNotFound();
});

it('links chat to ducks.cards only once the short links are switched on', function () {
    expect(MintedDucks::cardUrl(455))->toBe(route('ducks.owned.show', 455));

    config(['app.ducks_cards_links' => true]);

    expect(MintedDucks::cardUrl(455))->toBe('https://ducks.cards/455');
});

it('keeps the reply helpers pure', function () {
    expect(BotDuckController::showDuckReply('', 'X'))->toBe('@X which duck? Try !showduck 455');
});
