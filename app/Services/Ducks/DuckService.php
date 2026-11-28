<?php

namespace App\Services\Ducks;

use App\Events\DuckPondUpdated;
use App\Models\Duck;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Random\Randomizer;

/**
 * The referee of a channel's Duck'n Quack pond, and the ONLY writer of the
 * ducks table (DuckPondTest pins that structurally). Every pond on screen is a
 * consumer: it loads the pond from the render payload and applies the deltas
 * this service broadcasts. Nothing on screen ever decides anything.
 */
final class DuckService
{
    /** How many duck species the sprite sheet has (duckSprites.ts). */
    public const int SPECIES_COUNT = 27;

    /** A duck's waddle speed, in DuckMotion pond units per second. */
    public const float MIN_SPEED = 25.0;

    public const float MAX_SPEED = 55.0;

    /** How long after its hit a duck stays in the render payload (it sinks on screen meanwhile). */
    public const float GONE_AFTER = 10.0;

    public function __construct(private readonly Randomizer $random = new Randomizer) {}

    /**
     * Put a chatter's duck in the pond. One duck per chatter: joining again
     * returns the duck already there, untouched, so a repeated `!duck` never
     * moves a duck or changes its species.
     *
     * @param  int  $pops  starting pops; everyone gets at least 1 (milestone M7 brings tiers and VIP)
     */
    public function join(User $streamer, string $login, string $displayName, ?string $twitchId = null, int $pops = 1): Duck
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
            'spawned_at' => self::now(),
            'pops' => max(1, $pops),
        ]);

        DuckPondUpdated::dispatch((string) $streamer->twitch_id, [$duck->toPond()]);

        return $duck;
    }

    /**
     * A chatter's duck pops one ball. Decided here, completely, the moment it
     * happens: the angle, where and when it lands, who it hits (DuckPhysics).
     * Every pond then draws exactly that.
     *
     * No duck yet: one joins first, then pops. A duck that is already gone, or
     * has an empty magazine, does nothing and nothing is broadcast: repeated
     * commands are ignored silently.
     *
     * The pond's rows are locked while deciding, so two pops arriving at once
     * cannot both claim the same duck or spend the same pop.
     *
     * @param  int|null  $side  -1 left, 1 right, null = SaveFellowDucks picks
     * @param  int|null  $angle  tests and scaffolding only; real pops roll 0 to 90
     * @return array<string, mixed>|null the pop as broadcast, or null when nothing happened
     */
    public function pop(User $streamer, string $login, string $displayName, ?int $side = null, ?int $angle = null): ?array
    {
        $login = strtolower($login);

        if (! Duck::where('user_id', $streamer->id)->where('chatter_login', $login)->exists()) {
            $this->join($streamer, $login, $displayName);
        }

        return DB::transaction(function () use ($streamer, $login, $side, $angle) {
            /** @var Collection<int, Duck> $ducks */
            $ducks = Duck::where('user_id', $streamer->id)->orderBy('id')->lockForUpdate()->get();
            $popper = $ducks->firstWhere('chatter_login', $login);
            $now = self::now();

            if (! $popper || $popper->pops < 1 || ($popper->hit_at !== null && $popper->hit_at <= $now)) {
                return null;
            }

            // Ducks a ball can still land on: in play, never already claimed
            // by an earlier ball (the first ball decided wins).
            $targets = $ducks->filter(fn (Duck $d) => $d->id !== $popper->id && $d->hit_at === null)->values();
            $popperX = $popper->xAt($now);

            $side ??= DuckPhysics::peacefulSide(
                $popperX,
                $targets->map(fn (Duck $d) => $d->xAt($now))->all(),
                fn () => $this->random->getInt(0, 1),
            );

            $result = DuckPhysics::resolve(
                ['id' => $popper->id, 'x' => $popperX],
                $side,
                $angle ?? $this->random->getInt(0, 90),
                $now,
                fn (float $at) => $targets->map(fn (Duck $d) => ['id' => $d->id, 'x' => $d->xAt($at)])->all(),
                popperCanBeHit: $popper->hit_at === null,
            );
            $result['landsAt'] = round($result['landsAt'], 3);
            $result['byId'] = $popper->id;

            $popper->pops -= 1;
            $popper->save();
            $changed = [$popper->id => $popper];

            if ($result['hitId'] !== null) {
                $target = $ducks->firstWhere('id', $result['hitId']);
                $target->hit_at = $result['landsAt'];
                $target->save();
                $changed[$target->id] = $target;
            }

            DuckPondUpdated::dispatch(
                (string) $streamer->twitch_id,
                array_values(array_map(fn (Duck $d) => $d->toPond(), $changed)),
                $result,
            );

            return $result;
        });
    }

    /**
     * The pond as every consumer receives it: the server's clock, so a pond
     * can correct for its own, and every duck still in play or still sinking.
     *
     * @return array{server_now: float, ducks: list<array<string, mixed>>}
     */
    public function pond(User $streamer): array
    {
        $now = microtime(true);

        return [
            'server_now' => $now,
            'ducks' => Duck::where('user_id', $streamer->id)
                ->where(fn ($q) => $q->whereNull('hit_at')->orWhere('hit_at', '>', $now - self::GONE_AFTER))
                ->orderBy('id')
                ->get()
                ->map(fn (Duck $duck) => $duck->toPond())
                ->values()
                ->all(),
        ];
    }

    /** Unix seconds to the millisecond: every stored time goes through this (see join()). */
    private static function now(): float
    {
        return round(microtime(true), 3);
    }
}
