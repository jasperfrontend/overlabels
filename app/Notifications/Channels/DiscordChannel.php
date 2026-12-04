<?php

namespace App\Notifications\Channels;

use App\Jobs\SendDiscordNotification;
use App\Notifications\OverlabelsNotification;
use Illuminate\Notifications\Notification;

/**
 * The Discord Delivery Driver (Part N, N5). Sends nothing itself: it queues
 * SendDiscordNotification after the sender's transaction commits. The in-app
 * copy stays the copy of record; this is a convenience copy the streamer
 * opted into, per kind, on /settings/notifications.
 */
class DiscordChannel
{
    public function send(object $notifiable, Notification $notification): void
    {
        /** @var OverlabelsNotification $notification */
        SendDiscordNotification::dispatch(
            (int) $notifiable->getKey(),
            (string) $notification->id,
            $notification->payload->kind,
            $notification->payload->toArray(),
        )->afterCommit();
    }
}
