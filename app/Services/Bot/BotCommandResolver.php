<?php

namespace App\Services\Bot;

use App\Models\OptionSet;
use App\Models\User;
use App\Services\Controls\ExpressionControlHydrator;
use App\Services\Messages\PipeFormatter;
use App\Services\StreamRaiders;
use App\Services\TemplateDataMapperService;
use App\Services\TwitchApiService;
use App\Services\TwitchTokenService;
use App\Support\BotTags;
use App\Support\Conditionals;
use App\Support\ControlSnapshot;
use App\Support\Dsl;
use App\Support\ListItems;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Resolves a Bot Command template string into a chat-ready string.
 *
 * SINGLE-PASS BY DESIGN: the regex matches once over the input. Substituted
 * values are never re-scanned for tags. Mirrors the day-one rule from the
 * frontend overlay parser - prevents template injection if a control value
 * happens to contain something tag-shaped.
 *
 * Conditionals run FIRST, on the source: `[[[if:c:wins != 1]]]s[[[endif]]]`
 * decides which text survives (App\Support\Conditionals, same rules as the
 * overlay engine), and the tag pass then runs exactly once over what is left.
 * A condition's value comes from the same lookup() as a tag, so anything you
 * can write in a tag you can compare in a condition. `foreach` is not a chat
 * construct and is refused at save time.
 *
 * Tag families inside [[[...]]]:
 *   c:list:<slug>:<field> -> own List (OptionSet) read tag, snapshot at fire time
 *   c:<key>            -> own OverlayControl by key
 *   c:<service>:<key>  -> service-managed OverlayControl by broadcastKey
 *   bot:<key>          -> per-invocation context (from_user, args.0, ...)
 *   rand:<min>-<max>   -> a random whole number, rolled per occurrence
 *   counter:<key>      -> own counter OverlayControl by key (see below)
 *   raiders            -> `@a @b` - channels that raided this stream, newest first (StreamRaiders)
 *   <bare>             -> Twitch Helix tag from TemplateDataMapperService
 *
 * `counter:` READS HERE AND ONLY READS HERE. It resolves exactly like `c:`;
 * the increment it declares is applied once by BotCounterService::bump() from
 * BotCommandService::fire(), before this runs. That split is what keeps the
 * dry-run preview and the validator free of side effects and makes a tag used
 * twice count once. Do not move the increment into lookup().
 *
 * List read tags mirror the overlay render projection (OverlayTemplateController),
 * but chat is a one-shot text sink so every value is a STATIC SNAPSHOT at resolve
 * time - nothing ticks. Supported fields: count, first, last, empty, sum, random,
 * expires_at, countdown, plus the chat-only `mine`: how many entries are the
 * person who typed the command. `mine` reads the invoker from the bot context
 * the way `bot:from_user` does, so it needs no nested tag and nothing is ever
 * re-scanned; with no invoker (alert messages, the Living Title) it is empty.
 * Deliberately omitted: the bare c:list:<slug> (raw JSON
 * array string) and :json (full item objects) - dumping JSON into chat is noise -
 * plus the .N indexed scalars and foreach machinery, which aren't chat constructs.
 *
 * Pipe formatters (e.g. |number, |round:2, |distance:mi) run after lookup.
 * Unknown tags resolve to empty string per the null-over-placeholder rule.
 *
 * Default values: `[[[key ?? literal]]]` (or `[[[key|pipe ?? literal]]]`) emits
 * the literal text VERBATIM when the looked-up value is empty. The default is a
 * presentation fallback for ABSENCE only - it is never re-scanned for tags
 * (single-pass), the pipe is not applied to it, and it never feeds back into a
 * control's stored value. Chat output is a plain-text sink, so the default
 * needs no HTML encoding here.
 */
