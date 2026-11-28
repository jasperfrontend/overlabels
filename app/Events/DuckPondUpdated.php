<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * One Duck'n Quack pond change, for every pond on screen.
 *
 * A delta on purpose, never the whole pond (the tower.updated shape): it
 * carries the ONE duck that changed, in Duck::toPond() shape, and each pond
 * applies it. A full pond would overflow Reverb's 10 KB payload limit long
 * before a busy stream fills it. The full pond only ever arrives in the
 * render payload.
 */
class DuckPondUpdated implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    /**
     * @param  array<string, mixed>  $duck
     */
    public function __construct(
        public string $broadcasterId,
        public array $duck,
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
        return ['duck' => $this->duck];
    }

    public function broadcastAs(): string
    {
        return 'duck.updated';
    }
}
