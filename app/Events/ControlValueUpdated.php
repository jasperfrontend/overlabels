<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Broadcasting\ShouldRescue;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * ShouldRescue because of $now: a broadcast sent inside the request must not
 * fail a save that already happened, and throwing there would also skip the
 * event's listeners.
 */
class ControlValueUpdated implements ShouldBroadcast, ShouldRescue
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public string $overlaySlug;

    public string $key;

    public string $type;

    public string $value;

    public ?array $timerState;

    public ?string $expression;

    public ?array $randomState;

    public string $broadcasterId;

    /**
     * True when this event is the cascade output of
     * RecomputeExpressionControls re-running an Expression Control whose
     * deps changed. The recompute listener checks this flag and bails to
     * prevent walking its own cascade output. Other listeners (list_writer,
     * overlay broadcast) ignore it and fire normally.
     */
    public bool $alreadyRecomputed;

    /**
     * The `_at` value the overlay should record, in Unix seconds, or null to
     * stamp the moment of the broadcast.
     *
     * Set explicitly when a FIRST-PARTY action writes a SOURCE-MANAGED control
     * (a reset, a seeded total). The database timestamp deliberately does not
     * move for those - see {@see OverlayControl::resetValue()} - so stamping
     * now() here would move it on the live overlay anyway and then have it snap
     * backwards on the next reload.
     */
    public ?int $updatedAt;

    /**
     * True when the streamer is changing this by hand and watching for it (the
     * Designer, the Values tab): sent during the request instead of waiting for
     * a queue worker. Everything automated stays queued, so a flood never holds
     * a request open.
     */
    public bool $now;

    /**
     * Create a new event instance.
     */
    public function __construct(
        string $overlaySlug,
        string $key,
        string $type,
        string $value,
        string $broadcasterId,
        ?array $timerState = null,
        ?string $expression = null,
        ?array $randomState = null,
        bool $alreadyRecomputed = false,
        ?int $updatedAt = null,
        bool $now = false,
    ) {
        $this->now = $now;
        $this->updatedAt = $updatedAt;
        $this->overlaySlug = $overlaySlug;
        $this->key = $key;
        $this->type = $type;
        $this->value = $value;
        $this->broadcasterId = $broadcasterId;
        $this->timerState = $timerState;
        $this->expression = $expression;
        $this->randomState = $randomState;
        $this->alreadyRecomputed = $alreadyRecomputed;
    }

    /**
     * Read by BroadcastManager::queue().
     */
    public function shouldBroadcastNow(): bool
    {
        return $this->now;
    }

    /**
     * Get the channels the event should broadcast on.
     *
     * @return array<int, PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return [
            new PrivateChannel('alerts.'.$this->broadcasterId),
        ];
    }

    /**
     * Get the data to broadcast.
     */
    public function broadcastWith(): array
    {
        return [
            'overlay_slug' => $this->overlaySlug,
            'key' => $this->key,
            'type' => $this->type,
            'value' => $this->value,
            'timer_state' => $this->timerState,
            'expression' => $this->expression,
            'random_state' => $this->randomState,
            'updated_at' => $this->updatedAt ?? now()->timestamp,
        ];
    }

    /**
     * The event's broadcast name.
     */
    public function broadcastAs(): string
    {
        return 'control.updated';
    }
}
