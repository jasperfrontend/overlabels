<?php

namespace App\Jobs;

use App\Models\User;
use App\Services\Ducks\DuckService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Wake a channel's Duck'n Quack pond at the moment something is due: a
 * countdown or a celebration ending, a ball landing, a leave timer running
 * out. DuckService::evaluate() moves the round on and schedules the next one.
 *
 * On the streamer's own lane, like CloseBusyStretch. Deliberately not
 * ShouldBeUnique (the VerifyStreamState lesson): a duplicate wake-up is
 * harmless, evaluate() is idempotent and locks the pond, while a unique lock
 * that outlives its job would leave a round stuck.
 */
class EvaluateDuckPond implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public function __construct(public readonly int $userId, string $broadcasterTwitchId)
    {
        $this->onQueue(ProcessTwitchEvent::queueFor($broadcasterTwitchId));
    }

    public function handle(DuckService $ducks): void
    {
        $user = User::find($this->userId);
        if ($user) {
            $ducks->evaluate($user);
        }
    }
}
