<?php

namespace App\Services\Ducks;

use App\Events\DuckPondUpdated;
use App\Jobs\EvaluateDuckPond;
use App\Models\Duck;
use App\Models\DuckPond;
use App\Models\ExternalIntegration;
use App\Models\User;
use Illuminate\Queue\SyncQueue;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Random\Randomizer;

/**
 * The referee of a channel's Duck'n Quack pond, and the ONLY writer of the
 * ducks and duck_ponds tables (DuckPondTest pins that structurally). Every pond
 * on screen is a consumer: it loads the pond from the render payload and
 * applies the deltas this service broadcasts. Nothing on screen decides.
 *
 * The round loop needs nobody at the keyboard (decided 2026-11-28):
 *   resting  - ducks join, waddle and quack; pops do nothing.
 *   starting - at MIN_DUCKS ducks in play and the gate open (DuckPondGate:
 *              live or Test mode, and an OBS pond on screen), a countdown.
 *   live     - pops count. Joining stays open.
 *   champion - one duck left: celebrated for CHAMPION_SECONDS, then the
 *              round's hit and swum-off ducks are cleared and it rests again.
 * The last ducks leaving together means nobody wins: straight back to resting.
 * A round cannot run forever: finite magazines, finite quacks, the leave timer.
 */
final class DuckService
{
    /** How many duck species the sprite sheet has (duckSprites.ts). */
    public const int SPECIES_COUNT = 27;

    /**
     * A duck's waddle speed, in DuckMotion pond units per second: wide on
     * purpose (Jasper, after the first look), so a slow duck dawdles across in
     * over a minute and a fast one zips over in about twelve seconds.
     */
    public const float MIN_SPEED = 15.0;

    public const float MAX_SPEED = 85.0;

    /** How long after it is out (hit or swum off) a duck stays in the pond for its animation. */
    public const float GONE_AFTER = 10.0;

    /** No activity for this long and a duck swims off. Streamer setting later (M9), minimum 10. */
    public const float LEAVE_SECONDS = 30.0;

    public const int QUACKS_PER_ROUND = 3;

    public const float QUACK_COOLDOWN = 5.0;

    public const int MIN_DUCKS = 2;

    public const float COUNTDOWN_SECONDS = 15.0;

    public const float CHAMPION_SECONDS = 10.0;

    /** While ducks wait at a closed gate, look again this often (the stream may go live, OBS may connect). */
    public const float GATE_RECHECK = 10.0;

    /** How early a queued wake-up may run (the database queue keeps whole seconds), plus margin. */
    public const float WAKE_SLACK = 1.5;

    public function __construct(
        private readonly DuckPondGate $gate,
        private readonly Randomizer $random = new Randomizer,
    ) {}

    /**
     * Put a chatter's duck in the pond. One duck per chatter: joining again
     * returns the duck already there, untouched, so a repeated `!duck` never
     * moves a duck or changes its species. A duck that was hit or swam off
     * waits for the round to end; between rounds it can join again, fresh.
     *
     * @param  int  $pops  starting pops; everyone gets at least 1 (milestone M7 brings tiers and VIP)
     */
    public function join(User $streamer, string $login, string $displayName, ?string $twitchId = null, int $pops = 1): Duck
    {
        $login = strtolower($login);
        $now = self::now();

        $existing = Duck::where('user_id', $streamer->id)->where('chatter_login', $login)->first();
        if ($existing) {
            $pond = $this->pondFor($streamer);
            $roundIsOn = in_array($pond->state, [DuckPond::STARTING, DuckPond::LIVE], true);
            if ($existing->inPlayAt($now) || $roundIsOn) {
                return $existing;
            }
            $existing->delete();
            DuckPondUpdated::dispatch((string) $streamer->twitch_id, [], null, null, [$existing->id]);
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
            'spawned_at' => $now,
            'pops' => max(1, $pops),
            'leaves_at' => $now + self::LEAVE_SECONDS,
            'quacks_left' => self::QUACKS_PER_ROUND,
        ]);

        DuckPondUpdated::dispatch((string) $streamer->twitch_id, [$duck->toPond()]);
        $this->evaluate($streamer);

