<?php

use App\Services\Ducks\DuckMotion;

/**
 * The same fixture file pins duckMotion.ts in duckMotion.test.ts (Vitest). A
 * case that fails here and passes there means the server and the ponds
 * disagree on where a duck is, so the referee would call hits nobody sees.
 */
function duckMotionFixtures(): array
{
    // A plain path, not base_path(): Pest builds the dataset before the app boots.
    return json_decode(file_get_contents(dirname(__DIR__, 2).'/resources/js/ducks/duckMotion.fixtures.json'), true, flags: JSON_THROW_ON_ERROR);
}

test('DuckMotion matches the shared fixture', function (array $case) {
    $fixtures = duckMotionFixtures();

    $got = DuckMotion::at(
        (float) $case['startX'],
        (float) $case['speed'],
        (int) $case['direction'],
        (float) $case['spawnedAt'],
        (float) $case['at'],
        (float) ($case['trackLength'] ?? DuckMotion::TRACK_LENGTH),
        isset($case['leavesAt']) ? (float) $case['leavesAt'] : null,
    );

    expect(abs($got['x'] - $case['x']))->toBeLessThanOrEqual($fixtures['tolerance'])
        ->and($got['facing'])->toBe($case['facing']);
})->with(fn () => collect(duckMotionFixtures()['cases'])->mapWithKeys(fn (array $c) => [$c['name'] => [$c]])->all());

test('DuckMotion never leaves the track, whatever the speed or time', function () {
    for ($i = 0; $i < 2000; $i++) {
        $x = DuckMotion::at(fmod($i * 37, DuckMotion::TRACK_LENGTH), 5 + ($i % 200), $i % 2 ? 1 : -1, 0.0, $i * 7.31)['x'];

        expect($x)->toBeGreaterThanOrEqual(0.0)->toBeLessThanOrEqual(DuckMotion::TRACK_LENGTH);
    }
});
