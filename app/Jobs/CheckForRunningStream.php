<?php

namespace App\Jobs;

use App\Models\User;
use App\Services\LiveRecheck;
use App\Services\StreamStateMachineService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Throwable;

/**
 * Ask Twitch whether a channel we hold to be offline is live after all.
 *
 * Queued by LiveRecheck when chat uses a live-only command. A job, because a
 * Twitch that does not answer takes half a minute to give up and the bot is
 * waiting for its reply. Tried once: the next command asks again.
 */
class CheckForRunningStream implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public function __construct(public readonly int $userId) {}

    /**
     * @throws Throwable
     */
    public function handle(StreamStateMachineService $stateMachine, LiveRecheck $recheck): void
    {
        $user = User::find($this->userId);

        if ($user && $stateMachine->pickUpRunningStream($user) === false) {
            $recheck->notLive($user);
        }
    }
}
