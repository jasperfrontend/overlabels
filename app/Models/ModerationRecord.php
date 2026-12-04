<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One removal or ban notice, remembered by Twitch id past the account itself.
 * Written by RemovalNotices and BanNotices in the same transaction as the
 * notice; never by anything else, and never deleted by account erasure.
 *
 * @property int $id
 * @property string $twitch_id
 * @property string $kind
 * @property string $rule
 * @property Carbon $created_at
 */
class ModerationRecord extends Model
{
    public const int KEEP_DAYS = 730;

    public const ?string UPDATED_AT = null;

    protected $fillable = ['twitch_id', 'kind', 'rule'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    public static function remember(User $user, string $kind, string $rule): void
    {
        if (! $user->twitch_id) {
            return;
        }

        self::create(['twitch_id' => (string) $user->twitch_id, 'kind' => $kind, 'rule' => mb_substr($rule, 0, 300)]);
    }

    /**
     * Records made before this account existed: a warning given to an earlier
     * account with the same Twitch id, which was since erased.
     *
     * @return Builder<self>
     */
    public static function warnedBefore(User $user): Builder
    {
        return self::query()
            ->where('twitch_id', (string) $user->twitch_id)
            ->where('created_at', '<', $user->created_at)
            ->latest('created_at');
    }

    public static function prune(): int
    {
        return self::where('created_at', '<', now()->subDays(self::KEEP_DAYS))->delete();
    }
}
