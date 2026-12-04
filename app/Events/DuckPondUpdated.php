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
 * `pop` itself so every pond draws the same ball on the same path; a quack
 * carries the duck with its new lastQuackAt; a round moving on carries the
 * `round` and the ids of ducks `removed` from the pond. A full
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
     * @param  list<array<string, mixed>>  $ducks  ducks that changed, replaced by id
     * @param  array<string, mixed>|null  $pop  a ball just thrown, fully decided
     * @param  array<string, mixed>|null  $round  the round, when it moved (DuckPond::toPond)
     * @param  list<int>  $removed  ducks that left the pond for good (cleared at a round's end)
     * @param  array{number: int, at: float}|null  $mint  a duck just minted in this channel: the pond's mint splash (Part D, E4)
     */
    public function __construct(
        public string $broadcasterId,
        public array $ducks,
        public ?array $pop = null,
        public ?array $round = null,
        public array $removed = [],
        public ?array $mint = null,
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
        $payload = ['ducks' => $this->ducks, 'pop' => $this->pop, 'round' => $this->round, 'removed' => $this->removed];

        // Only on a mint: every other delta keeps its shape.
        return $this->mint === null ? $payload : [...$payload, 'mint' => $this->mint];
    }

    public function broadcastAs(): string
    {
        return 'duck.updated';
    }
}
