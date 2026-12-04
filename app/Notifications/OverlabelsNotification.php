<?php

namespace App\Notifications;

use App\Models\User;
use App\Notifications\Channels\InAppChannel;
use Illuminate\Notifications\Notification;

/**
 * The one notification class. What it says is its NotificationPayload; where
 * it goes is the recipient's routing grid. Deliberately not ShouldQueue: the
 * in-app copy is written synchronously, in the sender's transaction. Drivers
 * that talk to the outside world queue their own work.
 *
 * Send it with $user->notify(new OverlabelsNotification(NotificationPayload::make(...))).
 */
class OverlabelsNotification extends Notification
{
    public function __construct(public readonly NotificationPayload $payload) {}

    /**
     * @return list<class-string>
     */
    public function via(object $notifiable): array
    {
        if (! $notifiable instanceof User) {
            return [];
        }

        $channels = [];

        if (NotificationRouting::wants($notifiable, $this->payload->kind, NotificationKinds::IN_APP)) {
            $channels[] = InAppChannel::class;
        }

        return $channels;
    }

    /**
     * @return array<string, mixed>
     */
    public function toDatabase(object $notifiable): array
    {
        return $this->payload->toArray();
    }
}
