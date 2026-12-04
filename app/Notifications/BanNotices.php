<?php

namespace App\Notifications;

use App\Models\ModerationRecord;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * The statement of reasons for banning an account (DSA Art. 17 covers
 * suspending or terminating an account too). Made only by the admin ban
 * action, the same way a removal notice is made only by a removal: no ban of
 * an account without a reason. IP bans have no account and get no notice.
 *
 * Call send() INSIDE the same DB::transaction() as the ban.
 */
final class BanNotices
{
    public const string TITLE = 'Your account has been banned';

    public static function send(User $user, string $rule, string $facts, ?string $until): void
    {
        ModerationRecord::remember($user, NotificationKinds::BAN_NOTICE, $rule);

        $user->notify(new OverlabelsNotification(NotificationPayload::make(
            kind: NotificationKinds::BAN_NOTICE,
            title: self::TITLE,
            details: [
                'rule' => $rule,
                'facts' => $facts,
                'until' => $until === null ? null : Carbon::parse($until)->toIso8601String(),
            ],
        )));
    }
}
