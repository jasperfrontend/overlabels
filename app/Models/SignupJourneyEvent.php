<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One thing a new account did in the dashboard: a page view, a click, how
 * far it scrolled, the tab hidden or back, the page closed. Append-only.
 *
 * @property int $id
 * @property int $signup_journey_id
 * @property Carbon $at
 * @property string $kind
 * @property string|null $route
 * @property string|null $target
 * @property string|null $href
 * @property int|null $value
 */
class SignupJourneyEvent extends Model
{
    public $timestamps = false;

    protected $fillable = ['signup_journey_id', 'at', 'kind', 'route', 'target', 'href', 'value'];

    protected $casts = [
        'at' => 'datetime',
        'value' => 'integer',
    ];

    public function journey(): BelongsTo
    {
        return $this->belongsTo(SignupJourney::class, 'signup_journey_id');
    }
}
