<?php

namespace App\Services\ChatArt;

use App\Events\ChatArtUpdated;
use App\Jobs\EvaluateChatArt;
use App\Models\BotChatOutbox;
use App\Models\ChatArtRound;
use App\Models\ExternalIntegration;
use App\Models\OverlayControl;
use App\Models\OverlayTemplate;
use App\Models\StreamState;
use App\Models\User;
use App\Services\BotModeratedChannels;
use App\Support\CommandNames;
use Illuminate\Queue\SyncQueue;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Random\Randomizer;

/**
 * The referee of a channel's Chat Makes Art round, and the ONLY writer of
 * chat_art_rounds. Every overlay on screen is a consumer: it loads the round
 * from the render payload and replaces it with every chat_art.updated
 * broadcast. Nothing on screen decides.
 *
 * The round loop needs nobody at the keyboard:
 *   collecting - each `!shape` adds one shape (one per chatter, or up to the
 *                streamer's own limit when more are allowed; any number
 *                while Test mode plays offline) and restarts
 *                the idle timer. The reveal starts when the stack is full
 *                (max stack size), the point budget is spent, or the idle
 *                timer runs out after the last shape.
 *   revealing  - the five acts play for a fixed time (formations.json);
 *                `!shape` is ignored.
 *   cooldown   - optional; nothing on screen, `!shape` ignored.
 * Then a new round starts collecting with its own seed and palette.
 *
 * The gate (ChatArtGate): closed, `!shape` is ignored, and a stack that is
 * already waiting keeps waiting with its idle timer standing still (D1), so a
 * reveal never plays to an empty room.
 */
final class ChatArtService
{
    /** The integration row's service key; not in ExternalServiceRegistry (see ChatArtProduct). */
    public const string SERVICE = 'chat_art';

    public const string DEFAULT_COMMAND = 'shape';

    /** What may follow the `!`, the same rule as Plinko's word. */
    public const string COMMAND_PATTERN = User::PLINKO_COMMAND_PATTERN;

    public const int MIN_POINTS = 3;

    public const int MAX_POINTS = 30;

    public const int MIN_OPACITY = 5;

    public const int MAX_OPACITY = 100;

    public const int MAX_STACK_LIMIT = 20;

    /** The lowest per-chatter limit that means anything more than the default of one. */
    public const int PER_CHATTER_MIN = 2;

    public const int BUDGET_MIN = 30;

    /** 20 shapes of 30 points: the most a stack can hold anyway. */
    public const int BUDGET_MAX = 600;

    public const int IDLE_MIN = 5;

    /** "Seconds up to days": a week. */
    public const int IDLE_MAX = 604800;

    public const int COOLDOWN_MAX = 604800;

    /** The defaults every new install starts with (D10: budget 200). */
    public const array DEFAULTS = [
        'command' => self::DEFAULT_COMMAND,
        'max_stack' => 10,
        'multi_shape' => false,
        'max_per_chatter' => self::PER_CHATTER_MIN,
        'budget' => 200,
        'idle_seconds' => 30,
        'cooldown_seconds' => 0,
    ];

    /** From the stack filling up to the reveal: long enough to see the last shape land. */
    public const float REVEAL_LEAD = 1.0;

    /** A waiting stack at a closed gate: look again this often at first (a scene switch, an OBS hiccup)... */
    public const float GATE_RECHECK = 10.0;

    /** ...and this often once the gate has been closed longer than GATE_RECHECK_FAST_FOR (the stream ended). */
    public const float GATE_RECHECK_SLOW = 300.0;

    public const float GATE_RECHECK_FAST_FOR = 120.0;

    /** How early a queued wake-up may run (the database queue keeps whole seconds), plus margin. */
    public const float WAKE_SLACK = 1.5;

    public function __construct(
        private readonly ChatArtGate $gate,
        private readonly Randomizer $random = new Randomizer,
    ) {}

