<?php

namespace App\Services\Ducks;

use App\Events\DuckPondUpdated;
use App\Jobs\EvaluateDuckPond;
use App\Models\BotAlias;
use App\Models\Duck;
use App\Models\DuckDesign;
use App\Models\DuckPond;
use App\Models\ExternalIntegration;
use App\Models\User;
use App\Services\Bot\BotAliasValidator;
use Illuminate\Queue\SyncQueue;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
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
 *
 * The hailstorm (2026-11-29): when every duck left in a live round is out of
 * pops, the round used to come down to who quacked last, which is too easy to
 * time. Now a storm starts STORM_WARNING later and the sky drops hail, more and
 * better aimed the longer it lasts, until one duck is left. A quack during the
 * storm is a dive: nothing lands on the duck for DIVE_SECONDS, and with three
 * quacks a round, when to dive is the tactic. Hail never takes the last duck,
 * so a storm always ends with a winner unless the last ducks swim off together.
 */
final class DuckService
{
    /** How many duck species the sprite sheet has (duckSprites.ts). */
    public const int SPECIES_COUNT = 27;

    /**
     * The species' names, in duckSprites.ts order (the species number is the
     * index). Fake ducks are named after them. DuckFakesTest holds this list to
     * the TypeScript one, so the two cannot drift.
     */
    public const array SPECIES_NAMES = [
        'American Black Duck', 'American Wigeon', 'Black-bellied Whistling Duck', 'Black Scoter',
        'Blue-winged Teal', 'Bufflehead', 'Canvasback', 'Cinnamon Teal', 'Common Eider',
        'Common Goldeneye', 'Eurasian Wigeon', 'Gadwall', 'Greater Scaup', 'Green-winged Teal',
        'Harlequin Duck', 'Hooded Merganser', 'Long-tailed Duck', 'Mallard Duck', 'Mandarin Duck',
        'Muscovy Duck', 'Northern Pintail', 'Northern Shoveler', 'Pekin Duck', 'Redhead Duck',
        'Ruddy Duck', 'Tufted Duck', 'Wood Duck',
    ];

    /** Fake ducks in play at once, however often spawning is asked for. */
    public const int MAX_FAKES = 10;

    /** Auto-spawn never ticks faster than this, in seconds. */
    public const int AUTO_INTERVAL_MIN = 10;

    /** A fake duck thinks about acting every this many seconds, at random. */
    public const float FAKE_ACT_MIN = 4.0;

    public const float FAKE_ACT_MAX = 12.0;

    /** Fake logins carry this prefix; the colon keeps them from ever being a real Twitch login. */
    public const string FAKE_PREFIX = 'fake:';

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
    public const float LEAVE_SECONDS = 60.0;

    public const int QUACKS_PER_ROUND = 3;

    public const float QUACK_COOLDOWN = 5.0;

    public const int MIN_DUCKS = 2;

    public const float COUNTDOWN_SECONDS = 15.0;

    public const float CHAMPION_SECONDS = 10.0;

    /**
     * From every duck being out of pops to the first hailstone, in seconds:
     * the pond's big "Hailstorm in N". The whole game freezes for it
     * (DuckPond::frozenAt), so viewers behind a stream delay catch up.
     */
    public const float STORM_WARNING = 5.0;

    /** A quack in a storm keeps the duck underwater, and safe, for this long. */
    public const float DIVE_SECONDS = 3.0;

    /**
     * Hail is decided in batches this far apart: the database queue keeps
     * whole seconds. With HAIL_RAMP_SECONDS and HAIL_AIM_GROWTH this sets how
     * long a storm lasts; the three were stretched together (Nov 29th 2026)
     * to double it, so viewers behind a stream delay still get to dive.
     */
    public const float HAIL_TICK = 2.0;

    /** A hailstone's fall from the top of the pond to the ducks, in seconds. */
    public const float HAIL_FALL = 1.2;

