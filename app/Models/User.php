<?php

namespace App\Models;

use App\Casts\EncryptedOrNull;
use Database\Factories\UserFactory;
use Eloquent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Notifications\DatabaseNotificationCollection;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Mchev\Banhammer\Models\Ban;
use Mchev\Banhammer\Traits\Bannable;

/**
 * @property int $id
 * @property string $name
 * @property string|null $twitch_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property string|null $avatar
 * @property string|null $access_token
 * @property string|null $refresh_token
 * @property Carbon|null $token_expires_at
 * @property array<array-key, mixed>|null $twitch_data
 * @property Carbon|null $eventsub_connected_at
 * @property bool $eventsub_auto_connect
 * @property Carbon|null $onboarded_at
 * @property string|null $webhook_secret
 * @property string|null $remember_token
 * @property string $role
 * @property array<string, mixed> $preferences
 * @property-read string $locale
 * @property bool $is_system_user
 * @property Carbon|null $deleted_at
 * @property-read Collection<int, AdminAuditLog> $adminAuditLogs
 * @property-read int|null $admin_audit_logs_count
 * @property-read Collection<int, Ban> $bans
 * @property-read int|null $bans_count
 * @property-read Collection<int, UserEventsubSubscription> $eventsubSubscriptions
 * @property-read int|null $eventsub_subscriptions_count
 * @property-read DatabaseNotificationCollection<int, DatabaseNotification> $notifications
 * @property-read int|null $notifications_count
 * @property-read Collection<int, OverlayAccessToken> $overlayAccessTokens
 * @property-read int|null $overlay_access_tokens_count
 * @property-read Collection<int, OverlayTemplate> $overlayTemplates
 * @property-read int|null $overlay_templates_count
 *
 * @method static Builder<static>|User banned(bool $banned = true)
 * @method static Builder<static>|User bannedByType(string $className)
 * @method static UserFactory factory($count = null, $state = [])
 * @method static Builder<static>|User newModelQuery()
 * @method static Builder<static>|User newQuery()
 * @method static Builder<static>|User notBanned()
 * @method static Builder<static>|User onlyTrashed()
 * @method static Builder<static>|User query()
 * @method static Builder<static>|User whereAccessToken($value)
 * @method static Builder<static>|User whereAvatar($value)
 * @method static Builder<static>|User whereBansMeta(string $key, $value)
 * @method static Builder<static>|User whereCreatedAt($value)
 * @method static Builder<static>|User whereDeletedAt($value)
 * @method static Builder<static>|User whereEventsubAutoConnect($value)
 * @method static Builder<static>|User whereEventsubConnectedAt($value)
 * @method static Builder<static>|User whereId($value)
 * @method static Builder<static>|User whereIsSystemUser($value)
 * @method static Builder<static>|User whereName($value)
 * @method static Builder<static>|User whereOnboardedAt($value)
 * @method static Builder<static>|User whereRefreshToken($value)
 * @method static Builder<static>|User whereRole($value)
 * @method static Builder<static>|User whereTokenExpiresAt($value)
 * @method static Builder<static>|User whereTwitchData($value)
 * @method static Builder<static>|User whereTwitchId($value)
 * @method static Builder<static>|User whereUpdatedAt($value)
 * @method static Builder<static>|User whereWebhookSecret($value)
 * @method static Builder<static>|User withTrashed(bool $withTrashed = true)
 * @method static Builder<static>|User withoutTrashed()
 *
 * @mixin Eloquent
 */
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use Bannable, HasFactory, Notifiable, SoftDeletes;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'twitch_id',
        'avatar',
        'access_token',
        'refresh_token',
        'token_expires_at',
        'twitch_data',
        'twitch_scopes',
        'eventsub_connected_at',
        'eventsub_auto_connect',
        'onboarded_at',
        'webhook_secret',
        'role',
        'preferences',
        'is_system_user',
        'bot_enabled',
        'bot_settings',
    ];

    /**
     * @var list<string>
     */
    protected $appends = ['locale', 'foreach_caps'];

    /**
     * Default values for preference keys, used by preference() as the fallback
     * when a key is missing from the jsonb column. Keep this as the single
     * source of truth for defaults.
     */
    public const array PREFERENCE_DEFAULTS = [
        'locale' => 'en-US',
        'foreach_caps' => [
            'subscribers' => 10,
            'goals' => 3,
            'followers' => 10,
            'followed' => 5,
            // Enforced CLIENT-SIDE, unlike the four above. Those slice a Twitch
            // payload in TemplateDataMapperService before the overlay ever sees
            // it; chat has no server-side array to slice, because the overlay
            // reads chat straight from Twitch. The cap is the socket's window
            // size instead, shipped in the render payload and applied by
            // useTwitchChat. It is the same promise to the user either way:
            // how many items the foreach expands to.
            //
            // 50 is the previous hardcoded window, so existing overlays are
            // unchanged. FOREACH_CAP_MAX keeps it there as a ceiling, which is
            // the measured limit rather than an arbitrary one.
            'chat' => 50,
            // Enforced on BOTH sides: the render payload slices the initial
            // window server-side, and checkins.updated deltas are upserted and
            // trimmed client-side (a broadcast carries one pin, never the
            // window - Reverb's 10 KB limit rules a full-window rebuild out).
            'checkins' => 50,
        ],
        // Chat overlay display filters. Both default to showing everything:
        // deciding for the streamer which of their chatters is worth rendering
        // is not this app's call.
        'chat_filters' => [
            'hide_commands' => false,
            'hidden_logins' => [],
        ],
        // The word Chat Plinko listens for, without its `!`. Chosen
        // per account because `!drop` is already a well-known command from
        // another chat game, and a channel running both would get two games
        // from one message.
        'plinko' => [
            'command' => 'drop',
        ],
        // Redacted messages in the Twitch Chat Overlay: `!hide <text>` draws
        // the text in the Redacted font, on the overlay only. Off until the
        // streamer turns it on - chatters hiding their words on someone's
        // stream is the streamer's call to allow.
        'chat_redact' => [
            'enabled' => false,
            'command' => 'hide',
        ],
        // The living Twitch title (LivingTitleService). `template` is what the
        // streamer wrote, `last_written` is the rendered string last sent to
        // Twitch - the comparison that keeps a re-render from writing an
        // unchanged title, and the fingerprint a channel.update is checked
        // against to tell our own echo from a dashboard edit. `paused` is set
        // when that check fails and cleared only by the streamer.
        'living_title' => [
            'enabled' => false,
            'template' => '',
            'last_written' => null,
            'written_at' => null,
            'paused' => false,
            'paused_title' => null,
            'last_error' => null,
        ],
        // Keys of one-off NudgeBar announcements this user has clicked away.
        // Server-side rather than localStorage so a nudge dismissed on the
        // desktop does not reappear on the phone - these are one-time notices,
        // and showing one twice is the whole failure mode.
        'dismissed_nudges' => [],
        // Unix seconds the dashboard last opened the "Welcome to Overlabels"
        // dialog. Null = never. See DashboardController::claimWelcomeDialog().
        'welcome_shown_at' => null,
    ];

    public const int FOREACH_CAP_MAX = 50;

    /**
     * Ceiling on hidden chat logins. The list ships in every overlay render
     * payload, so it is capped to keep that response small rather than because
     * anyone plausibly needs more.
     */
    public const int MAX_HIDDEN_LOGINS = 200;

    /**
     * A Plinko command word: what may follow the `!`. Lowercase because the
     * board matches commands case-insensitively; 25 is Twitch's login length,
     * which no command needs to beat.
     */
    public const string PLINKO_COMMAND_PATTERN = '/^[a-z0-9_]{1,25}$/';

    /** The redact command word follows the same rule as the Plinko word. */
    public const string CHAT_REDACT_COMMAND_PATTERN = self::PLINKO_COMMAND_PATTERN;

    /**
     * Ceiling on remembered nudge dismissals. The list ships as a shared Inertia
     * prop on every page, and there will never be anywhere near this many
     * nudges - the cap is only here so the endpoint cannot grow the row without
     * bound.
     */
    public const int MAX_DISMISSED_NUDGES = 100;

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'webhook_secret',
        'access_token',
        'refresh_token',
        'token_expires_at',
        // A persistent-login credential. HandleInertiaRequests uses an explicit
        // allowlist so it cannot leak there, but any other place that serialises
        // a whole User would otherwise hand it out.
        'remember_token',
        // Notifications to Discord (Part N, N5): posting rights to a channel.
        'discord_webhook_url',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            // Encrypted at rest, same as BotToken's tokens. EncryptedOrNull
            // rather than Laravel's `encrypted` so a value written as plaintext
            // by an old container mid-deploy reads as "no token" and sends the
            // user through re-authorization, instead of throwing on every read.
            'access_token' => EncryptedOrNull::class,
            'refresh_token' => EncryptedOrNull::class,
            // A credential too: anyone holding it can post into that channel.
            'discord_webhook_url' => EncryptedOrNull::class,
            'discord_webhook_failed_at' => 'datetime',
            'token_expires_at' => 'datetime',
            'eventsub_connected_at' => 'datetime',
            'eventsub_auto_connect' => 'boolean',
            'onboarded_at' => 'datetime',
            'twitch_data' => 'array',
            'twitch_scopes' => 'array',
            'bot_settings' => 'array',
            'preferences' => 'array',
            'is_system_user' => 'boolean',
            'alerts_overlay_live_at' => 'datetime',
            'twitch_followers_checked_at' => 'datetime',
        ];
    }

    /**
     * There is no password. Accounts are Twitch logins and the column was
     * dropped in April 2026.
     *
     * The session guard bakes a HMAC of this value into the remember cookie so
     * that a password change invalidates old cookies, and since Laravel 13.33
     * (framework PRs 61386 and 61532) it refuses to recall a user unless the
     * value is a string - null means "do not remember". That silently turned
     * every remember cookie off on September 24th 2026, and the login page
     * was back after 120 idle minutes. An empty string is what the cookie
     * already carried (null coerced through hash_hmac), so cookies issued
     * before this override stay valid. Logout still cycles the token.
     */
    public function getAuthPassword(): string
    {
        return '';
    }

    public function getBotSetting(string $key, mixed $default = null): mixed
    {
        return $this->bot_settings[$key] ?? $default;
    }

    public function setBotSetting(string $key, mixed $value): void
    {
        $settings = $this->bot_settings ?? [];
        $settings[$key] = $value;
        $this->bot_settings = $settings;
        $this->save();
    }

    /**
     * Read a preference by dot-notated key. Falls back to PREFERENCE_DEFAULTS,
     * then to the explicit $default.
     */
    public function preference(string $key, mixed $default = null): mixed
    {
        $value = data_get($this->preferences ?? [], $key);

        if ($value !== null) {
            return $value;
        }

        $fallback = data_get(self::PREFERENCE_DEFAULTS, $key);

        return $fallback ?? $default;
    }

    /**
     * Write a preference by dot-notated key. Does not persist — caller saves.
     */
    public function setPreference(string $key, mixed $value): self
    {
        $preferences = $this->preferences ?? [];
        data_set($preferences, $key, $value);
        $this->preferences = $preferences;

        return $this;
    }

    /**
     * Locale accessor — reads from preferences->locale, falls back to en-US.
     * Kept as a top-level attribute (via $appends) so frontend callers like
     * page.props.auth.user.locale keep working unchanged after the migration.
     */
    public function getLocaleAttribute(): string
    {
        return (string) $this->preference('locale', 'en-US');
    }

    /**
     * Per-user foreach caps merged with defaults and clamped to FOREACH_CAP_MAX.
     */
    public function foreachCaps(): array
    {
        $defaults = self::PREFERENCE_DEFAULTS['foreach_caps'];
        $stored = (array) ($this->preference('foreach_caps') ?? []);
        $merged = array_merge($defaults, array_intersect_key($stored, $defaults));

        foreach ($merged as $key => $value) {
            $merged[$key] = max(1, min(self::FOREACH_CAP_MAX, (int) $value));
        }

        return $merged;
    }

    /**
     * Chat overlay display filters, merged with defaults and normalised.
     *
     * Deliberately NOT in $appends, unlike locale and foreach_caps. Those are
     * harmless anywhere a User gets serialised; a list of logins the streamer
     * has chosen to hide is not, and appending it would leak it into every
     * incidental serialisation. Callers ask for it explicitly: the chat
     * settings page, the chat designer, and the overlay render payload.
     *
     * @return array{hide_commands: bool, hidden_logins: list<string>}
     */
    public function chatFilters(): array
    {
        $defaults = self::PREFERENCE_DEFAULTS['chat_filters'];
        $stored = (array) ($this->preference('chat_filters') ?? []);

        $logins = collect($stored['hidden_logins'] ?? $defaults['hidden_logins'])
            ->map(fn ($login) => strtolower(trim((string) $login)))
            ->filter()
            ->unique()
            ->take(self::MAX_HIDDEN_LOGINS)
            ->values()
            ->all();

        return [
            'hide_commands' => (bool) ($stored['hide_commands'] ?? $defaults['hide_commands']),
            'hidden_logins' => $logins,
        ];
    }

    /**
     * The Plinko command word, without its `!`. A stored value that no longer
     * passes the pattern falls back to the default rather than shipping a word
     * the board could never match.
     */
    public function plinkoCommand(): string
    {
        $stored = strtolower(trim((string) $this->preference('plinko.command')));

        return preg_match(self::PLINKO_COMMAND_PATTERN, $stored) === 1
            ? $stored
            : self::PREFERENCE_DEFAULTS['plinko']['command'];
    }

    /**
     * The redacted-messages setting, merged with defaults. A stored word that
     * no longer passes the pattern falls back to the default, like the Plinko
     * word. Not in $appends, for the reason chatFilters() is not.
     *
     * @return array{enabled: bool, command: string}
     */
    public function chatRedact(): array
    {
        $defaults = self::PREFERENCE_DEFAULTS['chat_redact'];
        $stored = (array) ($this->preference('chat_redact') ?? []);
        $command = strtolower(trim((string) ($stored['command'] ?? '')));

        return [
            'enabled' => (bool) ($stored['enabled'] ?? $defaults['enabled']),
            'command' => preg_match(self::CHAT_REDACT_COMMAND_PATTERN, $command) === 1 ? $command : $defaults['command'],
        ];
    }

    /** The word the chat overlay redacts on, or null while the feature is off. */
    public function chatRedactCommand(): ?string
    {
        $setting = $this->chatRedact();

        return $setting['enabled'] ? $setting['command'] : null;
    }

    /**
     * The living title settings and its write bookkeeping, merged with
     * defaults and cast. Not in $appends for the same reason chatFilters()
     * is not: the settings page and the sync job ask for it, nothing else
     * needs it.
     *
     * @return array{enabled: bool, template: string, last_written: ?string, written_at: ?int, paused: bool, paused_title: ?string, last_error: ?string}
     */
    public function livingTitle(): array
    {
        $defaults = self::PREFERENCE_DEFAULTS['living_title'];
        $stored = (array) ($this->preference('living_title') ?? []);

        $string = fn (string $key): ?string => isset($stored[$key]) && $stored[$key] !== '' ? (string) $stored[$key] : null;

        return [
            'enabled' => (bool) ($stored['enabled'] ?? $defaults['enabled']),
            'template' => (string) ($stored['template'] ?? $defaults['template']),
            'last_written' => $string('last_written'),
            'written_at' => isset($stored['written_at']) ? (int) $stored['written_at'] : null,
            'paused' => (bool) ($stored['paused'] ?? $defaults['paused']),
            'paused_title' => $string('paused_title'),
            'last_error' => $string('last_error'),
        ];
    }

    /**
     * Accessor exposing foreachCaps() as a top-level attribute so Inertia shares
     * and $user->only(['foreach_caps']) pick it up without extra plumbing.
     */
    public function getForeachCapsAttribute(): array
    {
        return $this->foreachCaps();
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    /**
     * A viewer who logged in only to design their own duck (Duck Designer):
     * Twitch login with no scopes, no streamer setup, and nothing in the app
     * beyond the duck pages (RestrictDuckDesigners). Logging in as a streamer
     * later upgrades the row to `user` and keeps the ducks.
     */
    public const ROLE_DUCK_DESIGNER = 'duck_designer';

    public function isDuckDesigner(): bool
    {
        return $this->role === self::ROLE_DUCK_DESIGNER;
    }

    /** @return HasMany<DuckDesign, $this> */
    public function duckDesigns(): HasMany
    {
        return $this->hasMany(DuckDesign::class);
    }

    public function isGhostUser(): bool
    {
        return $this->is_system_user === true;
    }

    public static function ghostUser(): self
    {
        return static::where('twitch_id', 'GHOST_USER')->firstOrFail();
    }

    public function overlayAccessTokens(): User|HasMany
    {
        return $this->hasMany(OverlayAccessToken::class);
    }

    public function overlayTemplates(): User|HasMany
    {
        return $this->hasMany(OverlayTemplate::class, 'owner_id');
    }

    /**
     * The account's Alerts overlay: the static overlay untargeted alerts
     * render in once OBS has loaded it. See App\Services\Alerts\AlertsOverlay.
     */
    public function alertsOverlay(): BelongsTo
    {
        return $this->belongsTo(OverlayTemplate::class, 'alerts_overlay_id');
    }

    public function eventsubSubscriptions(): User|HasMany
    {
        return $this->hasMany(UserEventsubSubscription::class);
    }

    public function adminAuditLogs(): HasMany
    {
        return $this->hasMany(AdminAuditLog::class, 'admin_id');
    }

    public function streamState(): HasOne
    {
        return $this->hasOne(StreamState::class);
    }

    public function botBuiltins(): HasMany
    {
        return $this->hasMany(BotBuiltin::class);
    }

    public function streamSessions(): HasMany
    {
        return $this->hasMany(StreamSession::class);
    }

    public function isEventSubConnected(): bool
    {
        return $this->eventsub_connected_at !== null;
    }

    public function hasActiveEventSubSubscriptions(): bool
    {
        return $this->eventsubSubscriptions()
            ->where('status', 'enabled')
            ->exists();
    }

    public function isOnboarded(): bool
    {
        return $this->onboarded_at !== null;
    }

    public function hasAlertMappings(): bool
    {
        return EventTemplateMapping::where('user_id', $this->id)->exists();
    }
}