    /**
     * A chatter's `!shape <points> <color> [opacity]`. Silent whatever
     * happens (D4): a wrong command, a shape over the chatter's limit for this
     * stack, a closed gate or a running reveal change nothing and return null.
     *
     * While Test mode plays offline, one chatter may add any number of shapes,
     * so a streamer can fill a stack alone. Live, the limit holds even with
     * Test mode left on.
     *
     * @return array{points: int, color: int, opacity: float, chatter: string, at: float}|null the shape added
     */
    public function addShape(User $streamer, string $login, string $args): ?array
    {
        $login = strtolower($login);
        if (! $this->gate->isOpen($streamer)) {
            return null;
        }

        $alone = $this->gate->testMode($streamer) && ! StreamState::forUser($streamer)->isConfidentlyLive();

        return DB::transaction(function () use ($streamer, $login, $args, $alone) {
            $round = $this->roundFor($streamer, lock: true);
            $now = self::now();
            $settings = $this->settings($streamer);
            $before = $round->toOverlay();

            // A due reveal or round change first, so a shape never lands in a
            // round that is already over.
            $this->advance($streamer, $round, $settings, $now, gateOpen: true);

            $shapes = $round->shapes ?? [];
            $mine = collect($shapes)->where('chatter', $login)->count();
            $shape = $round->state === ChatArtRound::COLLECTING && ($alone || $mine < self::perChatterLimit($settings))
                ? self::parse($args, count($round->palette['colors'] ?? []))
                : null;
            $left = self::pointsLeft($shapes, $settings['budget']);
            if ($shape === null || $left < self::MIN_POINTS) {
                $this->finish($streamer, $round, $now, gateWasClosed: false, changed: $round->toOverlay() != $before);

                return null;
            }
            // The shape that goes over the budget gets what is left (D10).
            $shape['points'] = min($shape['points'], $left);
            $shape['chatter'] = $login;
            $shape['at'] = $now;
            $shapes[] = $shape;

            $round->shapes = $shapes;
            $round->idle_until = round($now + $settings['idle_seconds'], 3);
            $round->idle_left = null;
            $round->paused_at = null;

            if (count($shapes) >= $settings['max_stack'] || self::pointsLeft($shapes, $settings['budget']) < self::MIN_POINTS) {
                $this->startReveal($round, $streamer, round($now + self::REVEAL_LEAD, 3));
            }

            $this->finish($streamer, $round, $now, gateWasClosed: false, changed: true);

            return $shape;
        });
    }

    /**
     * Move the round on: a reveal whose idle timer ran out, a reveal that is
     * over, a cooldown that ended, the formation name due in chat, the idle
     * timer pausing or resuming with the gate. Idempotent; the job that wakes
     * a round calls it, and so does anything that may have changed the gate.
     */
    public function evaluate(User $streamer): void
    {
        DB::transaction(function () use ($streamer) {
            $round = $this->roundFor($streamer, lock: true);
            $now = self::now();
            $before = $round->toOverlay();

            // The gate costs a call to Reverb, so it is asked only when a
            // waiting stack depends on it.
            $waiting = $round->state === ChatArtRound::COLLECTING && ($round->shapes ?? []) !== [];
            $gateOpen = $waiting ? $this->gate->isOpen($streamer) : true;

            $this->advance($streamer, $round, $this->settings($streamer), $now, $gateOpen);

            $this->finish($streamer, $round, $now, gateWasClosed: ! $gateOpen, changed: $round->toOverlay() != $before);
        });
    }

    /**
     * Every step that is due, in order. A step can make the next one due at
     * once (a reveal over straight into a new round).
     *
     * @param  array<string, mixed>  $settings
     */
    private function advance(User $streamer, ChatArtRound $round, array $settings, float $now, bool $gateOpen): void
    {
        for ($step = 0; $step < 4; $step++) {
            if ($round->state === ChatArtRound::COLLECTING) {
                if (($round->shapes ?? []) === []) {
                    return;
                }
                if (! $gateOpen) {
                    // D1: the idle timer stands still while the gate is closed.
                    if ($round->idle_until !== null) {
                        $round->idle_left = round(max(0.0, $round->idle_until - $now), 3);
                        $round->idle_until = null;
                        $round->paused_at = $now;
                    }

                    return;
                }
                if ($round->idle_until === null) {
                    $round->idle_until = round($now + ($round->idle_left ?? $settings['idle_seconds']), 3);
                    $round->idle_left = null;
                    $round->paused_at = null;
                }
                if ($now >= $round->idle_until) {
                    $this->startReveal($round, $streamer, $now);
                }

                return;
            }

            if ($round->state === ChatArtRound::REVEALING) {
                if ($round->announce_at !== null && $now >= $round->announce_at) {
                    $this->announce($streamer, $round);
                    $round->announce_at = null;
                }
                $over = $round->reveal_at + ChatArtCatalogue::revealSeconds();
                if ($now < $over) {
                    return;
                }
                $this->nextRound($streamer, $round, $settings, $over);

                continue;
            }

            if ($round->state === ChatArtRound::COOLDOWN) {
                if ($now < $round->cooldown_until) {
                    return;
                }
                $round->state = ChatArtRound::COLLECTING;
                $round->cooldown_until = null;

                continue;
            }

            return;
        }
    }