class BotCommandResolver
{
    // Group 1: tag key. Group 2 (optional): pipe formatter. Group 3 (optional,
    // after `??`): literal default emitted when the value resolves empty. The
    // default captures lazily up to the closing `]]]` so it may contain spaces
    // and punctuation; the only thing it can't contain is the literal `]]]`.
    // Built from the shared DSL spec (resources/dsl/dsl.json) so this resolver,
    // the alert renderer and the overlay renderer cannot drift apart.
    private static function tagRegex(): string
    {
        return Dsl::tagPattern();
    }

    private const int MAX_RESOLVED_LENGTH = 500;

    public function __construct(
        private readonly TwitchApiService $twitch,
        private readonly TemplateDataMapperService $mapper,
        private readonly TwitchTokenService $tokens,
        private readonly ExpressionControlHydrator $expressions,
        private readonly StreamRaiders $raiders,
        private readonly TwitchLoginCheck $logins,
    ) {}

    /**
     * Resolve $reply for $user, given $botContext for the invocation.
     *
     * @param  array<string,mixed>  $botContext  Keys: from_user, from_user_login,
     *                                           from_user_id, command, args (string),
     *                                           args.0/1/... (tokens), channel.
     * @param  bool  $dryRun  When true, skips the (possibly expensive) Twitch
     *                        fetch and resolves bare tags to empty. Used by the
     *                        builder UI's live preview and the validator.
     * @param  array<string,string>  $overrides  Bare tags given a fixed value
     *                                           instead of their own (the
     *                                           Living Title fits `raiders`
     *                                           into its 140 characters this way).
     */
    public function resolve(User $user, string $reply, array $botContext = [], bool $dryRun = false, ?ControlSnapshot $snapshot = null, array $overrides = []): string
    {
        // A random-mode control rolls fresh every time it is loaded, so two
        // resolve() calls for the same chat command are two rolls: the value
        // a list appender writes and the reply it speaks would disagree. A
        // caller resolving more than one template for the same query takes
        // ONE ControlSnapshot and passes it to every call. Lists are still
        // read fresh per call on purpose - a success reply reports the
        // post-append count. `rand:` tags roll per occurrence by design.
        $controls = ($snapshot ?? ControlSnapshot::for($user))->values;
        $lists = $this->loadLists($user, $botContext);
        $twitchTags = $dryRun ? [] : $this->loadTwitchTags($user);

        // Read only when the reply names it: one query, on the rare reply
        // that thanks raiders.
        if (str_contains($reply, 'raiders') && ! array_key_exists('raiders', $overrides)) {
            $twitchTags['raiders'] = StreamRaiders::format($this->raiders->logins($user));
        }
        $twitchTags = [...$twitchTags, ...$overrides];

        // An Expression Control holds no value of its own; the row's scalar is
        // a cache only a dependency change refreshes, and an expression over
        // `t.` tags depends on no control at all, so it never refreshed. The
        // hydrator evaluates the ones this reply actually names. Skipped under
        // dryRun, which exists to avoid exactly this kind of fetch.
        if (! $dryRun) {
            $controls = $this->expressions->hydrate($user, $controls, $reply);
        }
        $locale = (string) ($user->preference('locale', 'en-US'));

        $reply = Conditionals::render(
            $reply,
            fn (string $key): string => $this->lookup($key, $controls, $lists, $twitchTags, $botContext, $dryRun),
            locale: $locale,
        );

        $resolved = preg_replace_callback(
            self::tagRegex(),
            function (array $matches) use ($controls, $lists, $twitchTags, $botContext, $locale, $dryRun): string {
                $key = $matches[1];
                $pipe = ($matches[2] ?? '') !== '' ? $matches[2] : null;
                $default = isset($matches[3]) ? trim($matches[3]) : null;
                $value = $this->lookup($key, $controls, $lists, $twitchTags, $botContext, $dryRun);

                // Absence backstop: an empty value renders the literal default
                // (verbatim, no pipe). A present value never triggers it.
                if ($value === '' && $default !== null && $default !== '') {
                    return $default;
                }

                if ($pipe !== null) {
                    $value = PipeFormatter::apply($value, $pipe, $locale);
                }

                return $value;
            },
            $reply
        );

        if (mb_strlen($resolved) > self::MAX_RESOLVED_LENGTH) {
            $resolved = mb_substr($resolved, 0, self::MAX_RESOLVED_LENGTH);
        }

        return $resolved;
    }

