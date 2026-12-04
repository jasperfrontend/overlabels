<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

class BotBuiltin extends Model
{
    protected $fillable = [
        'user_id',
        'command',
        'permission_level',
        'enabled',
    ];

    protected $casts = [
        'enabled' => 'boolean',
    ];

    /** Valid Twitch chat permission tiers, least to most privileged. */
    public const array PERMISSION_LEVELS = [
        'everyone',
        'subscriber',
        'vip',
        'moderator',
        'broadcaster',
    ];

    /**
     * Who a builtin belongs to. A streamer owns most of them and may switch
     * them off or move their tier; the other two kinds are frozen, and the
     * distinction mirrors `source_managed` on OverlayControl - the write path
     * refuses them rather than the UI merely hiding the knob.
     *
     * OWNER_PRODUCT  a product installed the command and reads its own
     *                settings (Chat Tower's !stack takes its cooldown from the
     *                integration). Letting the streamer disable one breaks the
     *                product they just installed, in a place that looks
     *                unrelated to it.
     * OWNER_PLATFORM the platform's own escape hatches. !enablecontrols and
     *                !disablecontrols flip `controls_enabled`, the master
     *                switch for every chat control command, so disabling the
     *                pair would strand that switch with no chat route back.
     */
    public const string OWNER_USER = 'user';

    public const string OWNER_PRODUCT = 'product';

    public const string OWNER_PLATFORM = 'overlabels';

    /**
     * Default commands seeded when a user opts into the bot.
     * Bot-side has the response templates; we only store which commands exist
     * and the minimum permission tier required to invoke them.
     *
     * `owner` (and `service`, for a product's commands) is declared HERE and
     * never stored: it is a property of the verb, identical for every account,
     * so there is no column and adding a builtin stays two edits - this list
     * and a backfill migration for accounts that already exist.
     */
    public const array DEFAULTS = [
        ['command' => 'control', 'permission_level' => 'everyone', 'owner' => self::OWNER_USER],
        ['command' => 'set', 'permission_level' => 'moderator', 'owner' => self::OWNER_USER],
        ['command' => 'increment', 'permission_level' => 'moderator', 'owner' => self::OWNER_USER],
        ['command' => 'decrement', 'permission_level' => 'moderator', 'owner' => self::OWNER_USER],
        ['command' => 'reset', 'permission_level' => 'broadcaster', 'owner' => self::OWNER_USER],
        ['command' => 'enable', 'permission_level' => 'moderator', 'owner' => self::OWNER_USER],
        ['command' => 'disable', 'permission_level' => 'moderator', 'owner' => self::OWNER_USER],
        ['command' => 'toggle', 'permission_level' => 'moderator', 'owner' => self::OWNER_USER],
        ['command' => 'enablecontrols', 'permission_level' => 'broadcaster', 'owner' => self::OWNER_PLATFORM],
        ['command' => 'disablecontrols', 'permission_level' => 'broadcaster', 'owner' => self::OWNER_PLATFORM],
        // Platform-owned and everyone-tier, both deliberately. This is the only
        // chat route a viewer has to ask Overlabels to delete them, so a channel
        // must not be able to switch it off or raise it above their tier.
        ['command' => 'forgetme', 'permission_level' => 'everyone', 'owner' => self::OWNER_PLATFORM],
        // The way back from !forgetme, frozen for the same reason: a channel
        // closing it would turn one bad moment into a lifelong lockout.
        ['command' => 'unforgetme', 'permission_level' => 'everyone', 'owner' => self::OWNER_PLATFORM],
        ['command' => 'ol', 'permission_level' => 'moderator', 'owner' => self::OWNER_USER],
        ['command' => 'followage', 'permission_level' => 'everyone', 'owner' => self::OWNER_USER],
        ['command' => 'accountage', 'permission_level' => 'everyone', 'owner' => self::OWNER_USER],
        ['command' => 'ping', 'permission_level' => 'moderator', 'owner' => self::OWNER_USER],
        ['command' => 'checkin', 'permission_level' => 'everyone', 'owner' => self::OWNER_PRODUCT, 'service' => 'checkin'],
        ['command' => 'stack', 'permission_level' => 'everyone', 'owner' => self::OWNER_PRODUCT, 'service' => 'tower'],
        ['command' => 'tower', 'permission_level' => 'everyone', 'owner' => self::OWNER_PRODUCT, 'service' => 'tower'],
    ];

    /**
     * Seed the default command set for a user. Idempotent - pre-existing
     * rows (same user_id + command) are preserved as-is.
     */
    public static function seedDefaults(User $user): void
    {
        foreach (self::DEFAULTS as $def) {
            static::firstOrCreate(
                ['user_id' => $user->id, 'command' => $def['command']],
                ['permission_level' => $def['permission_level'], 'enabled' => true],
            );
        }
    }