        return $duck;
    }

    /**
     * A chatter's duck pops one ball. Decided here, completely, the moment it
     * happens: the angle, where and when it lands, who it hits (DuckPhysics).
     * Every pond then draws exactly that.
     *
     * No duck yet: one joins first. Pops only count while a round is live; a
     * pop between rounds, from a duck that is out, or from an empty magazine
     * does nothing and nothing is broadcast: repeated commands are ignored
     * silently. A pop is activity, so it pushes the leave timer back.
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

        $result = DB::transaction(function () use ($streamer, $login, $side, $angle) {
            $pond = $this->pondFor($streamer, lock: true);
            /** @var Collection<int, Duck> $ducks */
            $ducks = Duck::where('user_id', $streamer->id)->orderBy('id')->lockForUpdate()->get();
            $popper = $ducks->firstWhere('chatter_login', $login);
            $now = self::now();

            if ($pond->state !== DuckPond::LIVE || ! $popper || $popper->pops < 1 || ! $popper->inPlayAt($now)) {
                return null;
            }

            // Ducks a ball can land on: never already claimed by an earlier
            // ball (the first ball decided wins), still in play when it lands.
            $targets = $ducks->filter(fn (Duck $d) => $d->id !== $popper->id && $d->hit_at === null)->values();
            $popperX = $popper->xAt($now);

            $side ??= DuckPhysics::peacefulSide(
                $popperX,
                $targets->filter(fn (Duck $d) => $d->inPlayAt($now))->map(fn (Duck $d) => $d->xAt($now))->values()->all(),
                fn () => $this->random->getInt(0, 1),
            );

            $result = DuckPhysics::resolve(
                ['id' => $popper->id, 'x' => $popperX],
                $side,
                $angle ?? $this->random->getInt(0, 90),
                $now,
                fn (float $at) => $targets->filter(fn (Duck $d) => $d->inPlayAt($at))->map(fn (Duck $d) => ['id' => $d->id, 'x' => $d->xAt($at)])->values()->all(),
                popperCanBeHit: $popper->hit_at === null,
            );
            $result['landsAt'] = round($result['landsAt'], 3);
            $result['byId'] = $popper->id;

            $popper->pops -= 1;
            $popper->leaves_at = $now + self::LEAVE_SECONDS;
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

        if ($result !== null) {
            $this->evaluate($streamer);
        }

        return $result;
    }

    /**
     * A chatter's duck quacks: QUACK on screen, and the leave timer starts
     * over. QUACKS_PER_ROUND a round, QUACK_COOLDOWN apart; anything else is
     * ignored silently. Works between rounds too.
     *
     * @return bool whether it quacked
     */
    public function quack(User $streamer, string $login): bool
    {
        $login = strtolower($login);

        $duck = DB::transaction(function () use ($streamer, $login) {
            $duck = Duck::where('user_id', $streamer->id)->where('chatter_login', $login)->lockForUpdate()->first();
            $now = self::now();

            if (! $duck || ! $duck->inPlayAt($now) || $duck->quacks_left < 1
                || ($duck->last_quack_at !== null && $now - $duck->last_quack_at < self::QUACK_COOLDOWN)) {
                return null;
            }

            $duck->quacks_left -= 1;
            $duck->last_quack_at = $now;
            $duck->leaves_at = $now + self::LEAVE_SECONDS;
            $duck->save();

            return $duck;
        });

        if (! $duck) {
            return false;
        }

        DuckPondUpdated::dispatch((string) $streamer->twitch_id, [$duck->toPond()]);
        $this->evaluate($streamer);

        return true;
    }

    /**
     * Move the round on as far as the moment allows, then schedule the next
     * moment something is due. Idempotent, and safe to call any time: after
     * every join, pop and quack, and from EvaluateDuckPond.
     */
    public function evaluate(User $streamer): void
    {
        DB::transaction(function () use ($streamer) {
            $pond = $this->pondFor($streamer, lock: true);
            /** @var Collection<int, Duck> $ducks */
            $ducks = Duck::where('user_id', $streamer->id)->orderBy('id')->lockForUpdate()->get();
            $now = self::now();
            $before = $pond->toPond();
            $removed = [];
            $refreshed = [];
            $gateOpen = null;
            $isOpen = function () use (&$gateOpen, $streamer): bool {
                return $gateOpen ??= $this->gate->isOpen($streamer);
            };

            // Each pass may move one step; a step can make the next one due at
            // once (a celebration ending straight into a countdown).
            for ($step = 0; $step < 4; $step++) {
                $inPlay = $ducks->filter(fn (Duck $d) => $d->inPlayAt($now))->values();

                if ($pond->state === DuckPond::RESTING) {
                    // Between rounds, a duck that is out leaves once its animation is done.
                    foreach ($ducks as $d) {
                        if (! $d->inPlayAt($now) && self::outSince($d) + self::GONE_AFTER <= $now) {
                            $removed[] = $d->id;
                            $d->delete();
                        }
                    }
                    $ducks = $ducks->reject(fn (Duck $d) => in_array($d->id, $removed, true))->values();
                    if (! $pond->paused && $inPlay->count() >= self::MIN_DUCKS && $isOpen()) {
                        $pond->state = DuckPond::STARTING;
                        $pond->state_until = $now + self::COUNTDOWN_SECONDS;
                    }
                    break;
                }

                if ($pond->state === DuckPond::STARTING) {
                    if ($inPlay->count() < self::MIN_DUCKS || ! $isOpen()) {
                        $pond->state = DuckPond::RESTING;
                        $pond->state_until = null;

                        continue;
                    }
                    if ($now >= $pond->state_until) {
                        $pond->state = DuckPond::LIVE;
                        $pond->state_until = null;
                        $pond->round += 1;
                    }
                    break;
                }

                if ($pond->state === DuckPond::LIVE) {
                    // A ball on its way decides the round when it lands, not before.
                    if ($inPlay->contains(fn (Duck $d) => $d->hit_at !== null)) {
                        break;
                    }
                    if ($inPlay->count() === 1) {
                        $pond->state = DuckPond::CHAMPION;
                        $pond->state_until = $now + self::CHAMPION_SECONDS;
                        $pond->champion_duck_id = $inPlay->first()->id;
                    } elseif ($inPlay->isEmpty()) {
                        // Nobody wins: the last ducks left together.
                        $pond->state = DuckPond::RESTING;
                        $pond->state_until = null;
                        $this->endRound($ducks, $now, $removed, $refreshed);
                        $ducks = $ducks->reject(fn (Duck $d) => in_array($d->id, $removed, true))->values();

                        continue;
                    }
                    break;
                }

                if ($pond->state === DuckPond::CHAMPION) {
                    if ($now < $pond->state_until) {
                        break;
                    }
                    $pond->state = DuckPond::RESTING;
                    $pond->state_until = null;
                    $this->endRound($ducks, $now, $removed, $refreshed);
                    $ducks = $ducks->reject(fn (Duck $d) => in_array($d->id, $removed, true))->values();

                    continue;
                }
                break;
            }

            $pond->next_check_at = $this->schedule($streamer, $pond, $ducks, $now, $gateOpen === false);
            $pond->save();

            if ($pond->toPond() !== $before || $removed !== [] || $refreshed !== []) {
                DuckPondUpdated::dispatch(
                    (string) $streamer->twitch_id,
                    array_values(array_map(fn (Duck $d) => $d->toPond(), $refreshed)),
                    null,
                    $pond->toPond(),
                    $removed,
                );
            }
        });
    }

    /** Whether a chatter has a duck in this pond at all (in play or not). */
    public function hasDuck(User $streamer, string $login): bool
    {
        return Duck::where('user_id', $streamer->id)->where('chatter_login', strtolower($login))->exists();
    }

    // ------- support (DuckSupport decides how many; this hands them out) -------

    /**
     * Every duck in play gets `$amount` pops, topping up to `$cap` at most. A
     * magazine already above the cap (a tier 3 stack) is left alone, never cut.
     */
    public function refillAll(User $streamer, int $amount, int $cap): void
    {
        $changed = DB::transaction(function () use ($streamer, $amount, $cap) {
            $now = self::now();
            $changed = [];
            foreach (Duck::where('user_id', $streamer->id)->lockForUpdate()->get() as $d) {
                if ($d->inPlayAt($now) && self::topUp($d, $amount, $cap)) {
                    $changed[] = $d;
                }
            }

            return $changed;
        });

        if ($changed !== []) {
            DuckPondUpdated::dispatch((string) $streamer->twitch_id, array_map(fn (Duck $d) => $d->toPond(), $changed));
        }
    }

    /**
     * One viewer's duck gets `$amount` pops, topping up to `$cap`. No duck in
     * the pond yet: one joins holding them (a sub spawns the subscriber's
     * duck). A duck that is out waits for the round to end, as on a join.
     */
    public function refillOne(User $streamer, string $login, string $displayName, ?string $twitchId, int $amount, int $cap): void
    {
        $login = strtolower($login);
        $duck = DB::transaction(function () use ($streamer, $login, $amount, $cap) {
            $duck = Duck::where('user_id', $streamer->id)->where('chatter_login', $login)->lockForUpdate()->first();
            if (! $duck || ! $duck->inPlayAt(self::now())) {
                return null;
            }

            return self::topUp($duck, $amount, $cap) ? $duck : false;
        });

        if ($duck instanceof Duck) {
            DuckPondUpdated::dispatch((string) $streamer->twitch_id, [$duck->toPond()]);
        } elseif ($duck === null) {
            $this->join($streamer, $login, $displayName, $twitchId, pops: min($cap, max(1, $amount)));
        }
    }

    /** Top a magazine up; true when it changed. */
    private static function topUp(Duck $duck, int $amount, int $cap): bool
    {
        if ($duck->pops >= $cap || $amount < 1) {
            return false;
        }
        $duck->pops = min($cap, $duck->pops + $amount);
        $duck->save();

        return true;
    }

    // ------- the streamer's and mods' verbs (`!ol duck ...`) -------

    /**
     * `!ol duck start`: a round now, skipping the countdown. Lifts a pause.
     * Needs MIN_DUCKS ducks in play; with fewer, the pause is still lifted and
     * the round starts by itself once enough ducks join. Ignores the gate: a
     * mod asking for a round is the streamer's call.
     */
    public function adminStart(User $streamer): string
    {
        return DB::transaction(function () use ($streamer) {
            $pond = $this->pondFor($streamer, lock: true);
            $ducks = Duck::where('user_id', $streamer->id)->lockForUpdate()->get();
            $now = self::now();
            $before = $pond->toPond();
            $wasPaused = $pond->paused;
            $pond->paused = false;

            if (in_array($pond->state, [DuckPond::LIVE, DuckPond::CHAMPION], true)) {
                $pond->save();

                return 'a round is already on';
            }

            if ($ducks->filter(fn (Duck $d) => $d->inPlayAt($now))->count() < self::MIN_DUCKS) {
                $pond->save();

                return 'it takes '.self::MIN_DUCKS.' ducks to start a round - !duck to join'.($wasPaused ? ', rounds start by themselves again' : '');
            }

            $pond->state = DuckPond::LIVE;
            $pond->state_until = null;
            $pond->round += 1;
            $pond->save();
            $this->afterAdmin($streamer, $pond, $before, [], []);

            return "round {$pond->round} is on!";
        });
    }

    /**
     * `!ol duck stop`: the round ends for good with nothing decided, no winner,
     * and no round starts by itself until `!ol duck start`. For a stream that
     * ends suddenly or something going wrong.
     */
    public function adminStop(User $streamer): string
    {
        return DB::transaction(function () use ($streamer) {
            $pond = $this->pondFor($streamer, lock: true);
            $ducks = Duck::where('user_id', $streamer->id)->lockForUpdate()->get();
            $before = $pond->toPond();
            $removed = [];
            $refreshed = [];

            $pond->state = DuckPond::RESTING;
            $pond->state_until = null;
            $pond->paused = true;
            $this->endRound($ducks, self::now(), $removed, $refreshed);
            $pond->save();
            $this->afterAdmin($streamer, $pond, $before, $removed, $refreshed);

            return 'the pond rests - !ol duck start for the next round';
        });
    }

    /**
     * `!ol duck reset`: the round is voided and starts fresh, so play carries
     * on. Every duck hit this round is back in the water, quacks come back, and
     * a new countdown runs. The voided round does not count.
     */
    public function adminReset(User $streamer): string
    {
        return DB::transaction(function () use ($streamer) {
            $pond = $this->pondFor($streamer, lock: true);
            $ducks = Duck::where('user_id', $streamer->id)->lockForUpdate()->get();
            $now = self::now();
            $before = $pond->toPond();
            $refreshed = [];

            foreach ($ducks as $d) {
                if ($d->leaves_at <= $now) {
                    continue; // swam off: gone, a reset does not fetch it back
                }
                $d->hit_at = null;
                $d->quacks_left = self::QUACKS_PER_ROUND;
                $d->save();
                $refreshed[$d->id] = $d;
            }

            $pond->paused = false;
            if (in_array($pond->state, [DuckPond::LIVE, DuckPond::CHAMPION], true)) {
                $pond->round = max(0, $pond->round - 1); // the voided round does not count
            }
            $pond->state = DuckPond::STARTING;
            $pond->state_until = $now + self::COUNTDOWN_SECONDS;
            $pond->save();
            $this->afterAdmin($streamer, $pond, $before, [], $refreshed);

            return 'round reset - a fresh one starts in '.(int) self::COUNTDOWN_SECONDS.' seconds';
        });
    }

    /**
     * `!ol duck disable` / `enable`: the whole game off and on. Off, the duck
     * commands are ignored and no round starts; the ducks stay where they are.
     */
    public function adminSetEnabled(User $streamer, bool $enabled): string
    {
        $integration = ExternalIntegration::where('user_id', $streamer->id)->where('service', DuckPondGate::SERVICE)->first();
        if (! $integration) {
            return "Duck'n Quack is not installed on this channel";
        }
        $integration->enabled = $enabled;
        $integration->save();

        if (! $enabled) {
            $this->adminStop($streamer);

            return "Duck'n Quack is off - !ol duck enable to switch it back on";
        }

        DB::transaction(function () use ($streamer) {
            $pond = $this->pondFor($streamer, lock: true);
            $pond->paused = false;
            $pond->save();
        });
        $this->evaluate($streamer);

        return "Duck'n Quack is on";
    }

    /**
     * After a verb: tell every pond and schedule the next moment.
     *
     * @param  array<string, mixed>  $before
     * @param  list<int>  $removed
     * @param  array<int, Duck>  $refreshed
     */
    private function afterAdmin(User $streamer, DuckPond $pond, array $before, array $removed, array $refreshed): void
    {
        $ducks = Duck::where('user_id', $streamer->id)->get();
        $pond->next_check_at = $this->schedule($streamer, $pond, $ducks, self::now(), false);
        $pond->save();

        if ($pond->toPond() !== $before || $removed !== [] || $refreshed !== []) {
            DuckPondUpdated::dispatch(
                (string) $streamer->twitch_id,
                array_values(array_map(fn (Duck $d) => $d->toPond(), $refreshed)),
                null,
                $pond->toPond(),
                $removed,
            );
        }
    }

    /**
     * The pond as every consumer receives it: the server's clock, so a pond
     * can correct for its own, the round, and every duck still in play or
     * still animating out.
     *
     * @return array{server_now: float, round: array<string, mixed>, ducks: list<array<string, mixed>>}
     */
    public function pond(User $streamer): array
    {
        $now = self::now();

        return [
            'server_now' => $now,
            'round' => $this->pondFor($streamer)->toPond(),
            'ducks' => Duck::where('user_id', $streamer->id)
                ->orderBy('id')
                ->get()
                ->filter(fn (Duck $d) => $d->inPlayAt($now) || self::outSince($d) + self::GONE_AFTER > $now)
                ->map(fn (Duck $duck) => $duck->toPond())
                ->values()
                ->all(),
        ];
    }

    /**
     * Round over: the ducks that were hit or swam off are cleared (they can
     * join again), the rest get their quacks back.
     *
     * @param  Collection<int, Duck>  $ducks
     * @param  list<int>  $removed
     * @param  array<int, Duck>  $refreshed
     */
    private function endRound(Collection $ducks, float $now, array &$removed, array &$refreshed): void
    {
        foreach ($ducks as $d) {
            if (! $d->inPlayAt($now)) {
                $removed[] = $d->id;
                $d->delete();

                continue;
            }
            if ($d->quacks_left !== self::QUACKS_PER_ROUND) {
                $d->quacks_left = self::QUACKS_PER_ROUND;
                $d->save();
                $refreshed[$d->id] = $d;
            }
        }
    }

    /**
     * When the pond next needs looking at, and the wake-up for it. One job per
     * moment: a burst of actions that all point at the same moment schedules
     * it once. Returns the moment stored on the pond.
     *
     * @param  Collection<int, Duck>  $ducks
     */
    private function schedule(User $streamer, DuckPond $pond, Collection $ducks, float $now, bool $gateWasClosed): ?float
    {
        $due = [];
        if ($pond->state_until !== null) {
            $due[] = $pond->state_until;
        }
        foreach ($ducks as $d) {
            if ($d->inPlayAt($now)) {
                $due[] = $d->leaves_at;
                if ($d->hit_at !== null) {
                    $due[] = $d->hit_at;
                }
            } elseif ($pond->state === DuckPond::RESTING) {
                $due[] = self::outSince($d) + self::GONE_AFTER;
            }
        }
        if ($gateWasClosed) {
            $due[] = $now + self::GATE_RECHECK;
        }

        $due = array_filter($due, fn (float $t) => $t > $now);
        if ($due === []) {
            return null;
        }
        $next = round(min($due), 3);

        // A synchronous queue cannot delay: the wake-up would run right now,
        // find the moment still ahead and schedule itself again. With the
        // clock frozen in a test that never ends (it hung a test run for 20+
        // minutes in M5). Nothing is due yet, so there is nothing to wake for;
        // tests call evaluate() themselves. A real queue honours the delay.
        if (app('queue')->connection() instanceof SyncQueue) {
            return $next;
        }

        // Dispatch unless a wake-up for this moment (or an earlier one) is
        // safely on its way. "Safely": a stored moment within WAKE_SLACK may be
        // the very job running now, woken a little early - the database queue
        // keeps whole seconds - and skipping it then left a round stuck with
        // nobody to wake it (found in M5's Firefox run). A duplicate wake-up is
        // harmless: evaluate() is idempotent.
        if ($pond->next_check_at === null || $pond->next_check_at <= $now + self::WAKE_SLACK || $next < $pond->next_check_at) {
            // After the commit: with a synchronous queue the job would otherwise
            // run inside this transaction, see the old next_check_at and
            // schedule itself again, forever. Rounded UP to the whole second the
            // database queue can express, so it never wakes before it is due.
            EvaluateDuckPond::dispatch($pond->user_id, (string) $streamer->twitch_id)
                ->afterCommit()
                ->delay(Carbon::createFromTimestamp((int) ceil($next)));

            return $next;
        }

        return $pond->next_check_at;
    }

    private function pondFor(User $streamer, bool $lock = false): DuckPond
    {
        DuckPond::firstOrCreate(['user_id' => $streamer->id], ['state' => DuckPond::RESTING]);
        $query = DuckPond::where('user_id', $streamer->id);

        return $lock ? $query->lockForUpdate()->first() : $query->first();
    }

    /** When a duck that is out went out: hit or swam off, whichever came first. */
    private static function outSince(Duck $d): float
    {
        return min($d->hit_at ?? INF, $d->leaves_at);
    }

    /**
     * Unix seconds to the millisecond: every stored time goes through this (see
     * join()). Read through Carbon rather than microtime(), so a test can travel
     * through a countdown instead of sleeping.
     */
    public static function now(): float
    {
        return round((float) Carbon::now()->format('U.u'), 3);
    }
}
