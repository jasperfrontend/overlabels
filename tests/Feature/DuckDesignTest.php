<?php

use App\Models\DuckDesign;
use App\Models\User;
use App\Services\Ducks\DuckDesignRules;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/*
 * Duck Designer D1 (2026-11-30): a viewer's duck is a design, colours and
 * switches only. DuckDesignRules is the server half of DuckDesign in
 * duckSprites.ts; the first tests hold the two to each other.
 */

function duckSpritesSource(): string
{
    return (string) file_get_contents(base_path('resources/js/ducks/duckSprites.ts'));
}

/** The Mallard as a valid design. */
function mallardDesign(array $overrides = []): array
{
    return [
        'H' => '#1f6a3a', 'K' => '#1f5a30', 'N' => '#ffffff', 'R' => '#6a3a24', 'F' => '#c8c8c4',
        'W' => '#8a8478', 'S' => '#3a5fd0', 'T' => '#1d1d1d', 'B' => '#e8c83a', 'preset' => 'mallard',
        ...$overrides,
    ];
}

test('the presets are the species keys of duckSprites.ts, in order', function () {
    preg_match_all("/^    key: '([a-z_]+)',/m", duckSpritesSource(), $m);

    expect($m[1])->toBe(DuckDesignRules::PRESETS)->toHaveCount(27);
});

test('the patches are the PATCH shapes of duckSprites.ts, in order', function () {
    preg_match('/const PATCH = \{(.*?)\n\};/s', duckSpritesSource(), $block);
    preg_match_all('/^  (\w+): \(x/m', $block[1], $m);

    expect($m[1])->toBe(DuckDesignRules::PATCHES);
});

test('the crests, tails and flags are the switches DuckDesign declares', function () {
    preg_match('/export interface DuckDesign \{(.*?)\n\}/s', duckSpritesSource(), $block);
    $body = $block[1];
    preg_match("/crest\?: ([^;]+);/", $body, $crest);
    preg_match("/tail\?: ([^;]+);/", $body, $tail);
    preg_match_all('/^  (\w+)\?: boolean;/m', $body, $flags);
    preg_match_all('/^  ([A-Z])\??: string;/m', $body, $colours);

    expect(str_replace(["'", ' '], '', explode('|', $crest[1])))->toBe(DuckDesignRules::CRESTS)
        ->and(str_replace(["'", ' '], '', explode('|', $tail[1])))->toBe(DuckDesignRules::TAILS)
        ->and($flags[1])->toBe(DuckDesignRules::FLAGS)
        ->and($colours[1])->toEqualCanonicalizing([...DuckDesignRules::REQUIRED_COLOURS, ...DuckDesignRules::OPTIONAL_COLOURS]);
});

test('a preset recoloured, with switches, is a valid design', function () {
    expect(DuckDesignRules::problems(mallardDesign()))->toBe([])
        ->and(DuckDesignRules::problems(mallardDesign([
            'H' => '#AA00ff', 'P' => '#ffffff', 'E' => '#000000',
            'patch' => 'hood', 'crest' => 'big', 'tail' => 'long', 'sail' => true, 'big' => false,
        ])))->toBe([]);

    $withoutPreset = mallardDesign();
    unset($withoutPreset['preset']);
    expect(DuckDesignRules::problems($withoutPreset))->toBe([]);
});

test('a design can never carry pixels, an outline or text', function () {
    foreach ([
        ['marks' => [[10, 10, '#000000']]],
        ['out' => '#ff0000'],
        ['name' => 'My duck'],
        ['pixels' => []],
    ] as $extra) {
        expect(DuckDesignRules::problems(mallardDesign($extra)))->not->toBe([], json_encode($extra));
    }
});

test('it refuses a bad colour, a missing colour and unknown switches', function () {
    $missing = mallardDesign();
    unset($missing['B']);

    foreach ([
        mallardDesign(['H' => 'red']),
        mallardDesign(['H' => '#12345']),
        mallardDesign(['H' => 'url(x)']),
        mallardDesign(['E' => 42]),
        $missing,
        mallardDesign(['patch' => 'swastika']),
        mallardDesign(['crest' => 'huge']),
        mallardDesign(['tail' => 'fan']),
        mallardDesign(['sail' => 'yes']),
        mallardDesign(['preset' => 'goose']),
    ] as $design) {
        expect(DuckDesignRules::problems($design))->not->toBe([], json_encode($design));
    }
});

test('a saved design gets a short random public id', function () {
    $a = DuckDesign::factory()->create();
    $b = DuckDesign::factory()->create();

    expect($a->public_id)->toMatch('/^['.DuckDesign::PUBLIC_ID_ALPHABET.']{10}$/')
        ->and($a->public_id)->not->toBe($b->public_id)
        // jsonb stores an object with its keys reordered: same design, other order.
        ->and($a->fresh()->design)->toEqualCanonicalizing($a->design);
});

/*
 * A public id is shown to people in a share link (/ducks?duck=<id>), so it
 * must never spell anything (Jasper, 2026-12-03).
 */
test('the id alphabet has no vowels and no digit that reads as one', function () {
    expect(DuckDesign::PUBLIC_ID_ALPHABET)->not->toMatch('/[aeiouy013457]/')
        ->and(strlen(DuckDesign::PUBLIC_ID_ALPHABET) ** DuckDesign::PUBLIC_ID_LENGTH)->toBeGreaterThan(10 ** 13);
});

test('an id holding a blocked string anywhere is not clean', function () {
    foreach (DuckDesign::PUBLIC_ID_BLOCKLIST as $word) {
        expect(DuckDesign::isCleanPublicId($word))->toBeFalse($word)
            ->and(DuckDesign::isCleanPublicId('bb'.$word.'bb'))->toBeFalse($word)
            ->and(DuckDesign::isCleanPublicId(substr('bbbbbbbbbb'.$word, -10)))->toBeFalse($word);
    }

    expect(DuckDesign::isCleanPublicId('bcdfghjkmn'))->toBeTrue();
});

test('the blocklist holds the strings Jasper named', function () {
    expect(DuckDesign::PUBLIC_ID_BLOCKLIST)->toContain('wtf', 'kkr', 'lul', 'kut', 'hoe', '666', '667', 'ngr');
});

test('a saved design never gets a blocked id', function () {
    DuckDesign::factory()->count(200)->create();

    foreach (DuckDesign::pluck('public_id') as $id) {
        expect($id)->toMatch('/^['.DuckDesign::PUBLIC_ID_ALPHABET.']{10}$/')
            ->and(DuckDesign::isCleanPublicId($id))->toBeTrue($id);
    }
});

test('a design is immutable: updating it throws', function () {
    $design = DuckDesign::factory()->create();

    expect(fn () => $design->update(['design' => mallardDesign(['H' => '#000000'])]))
        ->toThrow(LogicException::class);
    expect($design->fresh()->design['H'])->toBe('#1f6a3a');
});

test('designs go with their owner', function () {
    $user = User::factory()->create();
    DuckDesign::factory()->count(2)->create(['user_id' => $user->id]);

    $user->forceDelete();

    expect(DuckDesign::count())->toBe(0);
});
