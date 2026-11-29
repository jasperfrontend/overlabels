<?php

namespace App\Services\Bot;

use App\Models\BotAlias;
use App\Models\BotBuiltin;
use App\Models\BotCommand;
use App\Models\User;
use App\Services\Ducks\DuckService;
use App\Services\LivingTitleService;
use App\Services\OverloadReports\BusyStretch;
use Illuminate\Validation\ValidationException;

/**
 * Backs the `!ol <subverb>` chat-admin meta-command. The bot relays a
 * structured payload here; we mutate the user's commands / aliases /
 * options and return a single chat-ready reply string. The controller is
 * responsible for queueing that reply into bot_chat_outbox.
 *
 * All paths return prose-y replies because chat doesn't render structured
 * errors. Validation failures get flattened into one human-readable line
 * (multiple field errors joined by " - "); the bot speaks it verbatim.
 *
 * Naming convention used inside replies: commands are shown with their `!`
 * prefix ("!w") so the streamer can copy-paste from chat into a follow-up
 * command without thinking about it.
 */
readonly class BotChatAdminService
{
    public function __construct(
        private BotCommandValidator $exprValidator,
        private BotAliasValidator $aliasValidator,
        private BotCounterService $counters,
        private LivingTitleService $titles,
        private DuckService $ducks,
    ) {}

    /**
     * Trailing clause naming any counters a save just created. Empty string
     * when none, so the caller can concatenate unconditionally.
     *
     * @param  array<int,string>  $created
     */
    private function describeCounters(array $created): string
    {
        if ($created === []) {
            return '';
        }

        return ' - started counter'.(count($created) > 1 ? 's' : '').' '.implode(', ', $created).' at 0';
    }

    /**
     * @param  array<string,mixed>  $payload
     *                                        Required keys depend on (subject, action). The bot is the only caller;
     *                                        its handler shapes the payload, so we trust the structure but still
     *                                        null-coalesce for safety.
     */
    public function dispatch(User $owner, array $payload): string
    {
        $subject = (string) ($payload['subject'] ?? '');
        $action = (string) ($payload['action'] ?? '');

        return match ("$subject:$action") {
            'cmd:add' => $this->cmdAdd($owner, $payload),
            'cmd:edit' => $this->cmdEdit($owner, $payload),
            'cmd:delete' => $this->cmdDelete($owner, $payload),
            'cmd:options' => $this->cmdOptions($owner, $payload),
            'alias:add' => $this->aliasAdd($owner, $payload),
            'alias:edit' => $this->aliasEdit($owner, $payload),
            'alias:delete' => $this->aliasDelete($owner, $payload),
            'alias:options' => $this->aliasOptions($owner, $payload),
            'list:' => $this->listAll($owner, $payload),
            'help:' => $this->showHelp($payload),
            'title:set' => $this->titleSet($owner, $payload),
            'title:show' => $this->titleShow($owner),
            'title:resume' => $this->titleResume($owner),
            'title:off' => $this->titleOff($owner),
            'report:stop' => $this->reportStop($owner),
            'duck:start' => $this->ducks->adminStart($owner),
            'duck:stop' => $this->ducks->adminStop($owner),
            'duck:reset' => $this->ducks->adminReset($owner),
            'duck:reload' => $this->ducks->adminReload($owner),
            'duck:disable' => $this->ducks->adminSetEnabled($owner, false),
            'duck:enable' => $this->ducks->adminSetEnabled($owner, true),
            'duck:spawn' => $this->ducks->adminSpawn($owner, (string) ($payload['payload'] ?? '')),
            'duck:options' => $this->ducks->adminOptions($owner, (string) ($payload['payload'] ?? '')),
            default => match ($subject) {
                'title' => 'do you mean !ol title [set, show, resume, off]',
                'report' => 'do you mean !ol report stop',
                'duck' => 'do you mean !ol duck [start, stop, reset, reload, spawn, options, disable, enable]',
                default => 'unknown !ol command - try !ol help',
            },
        };
    }

    // ------- title (the living Twitch title) -------

    /**
     * `!ol title set <text>` saves the text as the title template, exactly as
     * the settings page would: same save gate, same immediate render. A bare
     * `!title` would collide with StreamElements, WizeBot and Fossabot, which
     * is why this lives behind `!ol`. Mods can set it - they can in the
     * Twitch dashboard too.
     */
    private function titleSet(User $owner, array $payload): string
    {
        $template = trim((string) ($payload['payload'] ?? ''));

        if ($template === '') {
            return 'usage: !ol title set <text> - tags work: !ol title set Road to 2K | [[[followers_total]]] followers';
        }

        $problem = $this->titles->problem($template);

        if ($problem !== null) {
            return 'error: '.$problem;
        }

        $this->titles->apply($owner, [
            'enabled' => true,
            'template' => $template,
            'paused' => false,
            'paused_title' => null,
            'last_error' => null,
            'last_written' => null,
        ]);

        $this->titles->schedule($owner, 0);

        $rendered = $this->titles->preview($owner, $template);
        $reply = 'title template saved, rendering as: '.$rendered['resolved'];

        if ($rendered['truncated']) {
            $reply .= ' (cut at '.LivingTitleService::MAX_LENGTH.' characters)';
        }

        if (! $this->titles->hasScope($owner)) {
            $reply .= ' - Twitch has not allowed Overlabels to change your title yet, reauthorize once at https://overlabels.com/settings/title';
        }

        return $reply;
    }

    private function titleShow(User $owner): string
    {
        $settings = $owner->livingTitle();

        if ($settings['template'] === '') {
            return 'no title template yet - !ol title set <text>';
        }

        $reply = 'title template: '.$settings['template'];

        if (! $settings['enabled']) {
            $reply .= ' (off)';
        } elseif ($settings['paused']) {
            $reply .= ' (paused - the title was changed on Twitch, !ol title resume to take over again)';
        }

        if ($settings['last_written'] !== null) {
            $reply .= ' - last written to Twitch: '.$settings['last_written'];
        }

        return $reply;
    }

    private function titleResume(User $owner): string
    {
        $settings = $owner->livingTitle();

        if (! $settings['enabled']) {
            return 'title updates are off - !ol title set <text> to start them';
        }

        if (! $settings['paused']) {
            return 'title is not paused';
        }

        $this->titles->resume($owner);

        return 'title resumed, Twitch updates within a few seconds';
    }

    private function titleOff(User $owner): string
    {
        if (! $owner->livingTitle()['enabled']) {
            return 'title updates are already off';
        }

        $this->titles->apply($owner, [
            'enabled' => false,
            'paused' => false,
            'paused_title' => null,
            'last_written' => null,
        ]);

        return 'title updates off - the title stays as it is on Twitch';
    }

    // ------- report (the Overlabels Overload Report) -------

    /**
     * `!ol report stop` switches Overload Reports off, exactly as the
     * settings page's switch would (#345). The one opt-out from chat: the way
     * back is the settings page, so chat cannot flip it on and off.
     */
    private function reportStop(User $owner): string
    {
        if (! BusyStretch::settings($owner)['enabled']) {
            return 'Overload Reports are already off - switch them back on at https://overlabels.com/settings/overload-report';
        }

        $owner->setPreference('overload_report.enabled', false)->save();
        BusyStretch::forget($owner->id);

        return 'Overload Reports are off - switch them back on at https://overlabels.com/settings/overload-report';
    }

    // ------- cmd (Bot Commands) -------

    private function cmdAdd(User $owner, array $payload): string
    {
        $name = $this->stripBang($payload['name'] ?? '');
        $body = trim((string) ($payload['payload'] ?? ''));

        try {
            $data = $this->exprValidator->validateAndNormalize($owner->id, [
                'command' => $name,
                'reply' => $body,
                'permission_level' => 'everyone',
                'cooldown_seconds' => 0,
                'enabled' => true,
                'hidden' => false,
            ]);

            BotCommand::create([
                'user_id' => $owner->id,
                ...$data,
            ]);

            // Provisioning here is a convenience, not the guarantee - bump()
            // provisions too, so the command works even if the control is later
            // deleted. Doing it now means the counter shows up in the UI right
            // away and the reply can confirm it, which is the whole reason a
            // streamer can set this up mid-stream without leaving chat.
            $created = $this->counters->provision($owner, $data['reply']);

            return "added !{$data['command']}".$this->describeCounters($created);
        } catch (ValidationException $e) {
            return $this->formatValidationError($e);
        }
    }

    private function cmdEdit(User $owner, array $payload): string
    {
        $name = $this->stripBang($payload['name'] ?? '');
        $body = trim((string) ($payload['payload'] ?? ''));

        $existing = BotCommand::where('user_id', $owner->id)
            ->where('command', $name)
            ->first();
        if (! $existing) {
            return "no command named !$name to edit";
        }

        try {
            $data = $this->exprValidator->validateAndNormalize($owner->id, [
                'command' => $existing->command,
                'reply' => $body,
                'permission_level' => $existing->permission_level,
                'cooldown_seconds' => $existing->cooldown_seconds,
                'enabled' => $existing->enabled,
                'hidden' => $existing->hidden,
            ], $existing);

            $existing->update($data);

            $created = $this->counters->provision($owner, $data['reply']);

            return "updated !{$existing->command}".$this->describeCounters($created);
        } catch (ValidationException $e) {
            return $this->formatValidationError($e);
        }
    }

    private function cmdDelete(User $owner, array $payload): string
    {
        $name = $this->stripBang($payload['name'] ?? '');

        $existing = BotCommand::where('user_id', $owner->id)
            ->where('command', $name)
            ->first();
        if (! $existing) {
            return "no command named !$name to delete";
        }

        $existing->delete();

        return "deleted !$name";
    }

    private function cmdOptions(User $owner, array $payload): string
    {
        $name = $this->stripBang($payload['name'] ?? '');
        $option = strtolower(trim((string) ($payload['option'] ?? '')));
        $rawValue = trim((string) ($payload['value'] ?? ''));

        $existing = BotCommand::where('user_id', $owner->id)
            ->where('command', $name)
            ->first();
        if (! $existing) {
            return "no command named !$name";
        }

        return $this->applyOption(
            $existing,
            $option,
            $rawValue,
            label: "!$name",
        );
    }

    // ------- alias (Bot Aliases) -------

    private function aliasAdd(User $owner, array $payload): string
    {
        $name = $this->stripBang($payload['name'] ?? '');
        $target = trim((string) ($payload['payload'] ?? ''));

        try {
            $data = $this->aliasValidator->validateAndNormalize($owner->id, [
                'command' => $name,
                'target_template' => $target,
                'permission_level' => 'moderator',
                'cooldown_seconds' => 0,
                'enabled' => true,
                'hidden' => false,
            ]);

            BotAlias::create([
                'user_id' => $owner->id,
                ...$data,
            ]);

            return "added alias !{$data['command']} -> !{$data['target_template']}";
        } catch (ValidationException $e) {
            return $this->formatValidationError($e);
        }
    }

    private function aliasEdit(User $owner, array $payload): string
    {
        $name = $this->stripBang($payload['name'] ?? '');
        $target = trim((string) ($payload['payload'] ?? ''));

        $existing = BotAlias::where('user_id', $owner->id)
            ->where('command', $name)
            ->first();
        if (! $existing) {
            return "no alias named !$name to edit";
        }

        try {
            $data = $this->aliasValidator->validateAndNormalize($owner->id, [
                'command' => $existing->command,
                'target_template' => $target,
                'permission_level' => $existing->permission_level,
                'cooldown_seconds' => $existing->cooldown_seconds,
                'enabled' => $existing->enabled,
                'hidden' => $existing->hidden,
            ], $existing);

            $existing->update($data);

            return "updated alias !{$existing->command} -> !{$existing->target_template}";
        } catch (ValidationException $e) {
            return $this->formatValidationError($e);
        }
    }

    private function aliasDelete(User $owner, array $payload): string
    {
        $name = $this->stripBang($payload['name'] ?? '');

        $existing = BotAlias::where('user_id', $owner->id)
            ->where('command', $name)
            ->first();
        if (! $existing) {
            return "no alias named !$name to delete";
        }

        $existing->delete();

        return "deleted alias !$name";
    }

    private function aliasOptions(User $owner, array $payload): string
    {
        $name = $this->stripBang($payload['name'] ?? '');
        $option = strtolower(trim((string) ($payload['option'] ?? '')));
        $rawValue = trim((string) ($payload['value'] ?? ''));

        $existing = BotAlias::where('user_id', $owner->id)
            ->where('command', $name)
            ->first();
        if (! $existing) {
            return "no alias named !$name";
        }

        return $this->applyOption(
            $existing,
            $option,
            $rawValue,
            label: "alias !$name",
        );
    }

    // ------- list / help -------

    /**
     * `!ol list` with no filter returns commands + aliases; `!ol list cmd`
     * or `!ol list alias` filters one. Twitch caps chat at 500 chars; we
     * truncate with a "..." tail rather than splitting across messages.
     */
    private function listAll(User $owner, array $payload): string
    {
        $filter = strtolower(trim((string) ($payload['name'] ?? '')));

        $parts = [];

        if ($filter === '' || $filter === 'cmd') {
            $exprs = BotCommand::where('user_id', $owner->id)
                ->orderBy('command')
                ->pluck('command')
                ->map(fn (string $c) => "!$c")
                ->all();
            if (! empty($exprs)) {
                $parts[] = 'commands: '.implode(' ', $exprs);
            }
        }

        if ($filter === '' || $filter === 'alias') {
            $aliases = BotAlias::where('user_id', $owner->id)
                ->orderBy('command')
                ->pluck('command')
                ->map(fn (string $c) => "!$c")
                ->all();
            if (! empty($aliases)) {
                $parts[] = 'aliases: '.implode(' ', $aliases);
            }
        }

        if (empty($parts)) {
            return $filter === '' ? 'no custom commands yet - try !ol help' : "no $filter yet";
        }

        $reply = implode(' | ', $parts);

        return mb_strlen($reply) > 480 ? mb_substr($reply, 0, 477).'...' : $reply;
    }

    private function showHelp(array $payload): string
    {
        $topic = strtolower(trim((string) ($payload['name'] ?? '')));

        return match ($topic) {
            'cmd' => '!ol cmd add|edit|delete|options <name> [payload]. example: !ol cmd add lol HAHA',
            'alias' => '!ol alias add|edit|delete|options <name> [target]. example: !ol alias add w !inc wins {1}',
            'options' => 'options: cooldown <secs> | permission everyone|sub|vip|mod|broadcaster | enabled true|false | hidden true|false | destroy <hours> (0 cancels, cmd only)',
            'tags' => 'random: [[[rand:0-69]]] (two whole numbers, low to high). counting: [[[counter:wins]]] adds 1 each time the command runs and shows the total - use [[[c:wins]]] to show it without adding.',
            'title' => '!ol title set <text> keeps your Twitch title true to a template, tags included. !ol title show | resume | off. example: !ol title set Road to 2K | [[[followers_total]]] followers',
            'report' => '!ol report stop switches Overload Reports off. Switch them back on at https://overlabels.com/settings/overload-report',
            default => '!ol cmd <add|edit|delete|options> ; !ol alias <add|edit|delete|options> ; !ol title <set|show|resume|off> ; !ol report stop ; !ol list ; !ol help <cmd|alias|options|tags|title|report>',
        };
    }

    // ------- option dispatch (shared expr/alias) -------

    /**
     * Applies a single option to an existing command or alias. Returns a
     * chat reply describing what happened, including for failed lookups so
     * the streamer sees why nothing changed.
     */
    private function applyOption(BotCommand|BotAlias $row, string $option, string $rawValue, string $label): string
    {
        $option = $this->canonicalOption($option);

        switch ($option) {
            case 'cooldown':
                if (! is_numeric($rawValue)) {
                    return 'cooldown must be a number 0-86400';
                }
                $n = (int) $rawValue;
                if ($n < 0 || $n > 86400) {
                    return 'cooldown must be between 0 and 86400 seconds';
                }
                $row->update(['cooldown_seconds' => $n]);

                return "$label cooldown is now {$n}s";

            case 'permission':
                $level = $this->canonicalPermissionLevel($rawValue);
                if ($level === null) {
                    return 'permission must be one of: everyone, sub, vip, mod, broadcaster';
                }
                $row->update(['permission_level' => $level]);

                return "permission on $label is now $level";

            case 'enabled':
                $bool = $this->parseBoolean($rawValue);
                if ($bool === null) {
                    return 'enabled must be true or false';
                }
                $row->update(['enabled' => $bool]);

                return "command $label is now ".($bool ? 'enabled' : 'disabled');

            case 'hidden':
                $bool = $this->parseBoolean($rawValue);
                if ($bool === null) {
                    return 'hidden must be true or false';
                }
                $row->update(['hidden' => $bool]);

                return "command $label is now ".($bool ? 'hidden' : 'visible').' in !commands listings';

            case 'destroy':
                // Self-destruct timer. Commands only - aliases have no
                // destroy_at column and the friend's use case is temporary
                // commands. Whole hours, 1-8760 (one year); 0 cancels.
                if ($row instanceof BotAlias) {
                    return 'destroy only works on commands, not aliases';
                }
                if (! ctype_digit($rawValue)) {
                    return 'destroy must be a whole number of hours (0 to cancel, max 8760)';
                }
                $hours = (int) $rawValue;
                if ($hours === 0) {
                    $row->update(['destroy_at' => null]);

                    return "destroy timer on $label cancelled";
                }
                if ($hours > 8760) {
                    return 'destroy must be between 1 and 8760 hours';
                }
                $row->update(['destroy_at' => now()->addHours($hours)]);

                return "$label will be destroyed in {$hours}h from now";

            default:
                return 'unknown option - try !ol help options';
        }
    }

    // ------- value parsing helpers -------

    private function canonicalOption(string $raw): string
    {
        return match ($raw) {
            'cd', 'cooldown_seconds' => 'cooldown',
            'perm', 'permission_level' => 'permission',
            'enable', 'enabled' => 'enabled',
            'hide', 'hidden' => 'hidden',
            'selfdestruct', 'self_destruct', 'kill', 'destroy_at' => 'destroy',
            default => $raw,
        };
    }

    /**
     * Map short forms to the canonical BotBuiltin::PERMISSION_LEVELS values.
     * Returns null for anything we don't recognise.
     */
    private function canonicalPermissionLevel(string $raw): ?string
    {
        $key = strtolower(trim($raw));

        $map = [
            'everyone' => 'everyone',
            'all' => 'everyone',
            'sub' => 'subscriber',
            'subs' => 'subscriber',
            'subscriber' => 'subscriber',
            'vip' => 'vip',
            'vips' => 'vip',
            'mod' => 'moderator',
            'mods' => 'moderator',
            'moderator' => 'moderator',
            'bc' => 'broadcaster',
            'broadcaster' => 'broadcaster',
            'owner' => 'broadcaster',
        ];

        return $map[$key] ?? null;
    }

    private function parseBoolean(string $raw): ?bool
    {
        return match (strtolower(trim($raw))) {
            'true', 'on', 'yes', '1' => true,
            'false', 'off', 'no', '0' => false,
            default => null,
        };
    }

    private function stripBang(string $raw): string
    {
        return strtolower(ltrim(trim($raw), '!'));
    }

    /**
     * Flatten a ValidationException into one chat line. Field names are
     * dropped (chat doesn't have a form to underline); we just join the
     * messages with " - " so the streamer sees every problem at once.
     */
    private function formatValidationError(ValidationException $e): string
    {
        $messages = [];
        foreach ($e->errors() as $fieldErrors) {
            foreach ($fieldErrors as $message) {
                $messages[] = $message;
            }
        }

        if (empty($messages)) {
            return 'error: invalid input';
        }

        return 'error: '.implode(' - ', $messages);
    }
}
