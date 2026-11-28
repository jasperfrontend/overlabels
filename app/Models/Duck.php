<?php

namespace App\Models;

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
    ];

    protected function casts(): array
    {
        return [
            'species' => 'integer',
            'start_x' => 'float',
            'speed' => 'float',
            'direction' => 'integer',
            'spawned_at' => 'float',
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
     * @return array{id: int, login: string, name: string, species: int, startX: float, speed: float, direction: int, spawnedAt: float}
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
        ];
    }
}
