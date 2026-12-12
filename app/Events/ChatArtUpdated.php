<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * A Chat Makes Art round changed: a shape landed, the reveal started, the
 * round moved on. Carries the whole round (ChatArtRound::toOverlay() plus its
 * rules), which every overlay puts in place of the one it has. Whole, not a
 * delta: a full stack is 20 shapes of a few numbers each, far under Reverb's
 * 10 KB limit, and a whole round can never leave an overlay out of step.
 *
 * Broadcast NOW, not queued, like duck.updated: a shape is meant to pop onto
 * the stack the moment chat types it, and the reveal is timed.
 */
class ChatArtUpdated implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    /** @param  array<string, mixed>  $round */
    public function __construct(
        public string $broadcasterId,
        public array $round,
    ) {}

    /** @return array<int, PrivateChannel> */
    public function broadcastOn(): array
    {
        return [new PrivateChannel('alerts.'.$this->broadcasterId)];
    }

    public function broadcastWith(): array
    {
        return ['round' => $this->round];
    }

    public function broadcastAs(): string
    {
        return 'chat_art.updated';
    }
}
