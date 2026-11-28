<?php

namespace App\Services\Ducks;

/**
 * How a Duck'n Quack pop flies and what it hits. Pure functions, so every rule
 * is unit-testable and lives in exactly one place; retuning is a constant here,
 * never a rebuild (the TowerPhysics arrangement).
 *
 * Only the server runs this. It decides a pop the moment it happens: the angle,
 * where and when the ball lands, and who (if anyone) it hits. Every pond then
 * draws exactly that from the duck.updated event, so there is no TypeScript twin
 * to keep in step; where ducks ARE comes from DuckMotion, which has one.
 *
 * Angles are whole degrees from 0 (straight up) to 90 (straight forward):
 *  - 0 lands on the popping duck's own head, whatever happens meanwhile.
 *  - 90 flies flat and hits the nearest duck on that side, or sails off screen.
 *  - In between is a lob: distance follows sin(2a), so 45 flies farthest and 30
 *    and 60 land on the same spot; flight time follows cos(a), so a high lob
 *    hangs longer. Whatever stands within HIT_RADIUS of the landing spot when
 *    it lands is hit; nothing there is a miss and a splat.
 * Distances are DuckMotion track units, times are Unix seconds.
 */
final class DuckPhysics
{
    /** How far the farthest lob (45 degrees) flies. */
    public const float MAX_RANGE = 400.0;

    /** A straight-up pop's time in the air; lower lobs take cos(angle) of it. */
    public const float MAX_FLIGHT = 1.6;

    /** No lob is quicker than this, so even a near-flat one is seen to fly. */
    public const float MIN_FLIGHT = 0.5;

    /** A flat (90 degree) pop's speed. */
    public const float FLAT_SPEED = 900.0;

    /**
     * How close to the landing spot a duck must be to be hit: about half a duck,
     * which is 96 px of a 1920 px pond at the default scale.
     */
    public const float HIT_RADIUS = 27.0;

    public static function range(int $angle): float
    {
        return self::MAX_RANGE * sin(deg2rad(2 * $angle));
    }

    public static function flightTime(int $angle): float
    {
        return max(self::MIN_FLIGHT, self::MAX_FLIGHT * cos(deg2rad($angle)));
    }

    /**
     * SaveFellowDucks(): the side a pop with no direction goes to. Ducks do not
     * want to pop each other, so pick the side with no duck between the popper
     * and that edge; both clear or both occupied is a coin flip.
     *
     * @param  list<float>  $othersX  every other duck still in play, track x at the moment of the pop
     * @param  callable(): int  $coin  returns 0 or 1
     */
    public static function peacefulSide(float $popperX, array $othersX, callable $coin): int
    {
        $leftClear = true;
        $rightClear = true;
        foreach ($othersX as $x) {
            if ($x < $popperX) {
                $leftClear = false;
            } elseif ($x > $popperX) {
                $rightClear = false;
            }
        }

        if ($leftClear !== $rightClear) {
            return $leftClear ? -1 : 1;
        }

        return $coin() === 1 ? 1 : -1;
    }

    /**
     * Decide one pop.
     *
     * @param  array{id: int, x: float}  $popper  the popper's id and track x at the moment of the pop
     * @param  int  $side  -1 left, 1 right
     * @param  int  $angle  whole degrees, 0 to 90
     * @param  float  $poppedAt  Unix seconds
     * @param  callable(float): list<array{id: int, x: float}>  $targetsAt  every duck that can be hit, with its track x at the given moment (the popper excluded)
     * @param  bool  $popperCanBeHit  false when the popper is already doomed by an earlier ball
     * @return array{angle: int, side: int, poppedAt: float, landsAt: float, fromX: float, landX: float, hitId: int|null}
     */
    public static function resolve(array $popper, int $side, int $angle, float $poppedAt, callable $targetsAt, bool $popperCanBeHit = true): array
    {
        $angle = max(0, min(90, $angle));
        $side = $side < 0 ? -1 : 1;
        $fromX = $popper['x'];

        if ($angle === 0) {
            $landsAt = $poppedAt + self::MAX_FLIGHT;

            return [
                'angle' => 0, 'side' => $side, 'poppedAt' => $poppedAt, 'landsAt' => $landsAt,
                'fromX' => $fromX, 'landX' => $fromX, 'hitId' => $popperCanBeHit ? $popper['id'] : null,
            ];
        }

        if ($angle === 90) {
            // The nearest duck on that side at the moment of the pop takes it.
            $nearest = null;
            foreach ($targetsAt($poppedAt) as $t) {
                $gap = ($t['x'] - $fromX) * $side;
                if ($gap > 0 && ($nearest === null || $gap < $nearest['gap'])) {
                    $nearest = ['id' => $t['id'], 'gap' => $gap, 'x' => $t['x']];
                }
            }
            if ($nearest === null) {
                // Off the edge it goes.
                $edge = $side > 0 ? DuckMotion::TRACK_LENGTH + self::HIT_RADIUS * 2 : -self::HIT_RADIUS * 2;

                return [
                    'angle' => 90, 'side' => $side, 'poppedAt' => $poppedAt,
                    'landsAt' => $poppedAt + abs($edge - $fromX) / self::FLAT_SPEED,
                    'fromX' => $fromX, 'landX' => $edge, 'hitId' => null,
                ];
            }

            return [
                'angle' => 90, 'side' => $side, 'poppedAt' => $poppedAt,
                'landsAt' => $poppedAt + $nearest['gap'] / self::FLAT_SPEED,
                'fromX' => $fromX, 'landX' => $nearest['x'], 'hitId' => $nearest['id'],
            ];
        }

        $landX = $fromX + $side * self::range($angle);
        $landsAt = $poppedAt + self::flightTime($angle);

        $hit = null;
        if ($landX >= 0.0 && $landX <= DuckMotion::TRACK_LENGTH) {
            foreach ($targetsAt($landsAt) as $t) {
                $gap = abs($t['x'] - $landX);
                if ($gap <= self::HIT_RADIUS && ($hit === null || $gap < $hit['gap'])) {
                    $hit = ['id' => $t['id'], 'gap' => $gap];
                }
            }
        }

        return [
            'angle' => $angle, 'side' => $side, 'poppedAt' => $poppedAt, 'landsAt' => $landsAt,
            'fromX' => $fromX, 'landX' => $landX, 'hitId' => $hit['id'] ?? null,
        ];
    }
}
