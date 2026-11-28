<?php

namespace App\Models;

use App\Services\Ducks\DuckMotion;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One duck in a channel's Duck'n Quack pond. See the ducks migration for what
 * the columns mean; DuckService is the only writer.
 */
class Duck extends Model
{
    protected $fillable = [
        'user_id',
        'chatter_twitch_id',
        'chatter_login',
        'chatter_display_name',
        'species',
        'start_x',
        'speed',
        'direction',
        'spawned_at',
        'pops',
        'hit_at',
    ];

    protected function casts(): array
    {
        return [
            'species' => 'integer',
            'start_x' => 'float',
            'speed' => 'float',
            'direction' => 'integer',
            'spawned_at' => 'float',
            'pops' => 'integer',
            'hit_at' => 'float',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * The shape every pond receives, in the render payload and in each
     * duck.updated delta. Exactly the inputs duckMotion.ts needs, plus what
     * the pond draws; never a position.
     *
     * @return array{id: int, login: string, name: string, species: int, startX: float, speed: float, direction: int, spawnedAt: float, pops: int, hitAt: float|null}
     */
    public function toPond(): array
    {
        return [
            'id' => $this->id,
            'login' => $this->chatter_login,
            'name' => $this->chatter_display_name,
            'species' => $this->species,
            'startX' => $this->start_x,
            'speed' => $this->speed,
            'direction' => $this->direction,
            'spawnedAt' => $this->spawned_at,
            'pops' => $this->pops,
            'hitAt' => $this->hit_at,
        ];
    }

    /** Where this duck is on the track at a moment (Unix seconds). */
    public function xAt(float $at): float
    {
        return DuckMotion::at($this->start_x, $this->speed, $this->direction, $this->spawned_at, $at)['x'];
    }
}
