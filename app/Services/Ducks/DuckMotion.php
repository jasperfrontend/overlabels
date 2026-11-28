<?php

namespace App\Services\Ducks;

/**
 * Where a Duck'n Quack duck is at any moment, and which way it faces.
 *
 * A duck's position is never stored or sent: it is a formula of the numbers
 * it was given when it joined (where it started, how fast it waddles, which
 * way it set off, when it joined). The server uses this to referee a lob
 * ("where is every duck when the ball lands?") and every pond on screen
 * draws the same path from the same numbers with duckMotion.ts. The two
 * MUST agree, so both are pinned by one shared fixture file,
 * resources/js/ducks/duckMotion.fixtures.json, read by DuckMotionTest (Pest)
 * and duckMotion.test.ts (Vitest). Change the formula in one language and
 * the other suite goes red.
 *
 * Positions are in pond units along a track from 0 to TRACK_LENGTH, not in
 * pixels, so a lower third and a full screen agree. The renderer maps the
 * track onto whatever width it draws. A duck waddles at a constant speed and
 * turns around at either end: the position is a triangle wave of the
 * distance travelled.
 *
 * Times are Unix seconds (floats). Before it joined, a duck sits at its
 * starting point. Pure functions, no state.
 *
 * Swimming off: from `leavesAt` (its leave timer ran out) a duck stops
 * bouncing and keeps swimming the way it faced at that moment, straight off
 * the screen. A duck that had just turned around therefore swims all the way
 * across first. x then runs past 0 or TRACK_LENGTH; the duck is out of play
 * from `leavesAt` on.
 */
final class DuckMotion
{
    /** Length of the track a duck waddles along, in pond units. */
    public const float TRACK_LENGTH = 1000.0;

    /**
     * @param  float  $startX  where the duck joined, 0 to TRACK_LENGTH
     * @param  float  $speed  pond units per second, positive
     * @param  int  $direction  1 = set off to the right, -1 = to the left
     * @param  float  $spawnedAt  Unix seconds it joined
     * @param  float  $at  Unix seconds to ask about
     * @param  float|null  $leavesAt  Unix seconds its leave timer runs out; null = never
     * @return array{x: float, facing: int} facing is 1 (right) or -1 (left)
     */
    public static function at(float $startX, float $speed, int $direction, float $spawnedAt, float $at, float $trackLength = self::TRACK_LENGTH, ?float $leavesAt = null): array
    {
        if ($leavesAt !== null && $at > $leavesAt) {
            $there = self::at($startX, $speed, $direction, $spawnedAt, $leavesAt, $trackLength);

            return [
                'x' => $there['x'] + $there['facing'] * $speed * ($at - $leavesAt),
                'facing' => $there['facing'],
            ];
        }

        $elapsed = max(0.0, $at - $spawnedAt);

        // Unfold the bounces: walk a straight line, then fold it back into
        // the track. One lap there and back is twice the track length.
        $unfolded = $startX + $direction * $speed * $elapsed;
        $lap = 2.0 * $trackLength;
        $p = fmod(fmod($unfolded, $lap) + $lap, $lap);

        // First half of the lap = heading right along the track, second half
        // = heading back. At exactly the far end it has just turned around.
        $outbound = $p < $trackLength;

        return [
            'x' => $outbound ? $p : $lap - $p,
            'facing' => $direction * ($outbound ? 1 : -1),
        ];
    }
}