    /**
     * @param  array<string,string>  $controls
     * @param  array<string,string>  $lists
     * @param  array<string,mixed>  $twitchTags
     * @param  array<string,mixed>  $botContext
     */
    private function lookup(string $key, array $controls, array $lists, array $twitchTags, array $botContext, bool $dryRun = false): string
    {
        // Inline roll. Rolled per occurrence, so two rand tags in one message
        // give two independent numbers. A malformed range resolves empty; the
        // validator refuses to save one in the first place.
        if (str_starts_with($key, 'rand:')) {
            return BotTags::resolveRand(substr($key, 5));
        }

        // Same lookup as c:, deliberately. The increment already happened in
        // fire(), so this reads the post-increment value.
        if (str_starts_with($key, 'counter:')) {
            return (string) ($controls[substr($key, 8)] ?? '');
        }

        // List read tags resolve from OptionSets, not OverlayControls. Checked
        // before the generic c: branch, which would otherwise swallow a
        // c:list:... key into a missing-control empty string. Unsupported list
        // tags (the bare c:list:<slug> array dump and :json) are never put in
        // $lists, so they fall through to '' here per null-over-placeholder.
        if (str_starts_with($key, 'c:list:')) {
            return $lists[$key] ?? '';
        }

        if (str_starts_with($key, 'c:')) {
            $controlKey = substr($key, 2);

            return (string) ($controls[$controlKey] ?? '');
        }

        if (str_starts_with($key, 'bot:')) {
            $rest = substr($key, 4);
            // Bot context is flat: keys are literal strings like "from_user",
            // "args", "args.0". Literal lookup avoids data_get's dot traversal,
            // which would try to index into the "args" string.
            $value = $botContext[$rest] ?? null;

            if ($value === null && preg_match('/^args\.(\d+)_is_sender$/', $rest, $m)) {
                return self::argIsSender($botContext, (int) $m[1]) ? '1' : '';
            }

            if ($value === null && preg_match('/^args\.(\d+)_is_user$/', $rest, $m)) {
                return $this->argIsUser($botContext, (int) $m[1], $dryRun) ? '1' : '';
            }

            return $value === null ? '' : (string) $value;
        }

        $value = $twitchTags[$key] ?? null;

        return $value === null ? '' : (string) $value;
    }

    /**
     * `bot:args.<n>_is_sender`: whether the n-th word the chatter typed names
     * the chatter, so a "give it to someone" command (!pass, !hug, !share)
     * can answer differently when they pick themselves. Both sides go through
     * `|login` (no leading @, lowercase), so `@Jasper` matches `jasper`. The
     * sender is their login, falling back to their display name when the bot
     * sent no login. A missing word or a missing sender is never a match.
     *
     * @param  array<string,mixed>  $botContext
     */
    private static function argIsSender(array $botContext, int $index): bool
    {
        $arg = PipeFormatter::apply((string) ($botContext['args.'.$index] ?? ''), 'login', 'en-US');
        $sender = (string) ($botContext['from_user_login'] ?? '');

        if ($sender === '') {
            $sender = (string) ($botContext['from_user'] ?? '');
        }

        $sender = PipeFormatter::apply($sender, 'login', 'en-US');

        return $arg !== '' && $sender !== '' && $arg === $sender;
    }

