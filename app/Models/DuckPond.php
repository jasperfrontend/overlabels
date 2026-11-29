<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Where a channel's Duck'n Quack round is. One row per channel; DuckService
 * is the only writer. See the ducks migration for the columns.
 */
class DuckPond extends Model
{
    public const string RESTING = 'resting';

    public const string STARTING = 'starting';

    public const string LIVE = 'live';

    public const string CHAMPION = 'champion';

    protected $fillable = [
        'user_id',
        'state',
        'state_until',
        'round',
        'champion_duck_id',
        'next_check_at',
        'paused',
        'next_spawn_at',
        'storm_at',
        'next_hail_at',
    ];

    protected function casts(): array
    {
        return [
            'state_until' => 'float',
            'round' => 'integer',
            'champion_duck_id' => 'integer',
            'next_check_at' => 'float',
            'paused' => 'boolean',
            'next_spawn_at' => 'float',
            'storm_at' => 'float',
            'next_hail_at' => 'float',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Whether the game stands still at a moment: the countdown before a
     * hailstorm. Every duck waits where it is and pops and quacks do nothing,
     * so viewers behind a stream delay see it coming before the hail starts.
     */
    public function frozenAt(float $at): bool
    {
        return $this->state === self::LIVE && $this->storm_at !== null && $at < $this->storm_at;
    }

    /**
     * The round as every pond receives it.
     *
     * @return array{state: string, until: float|null, number: int, championId: int|null, stormAt: float|null}
     */
    public function toPond(): array
    {
        return [
            'state' => $this->state,
            'until' => $this->state_until,
            'number' => $this->round,
            'championId' => $this->champion_duck_id,
            // When the hailstorm starts (or started); null = no storm this round.
            'stormAt' => $this->storm_at,
        ];
    }
}