    /** One stone per batch at first, one more every HAIL_RAMP_SECONDS of storm, up to HAIL_MAX_STONES. */
    public const float HAIL_RAMP_SECONDS = 10.0;

    public const int HAIL_MAX_STONES = 4;

    /**
     * The chance a stone is aimed at a duck (it still lands up to
     * HAIL_AIM_SPREAD either side of it) rather than anywhere: starts at the
     * first, grows by the second every second of storm, never past the third.
     */
    public const float HAIL_AIM_START = 0.3;

    public const float HAIL_AIM_GROWTH = 0.025;

    public const float HAIL_AIM_MAX = 0.85;

    public const float HAIL_AIM_SPREAD = 40.0;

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

        $pond = $this->pondFor($streamer);
        $existing = Duck::where('user_id', $streamer->id)->where('chatter_login', $login)->first();
        if ($existing) {
            $roundIsOn = in_array($pond->state, [DuckPond::STARTING, DuckPond::LIVE], true);
            if ($existing->inPlayAt($now) || $roundIsOn) {
                return $existing;
            }
            $existing->delete();
            DuckPondUpdated::dispatch((string) $streamer->twitch_id, [], null, null, [$existing->id]);
        }

        // A duck joining while the game is frozen waits it out with the rest.
        $startsAt = $pond->frozenAt($now) ? $pond->storm_at : $now;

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
            'design_public_id' => self::activeDesignFor($twitchId),
            'start_x' => round($this->random->getFloat(0, DuckMotion::TRACK_LENGTH), 6),
            'speed' => round($this->random->getFloat(self::MIN_SPEED, self::MAX_SPEED), 6),
            'direction' => $this->random->getInt(0, 1) === 1 ? 1 : -1,
            'spawned_at' => $startsAt,
            'pops' => max(1, $pops),
            'leaves_at' => $startsAt + self::LEAVE_SECONDS,
            'quacks_left' => self::QUACKS_PER_ROUND,
        ]);

        $changed = [$duck, ...$this->refreshWaiting($streamer, $pond, [$duck->id], $now)];

        DuckPondUpdated::dispatch((string) $streamer->twitch_id, array_map(fn (Duck $d) => $d->toPond(), $changed));
        $this->evaluate($streamer);

        return $duck;
    }

    /**
     * The public id of the chatter's own duck (Duck Designer): the design
     * they marked "Use this duck", or null for a random species. Keyed on the
     * Twitch id, so a rename changes nothing. The streamer has no say in it
     * (decided: a streamer who hates a duck bans the viewer). A banned
     * Overlabels account's duck never swims. After the switch-over only a
     * minted duck swims (MintedDucks::required()).
     */
    public static function activeDesignFor(?string $twitchId): ?string
    {
        if ($twitchId === null || $twitchId === '') {
            return null;
        }

        $owner = User::where('twitch_id', $twitchId)->whereNotNull('active_duck_design_id')->first();
        if ($owner === null || $owner->isBanned()) {
            return null;
        }

        return DuckDesign::whereKey($owner->active_duck_design_id)
            ->when(MintedDucks::required(), fn ($query) => $query->whereNotNull('number'))
            ->value('public_id');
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

            if ($pond->state !== DuckPond::LIVE || $pond->frozenAt($now) || ! $popper || $popper->pops < 1 || ! $popper->inPlayAt($now)) {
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

            // A diving duck (a quack in a hailstorm) is underwater: no ball lands on it.
            $stormAt = $pond->storm_at;
            $result = DuckPhysics::resolve(
                ['id' => $popper->id, 'x' => $popperX],
                $side,
                $angle ?? $this->random->getInt(0, 90),
                $now,
                fn (float $at) => $targets->filter(fn (Duck $d) => $d->inPlayAt($at) && ! $d->divingAt($at, $stormAt))->map(fn (Duck $d) => ['id' => $d->id, 'x' => $d->xAt($at)])->values()->all(),
                popperCanBeHit: $popper->hit_at === null && ! $popper->divingAt($now + DuckPhysics::MAX_FLIGHT, $stormAt),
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
     * In a hailstorm the quack is a dive (Duck::divingAt): for DIVE_SECONDS
     * nothing lands on the duck, and a ball already on its way that would land
     * inside the dive misses after all.
     *
     * @return bool whether it quacked
     */
    public function quack(User $streamer, string $login): bool
    {
        $login = strtolower($login);

        $duck = DB::transaction(function () use ($streamer, $login) {
            $pond = $this->pondFor($streamer, lock: true);
            $duck = Duck::where('user_id', $streamer->id)->where('chatter_login', $login)->lockForUpdate()->first();
            $now = self::now();

            if (! $duck || $pond->frozenAt($now) || ! $duck->inPlayAt($now) || $duck->quacks_left < 1
                || ($duck->last_quack_at !== null && $now - $duck->last_quack_at < self::QUACK_COOLDOWN)) {
                return null;
            }

            $duck->quacks_left -= 1;
            $duck->last_quack_at = $now;
            $duck->leaves_at = $now + self::LEAVE_SECONDS;
            if ($pond->state === DuckPond::LIVE && $duck->hit_at !== null && $duck->divingAt($duck->hit_at, $pond->storm_at)) {
                $duck->hit_at = null;
            }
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
        // Fake ducks act, and auto-spawn adds them, AFTER the transaction:
        // their pops and quacks run through pop()/quack(), which evaluate
        // again. Decided under the lock (and their next moments moved on there,
        // so nothing acts twice), carried out once it is released.
        $fakeActs = [];
        $spawn = 0;

        DB::transaction(function () use ($streamer, &$fakeActs, &$spawn) {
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
                        // The idle timer runs from the start of the round: the
                        // wait before it never counts against a duck.
                        foreach ($inPlay as $d) {
                            $d->leaves_at = $now + self::LEAVE_SECONDS;
                            $d->save();
                            $refreshed[$d->id] = $d;
                        }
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
                    } elseif ($pond->storm_at === null && $inPlay->every(fn (Duck $d) => $d->pops < 1)) {
                        // Nobody can pop anybody: the hailstorm is coming.
                        $pond->storm_at = round($now + self::STORM_WARNING, 3);
                        $pond->next_hail_at = $pond->storm_at;
                        foreach ($inPlay as $d) {
                            $this->freezeUntil($d, $now, $pond->storm_at);
                            $refreshed[$d->id] = $d;
                        }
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

            if ($pond->state !== DuckPond::LIVE) {
                $pond->storm_at = null;
                $pond->next_hail_at = null;
            } elseif ($pond->next_hail_at !== null && $pond->next_hail_at <= $now) {
                $this->dropHail($streamer, $pond, $ducks, $now);
                $pond->next_hail_at = round($now + self::HAIL_TICK, 3);
            }

            // Fake ducks whose moment has come: pick what each does now, and
            // when it next thinks about it.
            foreach ($ducks as $d) {
                if ($d->is_fake && $d->inPlayAt($now) && $d->next_act_at !== null && $d->next_act_at <= $now) {
                    $act = $this->fakeChoice($d, $pond, $now);
                    if ($act !== null) {
                        $fakeActs[] = [$d->chatter_login, $act];
                    }
                    $d->next_act_at = round($now + $this->random->getFloat(self::FAKE_ACT_MIN, self::FAKE_ACT_MAX), 3);
                    $d->save();
                }
            }

            // Auto-spawn, while it is on and the gate is open.
            $auto = $this->settings($streamer)['auto'];
            if ($auto === null) {
                $pond->next_spawn_at = null;
            } elseif ($pond->next_spawn_at !== null && $pond->next_spawn_at <= $now) {
                if ($isOpen()) {
                    $fakesInPlay = $ducks->filter(fn (Duck $d) => $d->is_fake && $d->inPlayAt($now))->count();
                    $spawn = max(0, min((int) $auto['count'], self::MAX_FAKES - $fakesInPlay));
                }
                $pond->next_spawn_at = round($now + max(self::AUTO_INTERVAL_MIN, (int) $auto['interval']), 3);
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

        foreach ($fakeActs as [$login, $act]) {
            $act === 'pop' ? $this->pop($streamer, $login, $login) : $this->quack($streamer, $login);
        }
        if ($spawn > 0) {
            $this->spawnFakes($streamer, $spawn);
        }
    }

    /**
     * What a fake duck does when its moment comes, or null to just waddle.
     * In a live round with pops it usually pops (SaveFellowDucks picks the
     * side, the angle is rolled like anyone's); otherwise it quacks to stay
     * once its leave timer is past half, while quacks last. Out of quacks and
     * nobody feeding it, it swims off like any duck.
     */
    private function fakeChoice(Duck $duck, DuckPond $pond, float $now): ?string
    {
        if ($pond->state === DuckPond::LIVE && $duck->pops > 0 && $this->random->getInt(1, 10) <= 6) {
            return 'pop';
        }
        // In a hailstorm a quack is a dive; a fake duck dives now and then.
        if ($pond->storm_at !== null && $pond->storm_at <= $now && $duck->quacks_left > 0 && $this->random->getInt(1, 10) <= 4) {
            return 'quack';
        }
        if ($duck->quacks_left > 0 && $duck->leaves_at - $now < self::LEAVE_SECONDS / 2) {
            return 'quack';
        }

        return null;
    }

    /**
     * One batch of hail, decided completely now like a pop: where each stone
     * lands, when, and whom it takes. Spread over the next HAIL_TICK, more
     * stones and better aimed the longer the storm has run. Each stone goes to
     * every pond as a `pop` with `hail: true`, carrying the duck it takes.
     *
     * A stone never takes a diving duck, and never the last duck that is not
     * already doomed, so a storm ends with a winner.
     *
     * @param  Collection<int, Duck>  $ducks
     */
    /**
     * Hold a duck still from now until `$until`. DuckMotion keeps a duck at
     * its starting point until it joined, so the duck joins again where and
     * facing the way it is now, at `$until`: every pond and the referee then
     * draw the pause from the same formula, with nothing new to agree on. Its
     * leave timer and a fake duck's next move wait out the pause too.
     */
    private function freezeUntil(Duck $d, float $now, float $until): void
    {
        $there = DuckMotion::at($d->start_x, $d->speed, $d->direction, $d->spawned_at, $now, leavesAt: $d->leaves_at);
        $pause = $until - $now;

        // At the far end exactly, the formula would read the duck as just turned.
        $d->start_x = round(min($there['x'], DuckMotion::TRACK_LENGTH - 0.000001), 6);
        $d->direction = $there['facing'];
        $d->spawned_at = $until;
        $d->leaves_at = round($d->leaves_at + $pause, 3);
        if ($d->next_act_at !== null) {
            $d->next_act_at = round($d->next_act_at + $pause, 3);
        }
        $d->save();
    }

    private function dropHail(User $streamer, DuckPond $pond, Collection $ducks, float $now): void
    {
        $elapsed = max(0.0, $now - $pond->storm_at);
        $stones = min(self::HAIL_MAX_STONES, 1 + (int) floor($elapsed / self::HAIL_RAMP_SECONDS));
        $aim = min(self::HAIL_AIM_MAX, self::HAIL_AIM_START + self::HAIL_AIM_GROWTH * $elapsed);

        for ($i = 0; $i < $stones; $i++) {
            $droppedAt = round($now + ($i + $this->random->getFloat(0, 1)) * self::HAIL_TICK / $stones, 3);
            $landsAt = round($droppedAt + self::HAIL_FALL, 3);
            $standing = $ducks->filter(fn (Duck $d) => $d->hit_at === null && $d->inPlayAt($landsAt))->values();

            if ($standing->isNotEmpty() && $this->random->getFloat(0, 1) < $aim) {
                $mark = $standing[$this->random->getInt(0, $standing->count() - 1)];
                $landX = $mark->xAt($landsAt) + $this->random->getFloat(-self::HAIL_AIM_SPREAD, self::HAIL_AIM_SPREAD);
            } else {
                $landX = $this->random->getFloat(0, DuckMotion::TRACK_LENGTH);
            }
            $landX = round(max(0.0, min(DuckMotion::TRACK_LENGTH, $landX)), 3);

            $hit = null;
            if ($standing->count() > 1) {
                foreach ($standing as $d) {
                    $gap = abs($d->xAt($landsAt) - $landX);
                    if ($gap <= DuckPhysics::HIT_RADIUS && ! $d->divingAt($landsAt, $pond->storm_at) && ($hit === null || $gap < $hit[1])) {
                        $hit = [$d, $gap];
                    }
                }
            }

            $changed = [];
            if ($hit !== null) {
                $hit[0]->hit_at = $landsAt;
                $hit[0]->save();
                $changed[] = $hit[0]->toPond();
            }

            DuckPondUpdated::dispatch((string) $streamer->twitch_id, $changed, [
                'hail' => true, 'byId' => 0, 'angle' => 0, 'side' => 1,
                'poppedAt' => $droppedAt, 'landsAt' => $landsAt, 'fromX' => $landX, 'landX' => $landX,
                'hitId' => $hit !== null ? $hit[0]->id : null,
            ]);
        }
    }

    // ------- fake ducks (`!ol duck spawn ...`) -------

    /**
     * Put up to `$count` fake ducks in the pond, never more than MAX_FAKES in
     * play at once. Named after their species ("Mallard Duck 2"), never after a
     * viewer (and never "ducky", a real, banned account). They start with the
     * streamer's spawn pops (default 0, so real viewers have something to aim
     * at) and are fed by follows and raids like everyone.
     *
     * @return int how many joined
     */
    public function spawnFakes(User $streamer, int $count): int
    {
        $created = DB::transaction(function () use ($streamer, $count) {
            $now = self::now();
            $ducks = Duck::where('user_id', $streamer->id)->lockForUpdate()->get();
            $room = self::MAX_FAKES - $ducks->filter(fn (Duck $d) => $d->is_fake && $d->inPlayAt($now))->count();
            $pops = (int) $this->settings($streamer)['spawn_pops'];
            $taken = $ducks->pluck('chatter_login')->all();
            $created = [];

            for ($i = 0; $i < min(max(0, $count), $room); $i++) {
                $species = $this->random->getInt(0, self::SPECIES_COUNT - 1);
                $name = self::SPECIES_NAMES[$species];
                $n = 1;
                while (in_array(self::fakeLogin($name, $n), $taken, true)) {
                    $n++;
                }
                $login = self::fakeLogin($name, $n);
                $taken[] = $login;

                // A duck that left (row still there until the round ends) frees nothing; a new name is picked above.
                $created[] = Duck::create([
                    'user_id' => $streamer->id,
                    'chatter_twitch_id' => null,
                    'chatter_login' => $login,
                    'chatter_display_name' => "{$name} {$n}",
                    'species' => $species,
                    'start_x' => round($this->random->getFloat(0, DuckMotion::TRACK_LENGTH), 6),
                    'speed' => round($this->random->getFloat(self::MIN_SPEED, self::MAX_SPEED), 6),
                    'direction' => $this->random->getInt(0, 1) === 1 ? 1 : -1,
                    'spawned_at' => $now,
                    'pops' => $pops,
                    'leaves_at' => $now + self::LEAVE_SECONDS,
                    'quacks_left' => self::QUACKS_PER_ROUND,
                    'is_fake' => true,
                    'next_act_at' => round($now + $this->random->getFloat(self::FAKE_ACT_MIN, self::FAKE_ACT_MAX), 3),
                ]);
            }

            return $created;
        });

        if ($created !== []) {
            $ids = array_map(fn (Duck $d) => $d->id, $created);
            $changed = [...$created, ...$this->refreshWaiting($streamer, $this->pondFor($streamer), $ids, self::now())];
            DuckPondUpdated::dispatch((string) $streamer->twitch_id, array_map(fn (Duck $d) => $d->toPond(), $changed));
            $this->evaluate($streamer);
        }

        return count($created);
    }

    /**
     * Between rounds, a new duck (a chatter's or a fake) means a round may be
     * about to start: every other duck waiting gets a fresh idle timer, so
     * none swims off just before it. A lone duck still leaves on its timer,
     * and mid-round nothing changes.
     *
     * @param  list<int>  $newIds  the ducks that just joined
     * @return list<Duck> the ducks refreshed
     */
    private function refreshWaiting(User $streamer, DuckPond $pond, array $newIds, float $now): array
    {
        if (! in_array($pond->state, [DuckPond::RESTING, DuckPond::STARTING], true)) {
            return [];
        }
        $waiting = Duck::where('user_id', $streamer->id)->whereKeyNot($newIds)->get()
            ->filter(fn (Duck $d) => $d->inPlayAt($now))->values()->all();
        foreach ($waiting as $d) {
            $d->leaves_at = $now + self::LEAVE_SECONDS;
            $d->save();
        }

        return $waiting;
    }

    private static function fakeLogin(string $speciesName, int $n): string
    {
        return self::FAKE_PREFIX.strtolower(str_replace([' ', '-'], ['_', '_'], $speciesName)).'_'.$n;
    }

    /**
     * The duck integration's settings, with their defaults: `spawn_pops` (what
     * a fake duck starts with), `auto_default` (what a bare `spawn auto`
     * uses) and `auto` (null while auto-spawn is off).
     *
     * @return array{spawn_pops: int, auto_default: array{count: int, interval: int}, auto: array{count: int, interval: int}|null, command_words: array<string, string>}
     */
    public function settings(User $streamer): array
    {
        $stored = ExternalIntegration::where('user_id', $streamer->id)->where('service', DuckPondGate::SERVICE)->value('settings') ?? [];
        if (is_string($stored)) {
            $stored = json_decode($stored, true) ?: [];
        }

        return [
            'spawn_pops' => (int) ($stored['spawn_pops'] ?? 0),
            'auto_default' => $stored['auto_default'] ?? ['count' => 1, 'interval' => 30],
            'auto' => $stored['auto'] ?? null,
            'command_words' => $stored['command_words'] ?? [],
        ];
    }

    /**
     * The streamer's own words for !duck, !pop and !quack (Jasper: "give
     * streamers options to change the 3 commands"). Each word becomes a
     * bot alias pointing at the duck command (`!splash` runs `!pop {*}`): a
     * command map type the bot already understands, so no bot change. The
     * original words keep working beside them. All three are replaced in one
     * go, through BotAliasValidator, so a word can never take a builtin, one
     * of the streamer's commands or another alias; one bad word changes
     * nothing.
     *
     * @param  array<string, string|null>  $words  verb => word; empty or the verb itself = no extra word
     *
     * @throws ValidationException
     */
    public function setCommandWords(User $streamer, array $words): void
    {
        DB::transaction(function () use ($streamer, $words) {
            $this->removeCommandWords($streamer);

            $saved = [];
            $validator = app(BotAliasValidator::class);
            foreach (['duck', 'pop', 'quack'] as $verb) {
                $word = strtolower(ltrim(trim((string) ($words[$verb] ?? '')), '!'));
                if ($word === '' || $word === $verb) {
                    continue;
                }
                if (in_array($word, ['duck', 'pop', 'quack'], true)) {
                    throw ValidationException::withMessages([$verb => "!{$word} is already one of the duck commands."]);
                }
                try {
                    $data = $validator->validateAndNormalize($streamer->id, [
                        'command' => $word,
                        'target_template' => "{$verb} {*}",
                        'permission_level' => 'everyone',
                        'cooldown_seconds' => 0,
                        'enabled' => true,
                    ]);
                } catch (ValidationException $e) {
                    throw ValidationException::withMessages([$verb => collect($e->errors())->flatten()->first()]);
                }
                BotAlias::create(['user_id' => $streamer->id] + $data);
                $saved[$verb] = $word;
            }

            $this->saveSettings($streamer, ['command_words' => $saved]);
        });
    }

    /** Take the streamer's duck command words away (a rename, or an uninstall). */
    public function removeCommandWords(User $streamer): void
    {
        $words = array_values($this->settings($streamer)['command_words']);
        if ($words !== []) {
            BotAlias::where('user_id', $streamer->id)->whereIn('command', $words)->delete();
        }
    }

    /**
     * The settings page's spawn options: what a fake duck starts with, and
     * what a bare `!ol duck spawn auto` uses. Same rules as the chat command.
     */
    public function saveSpawnOptions(User $streamer, int $spawnPops, int $autoCount, int $autoInterval): bool
    {
        $auto = self::parseAuto((string) $autoCount, (string) $autoInterval);
        if ($auto === null || $spawnPops < 0 || $spawnPops > DuckSupport::TIER3_STACK) {
            return false;
        }

        return $this->saveSettings($streamer, ['spawn_pops' => $spawnPops, 'auto_default' => $auto]);
    }

    /** @param  array<string, mixed>  $changes */
    private function saveSettings(User $streamer, array $changes): bool
    {
        $integration = ExternalIntegration::where('user_id', $streamer->id)->where('service', DuckPondGate::SERVICE)->first();
        if (! $integration) {
            return false;
        }
        $integration->settings = array_merge($integration->settings ?? [], $changes);
        $integration->save();

        return true;
    }

    /**
     * `!ol duck spawn [1-10]`, `!ol duck spawn auto [N S]`, `!ol duck spawn auto off`.
     * A bare `spawn` adds one; a bare `spawn auto` uses the saved default.
     */
    public function adminSpawn(User $streamer, string $args): string
    {
        $words = preg_split('/\s+/', strtolower(trim($args)), -1, PREG_SPLIT_NO_EMPTY);

        if (($words[0] ?? '') === 'auto') {
            if (($words[1] ?? '') === 'off') {
                if (! $this->saveSettings($streamer, ['auto' => null])) {
                    return "Duck'n Quack is not installed on this channel";
                }
                $this->setNextSpawn($streamer, null);

                return 'auto-spawn off';
            }

            $auto = isset($words[1]) ? self::parseAuto($words[1], $words[2] ?? null) : $this->settings($streamer)['auto_default'];
            if ($auto === null) {
                return 'usage: !ol duck spawn auto <1-10 ducks> <seconds, at least '.self::AUTO_INTERVAL_MIN.'>, or !ol duck spawn auto off';
            }
            if (! $this->saveSettings($streamer, ['auto' => $auto])) {
                return "Duck'n Quack is not installed on this channel";
            }
            $this->setNextSpawn($streamer, self::now());
            $this->evaluate($streamer);

            return "auto-spawn on: {$auto['count']} every {$auto['interval']} seconds, never more than ".self::MAX_FAKES.' at once';
        }

        $count = isset($words[0]) ? (int) $words[0] : 1;
        if ($count < 1 || $count > self::MAX_FAKES) {
            return 'usage: !ol duck spawn <1-'.self::MAX_FAKES.'>, or !ol duck spawn auto <ducks> <seconds>';
        }
        $joined = $this->spawnFakes($streamer, $count);

        return $joined === 0
            ? 'the pond already holds '.self::MAX_FAKES.' fake ducks'
            : "{$joined} fake duck".($joined === 1 ? '' : 's').' in the pond';
    }

    /**
     * `!ol duck options spawn auto N S` (the default a bare `spawn auto` uses)
     * and `!ol duck options spawn pops N` (what a fake duck starts with).
     * The options command mirrors the live one word for word.
     */
    public function adminOptions(User $streamer, string $args): string
    {
        $words = preg_split('/\s+/', strtolower(trim($args)), -1, PREG_SPLIT_NO_EMPTY);
        $usage = 'usage: !ol duck options spawn auto <ducks> <seconds>, or !ol duck options spawn pops <0-'.DuckSupport::TIER3_STACK.'>';

        if (($words[0] ?? '') !== 'spawn') {
            return $usage;
        }

        if (($words[1] ?? '') === 'auto') {
            $auto = self::parseAuto($words[2] ?? '', $words[3] ?? null);
            if ($auto === null) {
                return $usage;
            }

            return $this->saveSettings($streamer, ['auto_default' => $auto])
                ? "saved: !ol duck spawn auto now means {$auto['count']} every {$auto['interval']} seconds"
                : "Duck'n Quack is not installed on this channel";
        }

        if (($words[1] ?? '') === 'pops' && isset($words[2]) && ctype_digit($words[2]) && (int) $words[2] <= DuckSupport::TIER3_STACK) {
            return $this->saveSettings($streamer, ['spawn_pops' => (int) $words[2]])
                ? "saved: fake ducks start with {$words[2]} pops"
                : "Duck'n Quack is not installed on this channel";
        }

        return $usage;
    }

    /** @return array{count: int, interval: int}|null */
    private static function parseAuto(string $count, ?string $interval): ?array
    {
        if (! ctype_digit($count) || $interval === null || ! ctype_digit($interval)) {
            return null;
        }
        $c = (int) $count;
        $s = (int) $interval;
        if ($c < 1 || $c > self::MAX_FAKES || $s < self::AUTO_INTERVAL_MIN) {
            return null;
        }

        return ['count' => $c, 'interval' => $s];
    }

    private function setNextSpawn(User $streamer, ?float $at): void
    {
        DB::transaction(function () use ($streamer, $at) {
            $pond = $this->pondFor($streamer, lock: true);
            $pond->next_spawn_at = $at;
            $pond->save();
        });
    }

    /** The whole pond gone: every duck and the round (an uninstall). */
    public function clearPond(User $streamer): void
    {
        $ids = Duck::where('user_id', $streamer->id)->pluck('id')->all();
        Duck::where('user_id', $streamer->id)->delete();
        DuckPond::where('user_id', $streamer->id)->delete();
        if ($ids !== []) {
            DuckPondUpdated::dispatch((string) $streamer->twitch_id, [], null, ['state' => DuckPond::RESTING, 'until' => null, 'number' => 0, 'championId' => null], $ids);
        }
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
     * `!ol duck reload`: every duck in play is topped back up to a full
     * magazine. Nothing else changes: the round, the hits and the quacks stay
     * as they are, and a tier 3 stack above the magazine is left alone.
     */
    public function adminReload(User $streamer): string
    {
        $this->refillAll($streamer, DuckSupport::MAGAZINE, DuckSupport::MAGAZINE);

        return 'reloaded - every duck has '.DuckSupport::MAGAZINE.' pops';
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
        // Every verb starts, stops or voids a round: no storm carries over.
        $pond->storm_at = null;
        $pond->next_hail_at = null;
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
        if ($pond->next_spawn_at !== null) {
            $due[] = $pond->next_spawn_at;
        }
        if ($pond->next_hail_at !== null) {
            $due[] = $pond->next_hail_at;
        }
        foreach ($ducks as $d) {
            if ($d->inPlayAt($now)) {
                $due[] = $d->leaves_at;
                if ($d->hit_at !== null) {
                    $due[] = $d->hit_at;
                }
                if ($d->is_fake && $d->next_act_at !== null) {
                    $due[] = $d->next_act_at;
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
