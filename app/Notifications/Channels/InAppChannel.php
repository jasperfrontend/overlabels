<?php

namespace App\Notifications\Channels;

use App\Notifications\OverlabelsNotification;
use Illuminate\Notifications\Channels\DatabaseChannel;
use Illuminate\Notifications\Notification;

/**
 * The in-app Delivery Driver: the copy of record, in the `notifications`
 * table. Laravel's database channel plus the `kind` column.
 *
 * It runs in the sender's call stack (the base notification is not queued),
 * so a sender inside DB::transaction() writes the row in that transaction:
 * a removal that rolls back takes its notice with it, and a removal that
 * commits cannot lack one.
 */
class InAppChannel extends DatabaseChannel
{
    protected function buildPayload($notifiable, Notification $notification)
    {
        /** @var OverlabelsNotification $notification */
        return [
            ...parent::buildPayload($notifiable, $notification),
            'kind' => $notification->payload->kind,
        ];
    }
}
