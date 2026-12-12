<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A channel's Chat Makes Art round. One row per channel; ChatArtService is
 * the only writer. See the chat_art_rounds migration for the columns.
 *
 * @property string $state
 * @property int $number
 * @property int $seed
 * @property array{id: string, name: string, colors: list<string>} $palette
 * @property list<array{points: int, color: int, opacity: float, chatter: string, at: float}> $shapes
 * @property string|null $formation
 * @property float|null $idle_until
 * @property float|null $idle_left
 * @property float|null $paused_at
 * @property float|null $announce_at
 * @property float|null $reveal_at
 * @property float|null $cooldown_until
 * @property float|null $next_check_at
 * @property list<string>|null $formation_bag
 * @property int $palette_turn
 */
class ChatArtRound extends Model
{
    public const string COLLECTING = 'collecting';

    public const string REVEALING = 'revealing';

    public const string COOLDOWN = 'cooldown';

    protected $fillable = [
        'user_id',
        'state',
        'number',
        'seed',
        'palette',
        'shapes',
        'formation',
        'idle_until',
        'idle_left',
        'paused_at',
        'announce_at',
        'reveal_at',
        'cooldown_until',
        'next_check_at',
        'formation_bag',
        'palette_turn',
    ];

    protected function casts(): array
    {
        return [
            'number' => 'integer',
            'seed' => 'integer',
            'palette' => 'array',
            'shapes' => 'array',
            'idle_until' => 'float',
            'idle_left' => 'float',
            'paused_at' => 'float',
            'announce_at' => 'float',
            'reveal_at' => 'float',
            'cooldown_until' => 'float',
            'next_check_at' => 'float',
            'formation_bag' => 'array',
            'palette_turn' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * The round as every overlay receives it: everything the renderer needs to
     * draw the same art, and the moments the overlay counts down to. The
     * formation travels only once the reveal has started, so the overlay
     * cannot give it away early.
     *
     * @return array<string, mixed>
     */
    public function toOverlay(): array
    {
        return [
            'state' => $this->state,
            'number' => $this->number,
            'seed' => $this->seed,
            'palette' => $this->palette,
            'shapes' => array_map(fn (array $s) => [
                'points' => $s['points'],
                'color' => $s['color'],
                'opacity' => $s['opacity'],
                'chatter' => $s['chatter'],
                'at' => $s['at'],
            ], $this->shapes ?? []),
            'formation' => $this->state === self::COLLECTING ? null : $this->formation,
            'idleUntil' => $this->idle_until,
            'idleLeft' => $this->idle_left,
            'revealAt' => $this->reveal_at,
            'cooldownUntil' => $this->cooldown_until,
        ];
    }
}