    /** The stack is done: pick the formation, and the reveal starts at $at. */
    private function startReveal(ChatArtRound $round, User $streamer, float $at): void
    {
        $round->state = ChatArtRound::REVEALING;
        $round->reveal_at = $at;
        $round->idle_until = null;
        $round->idle_left = null;
        $round->paused_at = null;
        $round->formation = $this->pickFormation($streamer, $round);
        $round->announce_at = $this->announces($streamer) ? round($at + ChatArtCatalogue::holdSeconds(), 3) : null;
    }

    /**
     * The round is over at $over: a fresh round with its own seed and
     * palette, collecting at once or after the cooldown.
     *
     * @param  array<string, mixed>  $settings
     */
    private function nextRound(User $streamer, ChatArtRound $round, array $settings, float $over): void
    {
        $round->number += 1;
        $round->seed = $this->seed();
        $round->palette = $this->choosePalette($streamer, $round);
        $round->shapes = [];
        $round->formation = null;
        $round->reveal_at = null;
        $round->announce_at = null;
        $round->idle_until = null;
        $round->idle_left = null;
        $round->paused_at = null;

        if ($settings['cooldown_seconds'] > 0) {
            $round->state = ChatArtRound::COOLDOWN;
            $round->cooldown_until = round($over + $settings['cooldown_seconds'], 3);
        } else {
            $round->state = ChatArtRound::COLLECTING;
            $round->cooldown_until = null;
        }
    }

    /**
     * The formation for a stack that is done: a rare roll, else the next one
     * from the shuffle bag (ChatArtFormations::pick).
     */
    private function pickFormation(User $streamer, ChatArtRound $round): string
    {
        [$formation, $bag] = ChatArtFormations::pick(
            $this->settings($streamer),
            $round->formation_bag,
            fn (int $min, int $max) => $this->random->getInt($min, $max),
        );
        $round->formation_bag = $bag;

        return $formation;
    }

    /**
     * The palette for a new round, chosen as the last round ends so the
     * overlay shows it before the first shape (ChatArtPalettes::choose).
     *
     * @return array{id: string, name: string, colors: list<string>}
     */
    private function choosePalette(User $streamer, ChatArtRound $round): array
    {
        $currentId = is_array($round->palette) ? ($round->palette['id'] ?? null) : null;
        [$palette, $turn] = ChatArtPalettes::choose(
            $this->settings($streamer),
            (int) ($round->palette_turn ?? 0),
            $currentId,
            fn (int $min, int $max) => $this->random->getInt($min, $max),
        );
        $round->palette_turn = $turn;

        return $palette;
    }

    /**
     * Whether the formation name goes to chat: the streamer's setting, the
     * bot switched on, and the bot a moderator in the channel. An unknown mod
     * status posts nothing, like the Overload Report.
     */
    private function announces(User $streamer): bool
    {
        return ChatArtFormations::announces($this->settings($streamer))
            && $streamer->bot_enabled
            && app(BotModeratedChannels::class)->moderates((string) $streamer->twitch_id) === true;
    }

    /**
     * Post the formation name as it shows on the overlay (the hold). Asked
     * again here: the reveal started up to six seconds ago.
     */
    private function announce(User $streamer, ChatArtRound $round): void
    {
        $formation = $round->formation === null ? null : ChatArtCatalogue::formation($round->formation);
        if ($formation === null || ! $this->announces($streamer)) {
            return;
        }

        BotChatOutbox::create([
            'user_id' => $streamer->id,
            'message' => ChatArtFormations::announcement($formation),
        ]);
    }

