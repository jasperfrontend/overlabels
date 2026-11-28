<?php

use App\Services\Ducks\DuckMotion;
use App\Services\Ducks\DuckPhysics;

/** A fixed pond: targets at fixed track positions whatever the moment asked about. */
function standingDucks(array $positions): callable
{
    return fn (float $at) => array_map(fn ($id, $x) => ['id' => $id, 'x' => (float) $x], array_keys($positions), $positions);
}

test('45 degrees flies farthest, and 30 and 60 land on the same spot', function () {
    expect(DuckPhysics::range(45))->toEqualWithDelta(DuckPhysics::MAX_RANGE, 1e-9)
        ->and(DuckPhysics::range(30))->toEqualWithDelta(DuckPhysics::range(60), 1e-9)
        ->and(DuckPhysics::range(10))->toBeLessThan(DuckPhysics::range(30))
        ->and(DuckPhysics::range(80))->toBeLessThan(DuckPhysics::range(60));
});

test('a high lob hangs longer than a low one, and none is quicker than the floor', function () {
    expect(DuckPhysics::flightTime(10))->toBeGreaterThan(DuckPhysics::flightTime(60))
        ->and(DuckPhysics::flightTime(89))->toBe(DuckPhysics::MIN_FLIGHT);
});

test('0 degrees lands on the popper itself', function () {
    $r = DuckPhysics::resolve(['id' => 1, 'x' => 500.0], 1, 0, 100.0, standingDucks([2 => 520]));

    expect($r['hitId'])->toBe(1)
        ->and($r['landX'])->toBe(500.0)
        ->and($r['landsAt'])->toBe(100.0 + DuckPhysics::MAX_FLIGHT);
});

test('0 degrees on a popper already doomed by an earlier ball is a miss', function () {
    $r = DuckPhysics::resolve(['id' => 1, 'x' => 500.0], 1, 0, 100.0, standingDucks([]), popperCanBeHit: false);

    expect($r['hitId'])->toBeNull();
});

test('90 degrees hits the nearest duck on that side, not the far one, not the other side', function () {
    $ducks = standingDucks([2 => 700, 3 => 600, 4 => 450]);
    $r = DuckPhysics::resolve(['id' => 1, 'x' => 500.0], 1, 90, 100.0, $ducks);

    expect($r['hitId'])->toBe(3)
        ->and($r['landsAt'])->toEqualWithDelta(100.0 + 100.0 / DuckPhysics::FLAT_SPEED, 1e-9);
});

test('90 degrees with nobody on that side sails off screen', function () {
    $r = DuckPhysics::resolve(['id' => 1, 'x' => 500.0], -1, 90, 100.0, standingDucks([2 => 700]));

    expect($r['hitId'])->toBeNull()
        ->and($r['landX'])->toBeLessThan(0.0);
});

test('a lob hits the duck standing where it lands, measured when it lands', function () {
    $landX = 500.0 + DuckPhysics::range(45);
    $r = DuckPhysics::resolve(['id' => 1, 'x' => 500.0], 1, 45, 100.0, standingDucks([2 => $landX + 10, 3 => 520]));

    expect($r['hitId'])->toBe(2)
        ->and($r['landX'])->toEqualWithDelta($landX, 1e-9);
});

test('a lob asks where the ducks are at the landing moment, not at the pop', function () {
    // The duck is right under the landing spot at pop time, but waddles away before the ball comes down.
    $landX = 500.0 + DuckPhysics::range(45);
    $landsAt = 100.0 + DuckPhysics::flightTime(45);
    $moving = fn (float $at) => [['id' => 2, 'x' => $at >= $landsAt ? $landX + 200 : $landX]];

    expect(DuckPhysics::resolve(['id' => 1, 'x' => 500.0], 1, 45, 100.0, $moving)['hitId'])->toBeNull();
});

test('a lob with nobody near the landing spot is a miss', function () {
    $r = DuckPhysics::resolve(['id' => 1, 'x' => 500.0], -1, 45, 100.0, standingDucks([2 => 900]));

    expect($r['hitId'])->toBeNull();
});

test('a lob that lands off the track hits nobody, even a duck at the edge', function () {
    $r = DuckPhysics::resolve(['id' => 1, 'x' => 900.0], 1, 45, 100.0, standingDucks([2 => DuckMotion::TRACK_LENGTH]));

    expect($r['landX'])->toBeGreaterThan(DuckMotion::TRACK_LENGTH)
        ->and($r['hitId'])->toBeNull();
});

test('two ducks near the landing spot: the closer one is hit', function () {
    $landX = 500.0 + DuckPhysics::range(30);
    $r = DuckPhysics::resolve(['id' => 1, 'x' => 500.0], 1, 30, 100.0, standingDucks([2 => $landX + 20, 3 => $landX - 5]));

    expect($r['hitId'])->toBe(3);
});

test('SaveFellowDucks picks the side with nobody between the popper and the edge', function () {
    $never = fn () => throw new RuntimeException('no coin flip expected');

    expect(DuckPhysics::peacefulSide(500.0, [700.0, 800.0], $never))->toBe(-1)
        ->and(DuckPhysics::peacefulSide(500.0, [100.0], $never))->toBe(1);
});

test('SaveFellowDucks flips a coin when both sides are clear or both are occupied', function () {
    expect(DuckPhysics::peacefulSide(500.0, [], fn () => 1))->toBe(1)
        ->and(DuckPhysics::peacefulSide(500.0, [], fn () => 0))->toBe(-1)
        ->and(DuckPhysics::peacefulSide(500.0, [100.0, 900.0], fn () => 0))->toBe(-1);
});
