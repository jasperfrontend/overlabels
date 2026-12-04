<?php

namespace App\Notifications;

use App\Models\ModerationRecord;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * The statement of reasons for an admin removal (DSA Art. 17). Only an admin
 * action that removes, hides or disables something sends one: there is no
 * free-form "write a notice" form, so a removal without a notice, or a notice
 * without a removal, cannot happen.
 *
 * Call send() INSIDE the same DB::transaction() as the removal. The in-app copy
 * is written synchronously by InAppChannel, so a removal that rolls back takes
 * its notice with it and a removal that commits always has one.
 */
final class RemovalNotices
{
    public const array ACTIONS = ['removed', 'hidden', 'disabled'];

    /**
     * The two fields every admin removal form asks for.
     *
     * @return array{rule: string, facts: string}
     *
     * @throws ValidationException
     */
    public static function validateReason(Request $request): array
    {
        return $request->validate([
            'rule' => ['required', 'string', 'max:300'],
            'facts' => ['required', 'string', 'max:5000'],
        ]);
    }

    /**
     * @param  string  $action  removed, hidden or disabled
     * @param  string  $subject  what it was done to, as the owner knows it: 'your overlay "Neon Alerts"'
     */
    public static function send(User $owner, string $action, string $subject, string $rule, string $facts): void
    {
        // Nobody reads the ghost user's notifications; content reassigned to it has no owner to tell.
        if ($owner->isGhostUser()) {
            return;
        }

        $subject = mb_strimwidth($subject, 0, 200, '...');

        ModerationRecord::remember($owner, NotificationKinds::REMOVAL_NOTICE, $rule);

        $owner->notify(new OverlabelsNotification(NotificationPayload::make(
            kind: NotificationKinds::REMOVAL_NOTICE,
            title: mb_strimwidth(ucfirst($subject).' has been '.$action, 0, NotificationPayload::TITLE_MAX, '...'),
            details: [
                'action' => $action,
                'subject' => $subject,
                'rule' => $rule,
                'facts' => $facts,
            ],
        )));
    }
}
