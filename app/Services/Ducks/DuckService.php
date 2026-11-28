<?php

namespace App\Services\Ducks;

use App\Events\DuckPondUpdated;
use App\Models\Duck;
use App\Models\User;
use Random\Randomizer;

/**
 * The referee of a channel's Duck'n Quack pond, and the ONLY writer of the
 * ducks table (DuckServiceTest pins that structurally). Every pond on screen
 * is a consumer: it loads the pond from the render payload and applies the
 * deltas this service broadcasts. Nothing on screen ever decides anything.
 */
final class DuckService
{
    /** How many duck species the sprite sheet has (the duck sprites artifact). */
    public const int SPECIES_COUNT = 27;

    /** A duck's waddle speed, in DuckMotion pond units per second. */
    public const float MIN_SPEED = 25.0;

    public const float MAX_SPEED = 55.0;

    public function __construct(private readonly Randomizer $random = new Randomizer) {}

    /**
     * Put a chatter's duck in the pond. One duck per chatter: joining again
     * returns the duck already there, untouched, so a repeated `!duck` never
     * moves a duck or changes its species.
     */
    public function join(User $streamer, string $login, string $displayName, ?string $twitchId = null): Duck
    {
        $login = strtolower($login);

        $existing = Duck::where('user_id', $streamer->id)->where('chatter_login', $login)->first();
        if ($existing) {
            return $existing;
        }

        // Every motion input is rounded BEFORE it is stored. The database
        // hands a double back with fewer digits than PHP made it with
        // (517.6376493384926 returned as 517.63764933849), so an unrounded
        // value would differ between the model just created and the row
        // every pond and the referee later read. Six decimals of a pond unit
        // and a millisecond of time are far below anything visible.
        $duck = Duck::create([
            'user_id' => $streamer->id,
            'chatter_twitch_id' => $twitchId,
            'chatter_login' => $login,
            'chatter_display_name' => $displayName,
            'species' => $this->random->getInt(0, self::SPECIES_COUNT - 1),
            'start_x' => round($this->random->getFloat(0, DuckMotion::TRACK_LENGTH), 6),
            'speed' => round($this->random->getFloat(self::MIN_SPEED, self::MAX_SPEED), 6),
            'direction' => $this->random->getInt(0, 1) === 1 ? 1 : -1,
            'spawned_at' => round(microtime(true), 3),
        ]);

        DuckPondUpdated::dispatch((string) $streamer->twitch_id, $duck->toPond());

        return $duck;
    }

    /**
     * The pond as every consumer receives it: the server's clock, so a pond
     * can correct for its own, and every duck's motion inputs.
     *
     * @return array{server_now: float, ducks: list<array<string, mixed>>}
     */
    public function pond(User $streamer): array
    {
        return [
            'server_now' => microtime(true),
            'ducks' => Duck::where('user_id', $streamer->id)
                ->orderBy('id')
                ->get()
                ->map(fn (Duck $duck) => $duck->toPond())
                ->values()
                ->all(),
        ];
    }
}
