<?php

use App\Models\DuckDesign;
use App\Models\User;
use App\Services\Ducks\DuckNumbers;
use App\Services\Ducks\PendingMints;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

uses(DatabaseTransactions::class);

/**
 * Duck numbers and the pending mint (Part D, E1): blocked and reserved
 * numbers, retired numbers never minted again, the picks counted on the
 * server, the one-hour hold, one per viewer, and the daily limit.
 */
function mintViewer(?string $twitchId = null): User
{
    return User::factory()->create(['twitch_id' => $twitchId ?? (string) fake()->unique()->numberBetween(500000000, 599999999), 'role' => 'duck_designer']);
}

function mintDesign(User $viewer): DuckDesign
{
    return DuckDesign::factory()->create(['user_id' => $viewer->id]);
}

/** A number nobody has, minted or held, in this test's database. */
function freeNumber(): int
{
    do {
        $number = random_int(10_000_000, 99_999_999_999);
    } while (! DuckNumbers::availableFor($number));

    return $number;
}

it('refuses the well-known hate codes', function (int $code) {
    expect(DuckNumbers::BLOCKED)->toContain($code)
        ->and(DuckNumbers::availableFor($code, mintViewer()))->toBeFalse();
})->with([14, 88, 109, 1312, 1488]);

it('refuses numbers outside one to a trillion', function (int $number) {
    expect(DuckNumbers::availableFor($number, mintViewer()))->toBeFalse();
})->with([0, -5, 1_000_000_000_001]);

it('keeps #1 for JasperDiscovers and #2 for TicanUK, by Twitch id', function () {
    expect(DuckNumbers::RESERVED)->toBe([1 => '73327367', 2 => '86998768']);

    $jasper = mintViewer('73327367');
    $tican = mintViewer('86998768');
    $anyone = mintViewer();

    expect(DuckNumbers::availableFor(1, $jasper))->toBeTrue()
        ->and(DuckNumbers::availableFor(1, $tican))->toBeFalse()
        ->and(DuckNumbers::availableFor(1, $anyone))->toBeFalse()
        ->and(DuckNumbers::availableFor(1))->toBeFalse()
        ->and(DuckNumbers::availableFor(2, $tican))->toBeTrue()
        ->and(DuckNumbers::availableFor(2, $jasper))->toBeFalse();
});

it('never mints a retired number again', function () {
    $number = freeNumber();
    $design = mintDesign(mintViewer());
    $design->markMinted($number);

    expect(DuckNumbers::availableFor($number))->toBeFalse();

    // The duck goes, its number stays retired.
    $design->delete();
    expect(DuckDesign::where('number', $number)->exists())->toBeFalse()
        ->and(DuckNumbers::availableFor($number, mintViewer()))->toBeFalse();
});

it('locks a design once minted, and nothing else about it ever changes', function () {
    $design = mintDesign(mintViewer());
    $design->markMinted(freeNumber());

    expect(fn () => $design->markMinted(freeNumber()))->toThrow(LogicException::class)
        ->and(fn () => $design->fresh()->forceFill(['design' => ['preset' => 'pekin']])->save())->toThrow(LogicException::class);
});

it('answers the public check with available or not, and nothing more', function () {
    $free = freeNumber();

    $this->getJson(route('ducks.numbers.check', $free))->assertOk()->assertExactJson(['available' => true]);
    $this->getJson(route('ducks.numbers.check', 1488))->assertOk()->assertExactJson(['available' => false]);
    $this->getJson(route('ducks.numbers.check', 1))->assertOk()->assertExactJson(['available' => false]);
});

it('counts picks on the server: unavailable is free, passing costs one, the last pass draws a number', function () {
    $viewer = mintViewer();
    [$a, $b, $c, $d] = [freeNumber(), freeNumber(), freeNumber(), freeNumber()];

    expect(fn () => PendingMints::pick($viewer, 1488))->toThrow(ValidationException::class);
    expect(PendingMints::picks($viewer)['picks_left'])->toBe(3);

    expect(PendingMints::pick($viewer, $a))->toBe(['number' => $a, 'random' => false, 'picks_left' => 3])
        ->and(PendingMints::pick($viewer, $a)['picks_left'])->toBe(3)
        ->and(PendingMints::pick($viewer, $b))->toBe(['number' => $b, 'random' => false, 'picks_left' => 2]);

    // Across a reload: the count lives on the server, not in the page.
    $this->actingAs($viewer->fresh())->get(route('ducks.designer'))
        ->assertInertia(fn ($page) => $page->where('mint.picks.picks_left', 2)->where('mint.picks.number', $b));

    expect(PendingMints::pick($viewer, $c)['picks_left'])->toBe(1);

    $drawn = PendingMints::pick($viewer, $d);
    expect($drawn['random'])->toBeTrue()
        ->and($drawn['picks_left'])->toBe(0)
        ->and($drawn['number'])->not->toBe($d)
        ->and(fn () => PendingMints::pick($viewer, freeNumber()))->toThrow(ValidationException::class);
});

