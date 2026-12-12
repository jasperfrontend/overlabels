<?php

namespace App\Jobs;

use App\Models\User;
use App\Services\ChatArt\ChatArtService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Wake a channel's Chat Makes Art round at the moment something is due: the
 * idle timer running out, the formation name going to chat, a reveal or a
 * cooldown ending, a closed gate worth asking again.
 *
 * On the streamer's own lane, like EvaluateDuckPond, and for the same reason
 * deliberately not ShouldBeUnique (the VerifyStreamState lesson): a duplicate
 * wake-up is harmless, evaluate() is idempotent and locks the round, while a
 * unique lock that outlives its job would leave a round stuck.
 */
class EvaluateChatArt implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public function __construct(public readonly int $userId, string $broadcasterTwitchId)
    {
        $this->onQueue(ProcessTwitchEvent::queueFor($broadcasterTwitchId));
    }

    public function handle(ChatArtService $art): void
    {
        $user = User::find($this->userId);
        if ($user) {
            $art->evaluate($user);
        }
    }
}
