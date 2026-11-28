<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * One Duck'n Quack pond change, for every pond on screen.
 *
 * A delta on purpose, never the whole pond (the tower.updated shape): it
 * carries only the ducks that changed, in Duck::toPond() shape, and each pond
 * replaces them by id. A join carries the new duck; a pop carries the popper
 * (one pop fewer) and, if it was hit, the target (with its hitAt), plus the
 * `pop` itself so every pond draws the same ball on the same path. A full
 * pond would overflow Reverb's 10 KB payload limit long before a busy stream
 * fills it; the full pond only ever arrives in the render payload.
 *
 * Broadcast NOW, not queued (unlike tower.updated). A pop is timed: the ball
 * is in the air for 0.5 to 1.6 s, and an event that waits for a queue worker
 * can arrive after it landed, so the ponds would never see it fly. One
 * publish to Reverb is a single quick call on the internal network, not the
 * multi-call outbound work the queue rule is about.
 */
class DuckPondUpdated implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    /**
     * @param  list<array<string, mixed>>  $ducks
     * @param  array<string, mixed>|null  $pop
     */
    public function __construct(
        public string $broadcasterId,
        public array $ducks,
        public ?array $pop = null,
    ) {}

    /**
     * @return array<int, PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return [
            new PrivateChannel('alerts.'.$this->broadcasterId),
        ];
    }

    public function broadcastWith(): array
    {
        return ['ducks' => $this->ducks, 'pop' => $this->pop];
    }

    public function broadcastAs(): string
    {
        return 'duck.updated';
    }
}
