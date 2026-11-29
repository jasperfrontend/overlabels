<?php

namespace Database\Factories;

use App\Models\DuckDesign;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DuckDesign>
 */
class DuckDesignFactory extends Factory
{
    protected $model = DuckDesign::class;

    /** The Mallard's colours, as a viewer starting from that preset would save it. */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'design' => [
                'H' => '#1f6a3a', 'K' => '#1f5a30', 'N' => '#ffffff', 'R' => '#6a3a24', 'F' => '#c8c8c4',
                'W' => '#8a8478', 'S' => '#3a5fd0', 'T' => '#1d1d1d', 'B' => '#e8c83a',
                'preset' => 'mallard',
            ],
        ];
    }
}