    /**
     * Switch formations on and off. Applies from the next reveal.
     *
     * @param  list<mixed>  $ids
     *
     * @throws ValidationException
     */
    public function saveFormations(User $streamer, array $ids): void
    {
        $integration = $this->integration($streamer);
        if ($integration) {
            $integration->settings = ChatArtFormations::withEnabled($integration->settings ?? [], $ids);
            $integration->save();
        }
    }

    /**
     * Save the round, tell every overlay if anything changed, and schedule
     * the next wake-up.
     */
    private function finish(User $streamer, ChatArtRound $round, float $now, bool $gateWasClosed, bool $changed = false): void
    {
        $round->next_check_at = $this->schedule($streamer, $round, $now, $gateWasClosed);
        $round->save();

        if ($changed) {
            ChatArtUpdated::dispatch((string) $streamer->twitch_id, $this->overlayRound($streamer, $round));
        }
    }

    /**
     * The round for the overlay: the row, the rules it counts with (the
     * points left, the idle timer's length) and the server's clock.
     *
     * @return array<string, mixed>
     */
    public function forOverlay(User $streamer): array
    {
        return ['server_now' => self::now()] + $this->overlayRound($streamer, $this->roundFor($streamer));
    }

    /** @return array<string, mixed> */
    private function overlayRound(User $streamer, ChatArtRound $round): array
    {
        $settings = $this->settings($streamer);

        return $round->toOverlay() + [
            'rules' => [
                'maxStack' => $settings['max_stack'],
                'budget' => $settings['budget'],
                'idleSeconds' => $settings['idle_seconds'],
                'command' => $settings['command'],
            ],
        ];
    }

