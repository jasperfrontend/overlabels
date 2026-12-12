<?php

namespace App\Support;

use App\Models\BotAlias;
use App\Models\BotBuiltin;
use App\Models\BotCommand;
use App\Models\ExternalIntegration;
use App\Models\ListAppender;
use App\Models\ListMetaCommand;
use App\Models\RecipeChatTrigger;
use App\Services\ChatArt\ChatArtService;

/**
 * The one answer to "what already answers to !<name> in this channel?".
 *
 * Built-ins, Bot Commands, aliases, recipe triggers, list append commands,
 * the !list meta-command and Chat Makes Art's word all share one namespace in
 * chat. The command map
 * (BotCommandMapController) resolves a clash silently in that order, so a Bot
 * Command named `apple` used to save fine and quietly take `!apple` away from
 * an apple appender. Every save path asks here instead of checking its own
 * subset, and refuses with the same sentence.
 *
 * Rows are counted whether enabled or not: a disabled one that is switched
 * back on would collide the same way.
 */
final class CommandNames
{
    public const string BUILTIN = 'builtin';

    public const string COMMAND = 'command';

    public const string ALIAS = 'alias';

    public const string TRIGGER = 'trigger';

    public const string APPENDER = 'appender';

    public const string META = 'meta';

    public const string CHAT_ART = 'chat_art';

    /**
     * What already answers to $command for this user, as the end of a sentence
     * ("a built-in bot command"), or null when the name is free. $ignoreKind +
     * $ignoreId name the row being saved, so editing it does not clash with
     * itself.
     */
    public static function owner(int $userId, string $command, ?string $ignoreKind = null, ?int $ignoreId = null): ?string
    {
        $command = strtolower(ltrim(trim($command), '!'));
        if ($command === '') {
            return null;
        }

        // The defaults for everyone, plus the verbs of products this account
        // installed (BotBuiltin::INSTALL_ONLY rows exist only then).
        $builtin = in_array($command, array_column(BotBuiltin::DEFAULTS, 'command'), true)
            || BotBuiltin::where('user_id', $userId)->where('command', $command)->exists();
        if ($builtin) {
            return 'a built-in bot command';
        }

        if (self::taken(BotCommand::query(), $userId, $command, $ignoreKind === self::COMMAND ? $ignoreId : null)) {
            return 'one of your Bot Commands';
        }

        if (self::taken(BotAlias::query(), $userId, $command, $ignoreKind === self::ALIAS ? $ignoreId : null)) {
            return 'one of your aliases';
        }

        if (self::taken(RecipeChatTrigger::query(), $userId, $command, null)) {
            return 'a chat command from a product you installed';
        }

        $appender = ListAppender::where('user_id', $userId)
            ->where('command', $command)
            ->when($ignoreKind === self::APPENDER && $ignoreId !== null, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->with('targetList:id,slug')
            ->first();
        if ($appender) {
            $slug = $appender->targetList?->slug;

            return $slug !== null ? "your list append command for '$slug'" : 'one of your list append commands';
        }

        if ($ignoreKind !== self::META && ListMetaCommand::where('user_id', $userId)->where('command', $command)->exists()) {
            return 'the command for your list actions';
        }

        // Chat Makes Art's word lives in its integration settings (D9).
        if ($ignoreKind !== self::CHAT_ART && ExternalIntegration::where('user_id', $userId)
            ->where('service', ChatArtService::SERVICE)
            ->where('settings->command', $command)
            ->exists()) {
            return 'your Chat Makes Art command';
        }

        return null;
    }

    /**
     * The full refusal, the same wherever a name is saved.
     */
    public static function refusal(string $command, string $owner): string
    {
        $command = strtolower(ltrim(trim($command), '!'));

        return "'!$command' is already $owner. Pick a different name.";
    }

    private static function taken($query, int $userId, string $command, ?int $ignoreId): bool
    {
        return $query->where('user_id', $userId)
            ->where('command', $command)
            ->when($ignoreId !== null, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->exists();
    }
}
