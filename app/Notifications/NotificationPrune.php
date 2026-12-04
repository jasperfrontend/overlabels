<?php

namespace App\Notifications;

use Illuminate\Support\Facades\DB;

/**
 * The daily sweep: an ordinary notification goes 90 days after it was made,
 * read or not. Removal and ban notices are never touched: they are the proof
 * of delivery and stay as long as the account does.
 */
final class NotificationPrune
{
    public static function run(): int
    {
        return DB::table('notifications')
            ->whereNotIn('kind', NotificationKinds::KEPT)
            ->where('created_at', '<', now()->subDays(NotificationKinds::PRUNE_AFTER_DAYS))
            ->delete();
    }
}
