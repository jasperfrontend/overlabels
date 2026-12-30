<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One new account's first hours in the dashboard. See App\Support\SignupJourneys.
 *
 * @property int $id
 * @property int|null $user_id
 * @property Carbon $signed_up_at
 * @property string|null $furthest_step
 * @property string|null $entry_route
 * @property string|null $entry_slug
 * @property Carbon|null $install_page_at
 * @property string|null $product_slug
 * @property Carbon|null $installed_at
 * @property Carbon|null $overlay_built_at
 * @property Carbon|null $dialog_card_at
 * @property string|null $dialog_card_slug
 * @property Carbon|null $dialog_all_at
 * @property Carbon|null $dialog_dismissed_at
 * @property Carbon|null $first_seen_at
 * @property Carbon|null $last_seen_at
 * @property Carbon|null $left_at
 * @property int $active_ms
 * @property int $event_count
 */
class SignupJourney extends Model
{
    protected $fillable = [
        'user_id',
        'signed_up_at',
        'furthest_step',
        'product_slug',
        'entry_route',
        'entry_slug',
        'install_page_at',
        'installed_at',
        'overlay_built_at',
        'dialog_card_at',
        'dialog_card_slug',
        'dialog_all_at',
        'dialog_dismissed_at',
        'first_seen_at',
        'last_seen_at',
        'left_at',
        'active_ms',
        'event_count',
    ];

    protected $casts = [
        'signed_up_at' => 'datetime',
        'install_page_at' => 'datetime',
        'installed_at' => 'datetime',
        'overlay_built_at' => 'datetime',
        'dialog_card_at' => 'datetime',
        'dialog_all_at' => 'datetime',
        'dialog_dismissed_at' => 'datetime',
        'first_seen_at' => 'datetime',
        'last_seen_at' => 'datetime',
        'left_at' => 'datetime',
        'active_ms' => 'integer',
        'event_count' => 'integer',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(SignupJourneyEvent::class)->orderBy('at')->orderBy('id');
    }
}