    /**
     * `<points> <color> [opacity]` into a shape, or null when it is not one
     * (D4: ignored silently). Points 3 to 30, color 1 to the palette's length;
     * an opacity is clamped to 5 to 100 (D5), and a third word that is not a
     * number is no opacity at all.
     *
     * @return array{points: int, color: int, opacity: float}|null
     */
    public static function parse(string $args, int $paletteLength): ?array
    {
        $words = preg_split('/\s+/', trim($args), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if (count($words) < 2 || ! ctype_digit($words[0]) || ! ctype_digit($words[1]) || strlen($words[0]) > 3 || strlen($words[1]) > 3) {
            return null;
        }
        $points = (int) $words[0];
        $color = (int) $words[1];
        if ($points < self::MIN_POINTS || $points > self::MAX_POINTS || $color < 1 || $color > $paletteLength) {
            return null;
        }

        $opacity = self::MAX_OPACITY;
        $third = rtrim($words[2] ?? '', '%');
        if ($third !== '' && ctype_digit($third) && strlen($third) <= 4) {
            $opacity = max(self::MIN_OPACITY, min(self::MAX_OPACITY, (int) $third));
        }

        return ['points' => $points, 'color' => $color, 'opacity' => round($opacity / 100, 2)];
    }

    /**
     * How many shapes one chatter may have in a stack: one, unless the
     * streamer allows more. Always lower than the stack size, so a stack is
     * never one chatter's alone, whatever is stored.
     *
     * @param  array{multi_shape: bool, max_per_chatter: int, max_stack: int}  $settings
     */
    public static function perChatterLimit(array $settings): int
    {
        return $settings['multi_shape'] ? max(1, min($settings['max_per_chatter'], $settings['max_stack'] - 1)) : 1;
    }

    /**
     * Points still free in a stack (budget.ts pointsLeft, the same rule).
     *
     * @param  list<array{points: int}>  $shapes
     */
    public static function pointsLeft(array $shapes, int $budget): int
    {
        return max(0, $budget - array_sum(array_column($shapes, 'points')));
    }

    /**
     * The integration's settings with their defaults. A stored value out of
     * range falls back to the default rather than breaking a round.
     *
     * @return array{command: string|null, max_stack: int, multi_shape: bool, max_per_chatter: int, budget: int, idle_seconds: int, cooldown_seconds: int}&array<string, mixed>
     */
    public function settings(User $streamer): array
    {
        $stored = $this->integration($streamer)?->settings ?? [];
        $int = fn (string $key, int $min, int $max) => is_numeric($stored[$key] ?? null) && (int) $stored[$key] >= $min && (int) $stored[$key] <= $max
            ? (int) $stored[$key]
            : self::DEFAULTS[$key];
        $command = $stored['command'] ?? null;

        return [
            'command' => is_string($command) && preg_match(self::COMMAND_PATTERN, $command) === 1 ? $command : null,
            'max_stack' => $int('max_stack', 1, self::MAX_STACK_LIMIT),
            'multi_shape' => (bool) ($stored['multi_shape'] ?? self::DEFAULTS['multi_shape']),
            'max_per_chatter' => $int('max_per_chatter', self::PER_CHATTER_MIN, self::MAX_STACK_LIMIT - 1),
            'budget' => $int('budget', self::BUDGET_MIN, self::BUDGET_MAX),
            'idle_seconds' => $int('idle_seconds', self::IDLE_MIN, self::IDLE_MAX),
            'cooldown_seconds' => $int('cooldown_seconds', 0, self::COOLDOWN_MAX),
        ] + $stored;
    }

    /** @param  array<string, mixed>  $changes */
    public function saveSettings(User $streamer, array $changes): void
    {
        $integration = $this->integration($streamer);
        if (! $integration) {
            return;
        }
        $integration->settings = array_merge($integration->settings ?? [], $changes);
        $integration->save();
    }

    /**
     * Save one of the streamer's own palettes (a new one when $id is null)
     * and say what may look wrong with it on stream.
     *
     * @param  array<string, mixed>  $input  name and colors
     * @return array{palette: array{id: string, name: string, colors: list<string>}, warnings: list<string>}
     *
     * @throws ValidationException
     */
    public function savePalette(User $streamer, ?string $id, array $input): array
    {
        $integration = $this->integration($streamer);
        if (! $integration) {
            throw ValidationException::withMessages(['palette' => 'Install Chat Makes Art first.']);
        }
        [$settings, $palette] = ChatArtPalettes::withOwn($integration->settings ?? [], $id, $input);
        $integration->settings = $settings;
        $integration->save();

        return ['palette' => $palette, 'warnings' => ChatArtPalettes::warnings($palette['colors'], $this->blendMode($streamer))];
    }

    public function deletePalette(User $streamer, string $id): void
    {
        $integration = $this->integration($streamer);
        if ($integration) {
            $integration->settings = ChatArtPalettes::withoutOwn($integration->settings ?? [], $id);
            $integration->save();
        }
    }

    /**
     * The palette mode, the enabled palettes and the fixed one. Applies from
     * the next round: the one collecting keeps the palette chat was shown.
     *
     * @param  list<mixed>  $enabled
     *
     * @throws ValidationException
     */
    public function savePaletteChoice(User $streamer, string $mode, array $enabled, ?string $fixed): void
    {
        $integration = $this->integration($streamer);
        if ($integration) {
            $integration->settings = ChatArtPalettes::withChoice($integration->settings ?? [], $mode, $enabled, $fixed);
            $integration->save();
        }
    }

    /**
     * Every palette the streamer can use, each with its warnings, for the
     * settings page.
     *
     * @return list<array{id: string, name: string, colors: list<string>, own: bool, warnings: list<string>}>
     */
    public function palettesFor(User $streamer): array
    {
        $settings = $this->settings($streamer);
        $blend = $this->blendMode($streamer);
        $ownIds = array_column(ChatArtPalettes::own($settings), 'id');

        return array_map(fn (array $p) => $p + [
            'own' => in_array($p['id'], $ownIds, true),
            'warnings' => ChatArtPalettes::warnings($p['colors'], $blend),
        ], ChatArtPalettes::all($settings));
    }

    /**
     * The blend mode the streamer's Chat Makes Art overlay draws with, for
     * the dark-colors warning. With more than one copy, the first that uses
     * difference or screen, since that is where the warning matters.
     */
    public function blendMode(User $streamer): ?string
    {
        $values = OverlayControl::where('user_id', $streamer->id)
            ->where('key', 'blend')
            ->whereIn('overlay_template_id', OverlayTemplate::where('owner_id', $streamer->id)->where('html', 'like', '%[[[chat_art]]]%')->select('id'))
            ->pluck('value')
            ->all();

        foreach ($values as $value) {
            if (in_array($value, ['difference', 'screen'], true)) {
                return $value;
            }
        }

        return $values[0] ?? null;
    }

    /**
     * The streamer's command word (D9). Refused when it is not one word or
     * when another chat command already answers to it (CommandNames).
     *
     * @throws ValidationException
     */
    public function setCommand(User $streamer, string $word): string
    {
        $word = strtolower(trim(ltrim(trim($word), '!')));
        if (preg_match(self::COMMAND_PATTERN, $word) !== 1) {
            throw ValidationException::withMessages(['command' => 'Use one word: letters, numbers or _, up to 25 characters.']);
        }
        $owner = CommandNames::owner($streamer->id, $word, CommandNames::CHAT_ART);
        if ($owner !== null) {
            throw ValidationException::withMessages(['command' => CommandNames::refusal($word, $owner)]);
        }
        $this->saveSettings($streamer, ['command' => $word]);

        return $word;
    }

    public function integration(User $streamer): ?ExternalIntegration
    {
        return ExternalIntegration::where('user_id', $streamer->id)->where('service', self::SERVICE)->first();
    }

    /** Forget the round (an uninstall). */
    public function clear(User $streamer): void
    {
        ChatArtRound::where('user_id', $streamer->id)->delete();
    }

    /**
     * When the round next needs looking at, and the wake-up for it. One job
     * per moment, like the duck pond's schedule(). Returns the moment stored
     * on the round.
     */
    private function schedule(User $streamer, ChatArtRound $round, float $now, bool $gateWasClosed): ?float
    {
        $due = [];
        foreach ([$round->idle_until, $round->announce_at, $round->cooldown_until] as $at) {
            if ($at !== null) {
                $due[] = $at;
            }
        }
        if ($round->reveal_at !== null) {
            $due[] = $round->reveal_at + ChatArtCatalogue::revealSeconds();
        }
        if ($gateWasClosed && $round->paused_at !== null) {
            $closedFor = $now - $round->paused_at;
            $due[] = $now + ($closedFor < self::GATE_RECHECK_FAST_FOR ? self::GATE_RECHECK : self::GATE_RECHECK_SLOW);
        }

        $due = array_filter($due, fn (float $t) => $t > $now);
        if ($due === []) {
            return null;
        }
        $next = round(min($due), 3);

        // A synchronous queue cannot delay (see DuckService::schedule): tests
        // call evaluate() themselves.
        if (app('queue')->connection() instanceof SyncQueue) {
            return $next;
        }

        if ($round->next_check_at === null || $round->next_check_at <= $now + self::WAKE_SLACK || $next < $round->next_check_at) {
            EvaluateChatArt::dispatch($round->user_id, (string) $streamer->twitch_id)
                ->afterCommit()
                ->delay(Carbon::createFromTimestamp((int) ceil($next)));

            return $next;
        }

        return $round->next_check_at;
    }

    private function roundFor(User $streamer, bool $lock = false): ChatArtRound
    {
        if (! ChatArtRound::where('user_id', $streamer->id)->exists()) {
            $round = new ChatArtRound([
                'user_id' => $streamer->id,
                'state' => ChatArtRound::COLLECTING,
                'number' => 1,
                'seed' => $this->seed(),
                'shapes' => [],
            ]);
            $round->palette = $this->choosePalette($streamer, $round);
            ChatArtRound::insertOrIgnore([[
                'user_id' => $streamer->id,
                'state' => $round->state,
                'number' => 1,
                'seed' => $round->seed,
                'palette' => json_encode($round->palette),
                'shapes' => '[]',
                'palette_turn' => $round->palette_turn ?? 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]]);
        }
        $query = ChatArtRound::where('user_id', $streamer->id);

        return $lock ? $query->lockForUpdate()->first() : $query->first();
    }

    private function seed(): int
    {
        return $this->random->getInt(1, 2147483647);
    }

    /**
     * Unix seconds to the millisecond, through Carbon so a test can travel
     * through an idle timer instead of sleeping (DuckService::now()).
     */
    public static function now(): float
    {
        return round((float) Carbon::now()->format('U.u'), 3);
    }
}
