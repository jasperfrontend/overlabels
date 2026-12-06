<?php

namespace App\Http\Controllers\Settings;

use App\Events\BotChannelsChanged;
use App\Http\Controllers\Controller;
use App\Models\BotAlias;
use App\Models\BotBuiltin;
use App\Models\BotCommand;
use App\Models\User;
use App\Services\BotModeratedChannels;
use App\Services\Recipes\RecipeCatalog;
use App\Support\ProductSetup;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class BotSettingsController extends Controller
{
    /**
     * The bot has a settings page like every other integration, so the
     * integrations list can stay one flat list of rows. Counts are
     * enabled-only: what the bot actually answers in chat is what the command
     * map publishes, and that filters on `enabled`.
     */
    public function show(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('settings/integrations/bot', [
            'bot' => [
                'enabled' => (bool) $user->bot_enabled,
                'command_count' => BotCommand::where('user_id', $user->id)->where('enabled', true)->count(),
                'alias_count' => BotAlias::where('user_id', $user->id)->where('enabled', true)->count(),
                'builtin_count' => BotBuiltin::where('user_id', $user->id)->where('enabled', true)->count(),
            ],
            'setup_command' => $this->setupCommand($user),
            // For the "Open my Twitch chat" popout, where /mod overlabels gets typed.
            'twitch_login' => strtolower((string) ($user->twitch_data['login'] ?? '')) ?: null,
            // Deferred so the page says "checking" while Twitch is asked.
            // A fresh answer on every view and every "Check again": typing
            // /mod overlabels is the step people leave this page to do, so a
            // five-minute-old "no" would contradict them.
            'moderation' => Inertia::defer(fn () => $this->moderation($user)),
        ]);
    }

    /**
     * modded | not_modded | unknown, or null while the bot is off (nothing to
     * check). Unknown is Twitch not answering, or the bot token missing its
     * scope: not a finding against the streamer.
     */
    private function moderation(User $user): ?string
    {
        if (! $user->bot_enabled) {
            return null;
        }

        $channels = app(BotModeratedChannels::class);
        $channels->forget();

        try {
            $modded = $channels->moderates((string) $user->twitch_id);
        } catch (Throwable) {
            $modded = null;
        }

        return match ($modded) {
            true => 'modded',
            false => 'not_modded',
            null => 'unknown',
        };
    }

    /**
     * The chat command of the bot product being installed right now, so the
     * page can say what the bot cannot confirm without being a moderator.
     * Null outside an install flow.
     */
    private function setupCommand(User $user): ?string
    {
        $slug = ProductSetup::activeSlug($user);
        $manifest = $slug ? app(RecipeCatalog::class)->find($slug) : null;

        if (! ($manifest['requires_bot'] ?? false)) {
            return null;
        }

        return preg_match('/!\w+/', $manifest['description'] ?? '', $m) ? $m[0] : null;
    }

    public function setEnabled(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'enabled' => ['required', 'boolean'],
        ]);

        $user = $request->user();
        $user->update(['bot_enabled' => $data['enabled']]);

        $login = $user->twitch_data['login'] ?? null;
        if ($login) {
            BotChannelsChanged::dispatch(strtolower($login), (bool) $data['enabled']);
        }

        return back();
    }
}
