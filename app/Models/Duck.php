<?php

namespace App\Models;

use App\Services\Ducks\DuckMotion;
use App\Services\Ducks\DuckService;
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
        'design_public_id',
        'start_x',
        'speed',
        'direction',
        'spawned_at',
        'pops',
        'hit_at',
        'leaves_at',
        'quacks_left',
        'last_quack_at',
        'is_fake',
        'next_act_at',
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
            'leaves_at' => 'float',
            'quacks_left' => 'integer',
            'last_quack_at' => 'float',
            'is_fake' => 'boolean',
            'next_act_at' => 'float',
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
     * `design` is the public id of a viewer's own duck (Duck Designer), or
     * null: the pond fetches the design once and draws it, `species` stays
     * the fallback.
     *
     * @return array{id: int, login: string, name: string, species: int, design: string|null, startX: float, speed: float, direction: int, spawnedAt: float, pops: int, hitAt: float|null, leavesAt: float, quacksLeft: int, lastQuackAt: float|null}
     */
    public function toPond(): array
    {
        return [
            'id' => $this->id,
            'login' => $this->chatter_login,
            'name' => $this->chatter_display_name,
            'species' => $this->species,
            'design' => $this->design_public_id,
            'startX' => $this->start_x,
            'speed' => $this->speed,
            'direction' => $this->direction,
            'spawnedAt' => $this->spawned_at,
            'pops' => $this->pops,
            'hitAt' => $this->hit_at,
            'leavesAt' => $this->leaves_at,
            'quacksLeft' => $this->quacks_left,
            'lastQuackAt' => $this->last_quack_at,
            'fake' => (bool) $this->is_fake,
        ];
    }

    /** Where this duck is on the track at a moment (Unix seconds), swimming off included. */
    public function xAt(float $at): float
    {
        return DuckMotion::at($this->start_x, $this->speed, $this->direction, $this->spawned_at, $at, leavesAt: $this->leaves_at)['x'];
    }

    /**
     * Whether the duck is still in play at a moment: not yet hit, not yet
     * swimming off. A ball already on its way does not take a duck out until
     * it lands.
     */
    public function inPlayAt(float $at): bool
    {
        return ($this->hit_at === null || $this->hit_at > $at) && $this->leaves_at > $at;
    }

    /**
     * Whether the duck is underwater at a moment: in a hailstorm a quack is a
     * dive, and nothing lands on a diving duck. A quack before the storm
     * started is just a quack.
     */
    public function divingAt(float $at, ?float $stormAt): bool
    {
        return $stormAt !== null
            && $this->last_quack_at !== null
            && $this->last_quack_at >= $stormAt
            && $at >= $this->last_quack_at
            && $at < $this->last_quack_at + DuckService::DIVE_SECONDS;
    }
}