it('holds the number for an hour, then lets it go and keeps the design', function () {
    $viewer = mintViewer();
    $design = mintDesign($viewer);
    $number = freeNumber();
    PendingMints::pick($viewer, $number);

    $this->actingAs($viewer)->post(route('ducks.mint.store'), ['id' => $design->public_id])->assertSessionHasNoErrors();

    $held = PendingMints::openFor($viewer);
    expect($held['number'])->toBe($number)
        ->and($held['design_id'])->toBe($design->public_id)
        ->and((int) round(now()->diffInMinutes($held['expires_at'])))->toBe(60)
        ->and(DuckNumbers::availableFor($number, mintViewer()))->toBeFalse()
        ->and(DuckNumbers::availableFor($number, $viewer))->toBeTrue()
        ->and(PendingMints::picks($viewer)['picks_left'])->toBe(3);

    $this->travel(61)->minutes();

    expect(PendingMints::openFor($viewer))->toBeNull()
        ->and(DuckNumbers::availableFor($number, mintViewer()))->toBeTrue()
        ->and($design->fresh())->not->toBeNull()
        ->and($design->fresh()->number)->toBeNull();

    // Someone else can now hold it.
    $other = mintViewer();
    PendingMints::pick($other, $number);
    expect(PendingMints::open($other, mintDesign($other))['number'])->toBe($number);
});

it('keeps one pending mint per viewer: a new one replaces it and frees its number', function () {
    $viewer = mintViewer();
    [$first, $second] = [freeNumber(), freeNumber()];

    PendingMints::pick($viewer, $first);
    PendingMints::open($viewer, mintDesign($viewer));
    PendingMints::pick($viewer, $second);
    PendingMints::open($viewer, mintDesign($viewer));

    expect(PendingMints::openFor($viewer)['number'])->toBe($second)
        ->and(DB::table('pending_mints')->where('user_id', $viewer->id)->whereNull('closed_at')->count())->toBe(1)
        ->and(DuckNumbers::availableFor($first, mintViewer()))->toBeTrue();
});

it('draws a number when "Mint it" comes with none picked', function () {
    $viewer = mintViewer();

    $held = PendingMints::open($viewer, mintDesign($viewer));

    expect($held['number'])->toBeGreaterThanOrEqual(DuckNumbers::MIN)->toBeLessThanOrEqual(DuckNumbers::MAX)
        ->and(DuckNumbers::RESERVED)->not->toHaveKey($held['number']);
});

it('refuses a pick someone else holds, and a picked number taken in the meantime', function () {
    $holder = mintViewer();
    $viewer = mintViewer();
    $number = freeNumber();
    $later = freeNumber();

    PendingMints::pick($holder, $number);
    PendingMints::open($holder, mintDesign($holder));
    expect(fn () => PendingMints::pick($viewer, $number))->toThrow(ValidationException::class);

    PendingMints::pick($viewer, $later);
    $other = mintViewer();
    PendingMints::pick($other, $later);
    PendingMints::open($other, mintDesign($other));

    expect(fn () => PendingMints::open($viewer, mintDesign($viewer)))->toThrow(ValidationException::class)
        ->and(PendingMints::picks($viewer)['number'])->toBeNull()
        ->and(PendingMints::picks($viewer)['picks_left'])->toBe(3);
});

it('limits how many pending mints a viewer opens in a day', function () {
    $viewer = mintViewer();
    $design = mintDesign($viewer);

    foreach (range(1, PendingMints::DAILY_LIMIT) as $ignored) {
        PendingMints::open($viewer, $design);
    }

    expect(PendingMints::leftToday($viewer))->toBe(0)
        ->and(fn () => PendingMints::open($viewer, $design))->toThrow(ValidationException::class);

    $this->travel(25)->hours();
    expect(PendingMints::leftToday($viewer))->toBe(PendingMints::DAILY_LIMIT);
});

it('only lets a viewer mint their own, unminted design', function () {
    $viewer = mintViewer();
    $someoneElses = mintDesign(mintViewer());
    $minted = mintDesign($viewer);
    $minted->markMinted(freeNumber());

    $this->actingAs($viewer)->post(route('ducks.mint.store'), ['id' => $someoneElses->public_id])->assertNotFound();
    $this->actingAs($viewer)->post(route('ducks.mint.store'), ['id' => $minted->public_id])->assertSessionHasErrors('design');
    expect(PendingMints::openFor($viewer))->toBeNull();
});
