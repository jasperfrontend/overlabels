<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Tells the bell that a notification arrived. Only on the session-only
 * `App.Models.User.{id}` channel, NEVER on `alerts.{twitch_id}`: overlay tokens
 * can join `alerts.*`, so anything sent there reaches every OBS browser source
 * and anyone holding an overlay link.
 *
 * Carries the id, title and tone only; the bell fetches the rest. Reverb
 * refuses an event over 10 KB and a removal notice's facts could pass that.
 * Dispatched after the sender's transaction commits, so a rolled-back removal
 * never announces a notice that does not exist.
 */
class NotificationPushed implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    use Dispatchable, InteractsWithSockets;

    public function __construct(
        public int $userId,
        public string $id,
        public string $title,
        public string $tone,
    ) {}

    /**
     * @return array<int, PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return [new PrivateChannel('App.Models.User.'.$this->userId)];
    }

    public function broadcastAs(): string
    {
        return 'notification.created';
    }

    /**
     * @return array{id: string, title: string, tone: string}
     */
    public function broadcastWith(): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'tone' => $this->tone,
        ];
    }
}