    /**
     * Product builtins that exist ONLY for streamers who installed the product,
     * created by installFor() and removed by uninstallFor(). Deliberately NOT in
     * DEFAULTS, for two reasons that both come from the words being generic:
     *
     *  - DEFAULTS is seeded for every bot user, and a builtin outranks the
     *    streamer's own custom command of the same name in the command map. A
     *    channel with its own `!pop` would lose it to a game it never installed.
     *  - DEFAULTS is also the reserved-word list (BotCommandValidator,
     *    BotAliasValidator), so nobody could ever make their own `!pop` again.
     *
     * Duck'n Quack's three verbs, decided 2026-11-28 while building M6. The
     * two-edit rule (DEFAULTS + backfill) does not apply: no account has the
     * product when it ships, and an install is what creates the rows.
     */
    public const array INSTALL_ONLY = [
        ['command' => 'duck', 'permission_level' => 'everyone', 'owner' => self::OWNER_PRODUCT, 'service' => 'ducks'],
        ['command' => 'pop', 'permission_level' => 'everyone', 'owner' => self::OWNER_PRODUCT, 'service' => 'ducks'],
        ['command' => 'quack', 'permission_level' => 'everyone', 'owner' => self::OWNER_PRODUCT, 'service' => 'ducks'],
        // A minted duck's card in chat (Part D, E5); backfilled to existing installs.
        ['command' => 'myduck', 'permission_level' => 'everyone', 'owner' => self::OWNER_PRODUCT, 'service' => 'ducks'],
        ['command' => 'showduck', 'permission_level' => 'everyone', 'owner' => self::OWNER_PRODUCT, 'service' => 'ducks'],
    ];

    /** Every table a streamer can claim a command name in; builtins outrank all of them in the command map. */
    private const USER_OWNED_TABLES = [
        'bot_commands',
        'bot_aliases',
        'recipe_chat_triggers',
        'list_appenders',
        'list_meta_commands',
    ];

    /** The DEFAULTS or INSTALL_ONLY entry for a command, or null for a verb we no longer ship. */
    public static function declaration(string $command): ?array
    {
        foreach ([...self::DEFAULTS, ...self::INSTALL_ONLY] as $def) {
            if ($def['command'] === $command) {
                return $def;
            }
        }

        return null;
    }

    /**
     * Give a streamer a product's install-only builtins. A name the streamer
     * already uses for a command of their own is skipped, so their command
     * keeps working; the product's settings page can say so. Idempotent.
     *
     * @return list<string> the commands skipped because the streamer already uses the name
     */
    public static function installFor(User $user, string $service): array
    {
        $skipped = [];
        foreach (self::INSTALL_ONLY as $def) {
            if (($def['service'] ?? null) !== $service) {
                continue;
            }
            if (self::claimedByUser($user, $def['command'])) {
                $skipped[] = $def['command'];

                continue;
            }
            static::firstOrCreate(
                ['user_id' => $user->id, 'command' => $def['command']],
                ['permission_level' => $def['permission_level'], 'enabled' => true],
            );
        }

        return $skipped;
    }

    /** Take a product's install-only builtins away again (an uninstall). */
    public static function uninstallFor(User $user, string $service): void
    {
        $commands = array_column(array_filter(self::INSTALL_ONLY, fn ($d) => ($d['service'] ?? null) === $service), 'command');
        static::where('user_id', $user->id)->whereIn('command', $commands)->delete();
    }

    private static function claimedByUser(User $user, string $command): bool
    {
        foreach (self::USER_OWNED_TABLES as $table) {
            if (DB::table($table)->where('user_id', $user->id)->where('command', $command)->exists()) {
                return true;
            }
        }

        return false;
    }

    /**
     * A row whose command is no longer declared is a leftover from a removed
     * verb (the six Chat Castle ones, say). It belongs to the streamer: the
     * bot already drops it, and nothing is protecting it.
     */
    public static function ownerOf(string $command): string
    {
        return self::declaration($command)['owner'] ?? self::OWNER_USER;
    }

    /** The integration a product's command belongs to, null for anything else. */
    public static function serviceOf(string $command): ?string
    {
        return self::declaration($command)['service'] ?? null;
    }

    public static function isEditable(string $command): bool
    {
        return self::ownerOf($command) === self::OWNER_USER;
    }

    public function owner(): string
    {
        return self::ownerOf($this->command);
    }

    public function service(): ?string
    {
        return self::serviceOf($this->command);
    }

    public function editable(): bool
    {
        return self::isEditable($this->command);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
