<?php

namespace App\Services;

use App\Jobs\CheckForRunningStream;
use App\Models\BotChatOutbox;
use App\Models\StreamState;
use App\Models\User;
use Illuminate\Support\Facades\Cache;

/**
 * What chat hears when it uses a live-only command on a channel that is not
 * live as far as we know, and the check that finds out whether we are wrong.
 *
 * We learn that a stream started from one Twitch event, sent once. When it is
 * missed, chat is the first to notice: a viewer types !stack on a stream that
 * is plainly running. So the refusal asks Twitch again, and the bot says so
 * once the stream is confirmed. The confidence window is untouched.
 */
class LiveRecheck
{
    private const string CHECKING = "I don't see this stream as live yet, so I'm checking with Twitch. Give it a minute and try again!";

    /** At most one question to Twitch per channel in this many seconds. */
    private const int THROTTLE_SECONDS = 60;

    /** How long Twitch's "not live" decides what chat hears. */
    private const int NOT_LIVE_SECONDS = 600;

    /** How long chat is still waiting for the outcome. Confirming takes about half a minute. */
    private const int WAITING_SECONDS = 180;

    /**
     * How long a stream we saw end stays ended. Helix can call it live a while
     * longer, and believing that would open a new session and reset the
     * per-stream counters.
     */
    private const int JUST_ENDED_SECONDS = 300;

    /**
     * The reply to a live-only command on a channel that is not live.
     *
     * @param  string  $command  as chat types it, for the follow-up line
     * @param  string  $closed  the command's own "come back later" line
     */
    public function refuse(User $user, string $command, string $closed): string
    {
        $state = StreamState::forUser($user);

        // Already being confirmed: nothing to ask, only someone to tell.
        if ($state->state === StreamState::STATE_STARTING) {
            $this->wait($user, $command);

            return self::CHECKING;
        }

        if ($state->state !== StreamState::STATE_OFFLINE
            || $state->last_verified_at?->isAfter(now()->subSeconds(self::JUST_ENDED_SECONDS))) {
            return $closed;
        }

        if (Cache::add("live-recheck:asked:{$user->id}", 1, self::THROTTLE_SECONDS)) {
            $this->wait($user, $command);
            CheckForRunningStream::dispatch($user->id);
        }

        return Cache::has("live-recheck:not-live:{$user->id}") ? $closed : self::CHECKING;
    }

    /** Twitch says the channel is not live: nobody has to be told anything. */
    public function notLive(User $user): void
    {
        Cache::put("live-recheck:not-live:{$user->id}", 1, self::NOT_LIVE_SECONDS);
        Cache::forget("live-recheck:waiting:{$user->id}");
    }

    /** The stream is confirmed live: tell chat, if chat was waiting for it. */
    public function announce(User $user): void
    {
        $command = Cache::pull("live-recheck:waiting:{$user->id}");

        if ($command === null || ! $user->bot_enabled) {
            return;
        }

        BotChatOutbox::create([
            'user_id' => $user->id,
            'message' => "Found it, you're live! {$command} away!",
        ]);
    }

    private function wait(User $user, string $command): void
    {
        Cache::put("live-recheck:waiting:{$user->id}", $command, self::WAITING_SECONDS);
    }
}