    /**
     * `bot:args.<n>_is_user`: whether the n-th word the chatter typed is a
     * real Twitch account, through `|login` (no leading @, lowercase). See
     * TwitchLoginCheck for the shape check, the cache and the outage rule.
     * A dry run (the editor preview, the validator) never asks Twitch and
     * goes by the shape alone.
     *
     * @param  array<string,mixed>  $botContext
     */
    private function argIsUser(array $botContext, int $index, bool $dryRun): bool
    {
        $login = PipeFormatter::apply((string) ($botContext['args.'.$index] ?? ''), 'login', 'en-US');

        if ($dryRun) {
            return TwitchLoginCheck::looksLikeLogin($login);
        }

        return $this->logins->exists($login);
    }

    /**
     * Project the user's Lists (OptionSets) into a flat map of
     * c:list:<slug>:<field> => value string, mirroring the overlay render
     * projection in OverlayTemplateController. Chat is a one-shot text sink,
     * so every field is a static snapshot at resolve time - no live ticking.
     * countdown is computed once as max(0, expires_at - now) instead of the
     * overlay's RAF-driven timer, since a chat line cannot tick. The bare
     * array tag, :json, and the foreach-only .N / .count scalars are
     * intentionally not projected here (see class docblock).
     *
     * @param  array<string,mixed>  $botContext
     * @return array<string,string> Map of c:list:<slug>:<field> -> value string.
     */
    private function loadLists(User $user, array $botContext = []): array
    {
        $now = now()->timestamp;
        $map = [];

        // `:mine` counts entries that ARE the invoker, by display name or login
        // (ListItems::countNamed, shared with `!list <slug> mine`).
        $invoker = array_values(array_filter([
            (string) ($botContext['from_user'] ?? ''),
            (string) ($botContext['from_user_login'] ?? ''),
        ], static fn (string $name): bool => trim($name) !== ''));

        foreach (OptionSet::where('user_id', $user->id)->get() as $list) {
            $values = ListItems::values($list->items ?? []);
            $count = count($values);
            $base = 'c:list:'.$list->slug;

            $map[$base.':count'] = (string) $count;
            $map[$base.':first'] = $count > 0 ? $values[0] : '';
            $map[$base.':last'] = $count > 0 ? $values[$count - 1] : '';
            $map[$base.':empty'] = $count === 0 ? '1' : '0';
            $map[$base.':sum'] = ListItems::sum($list->slug, $values);
            $map[$base.':random'] = $count > 0 ? $values[array_rand($values)] : '';
            $map[$base.':mine'] = $invoker === [] ? '' : (string) ListItems::countNamed($values, $invoker);

            $expiresTs = $list->expires_at?->timestamp;
            $map[$base.':expires_at'] = $expiresTs !== null ? (string) $expiresTs : '';
            $map[$base.':countdown'] = $expiresTs !== null ? (string) max(0, $expiresTs - $now) : '';
        }

        return $map;
    }

    /**
     * @return array<string,mixed>
     */
    private function loadTwitchTags(User $user): array
    {
        if (! $user->access_token || ! $user->twitch_id) {
            return [];
        }

        // Refresh a stale token before fetching, exactly like every other Twitch
        // consumer (overlay render, ExpressionTagController, BotFollowageController).
        // The bot fire path authenticates on the bot.internal secret, not a user
        // session, so it never passes through EnsureValidTwitchToken middleware -
        // the refresh has to happen here. Without it an expired token 401s and
        // EVERY Twitch tag (followers_latest_user_name, channel_title, ...)
        // resolves to empty, while bot: and c: tags keep working because they
        // need no token. ensureValidToken() mutates $user in place, so the
        // fetch below uses the freshly refreshed access_token.
        if (! $this->tokens->ensureValidToken($user)) {
            Log::warning('bot_command.token_refresh_failed', ['user_id' => $user->id]);

            return [];
        }

        try {
            $data = $this->twitch->getExtendedUserData($user->access_token, $user->twitch_id);

            return $this->mapper->mapTwitchDataForTemplates($data, '');
        } catch (Throwable $e) {
            Log::warning('bot_command.twitch_fetch_failed', [
                'user_id' => $user->id,
                'error' => $e->getMessage(),
            ]);

            return [];
        }
    }
}
