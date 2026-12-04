<?php

namespace App\Jobs;

use App\Models\User;
use App\Notifications\NotificationPayload;
use App\Notifications\OverlabelsNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Notification;

/**
 * One notification to many accounts (Part N, N6): announcements, /updates
 * posts, product updates. Each account's routing grid decides where its copy
 * goes, through OverlabelsNotification::via(). The payload travels as plain
 * data and is checked again here, so a job queued before a schema change
 * fails loudly rather than writing a row the bell cannot render.
 *
 * One try: a retry after a partial run would notify the first accounts twice.
 */
class SendNotifications implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 300;

    /**
     * @param  list<int>  $userIds
     * @param  array{kind: string, title: string, body: ?string, link: ?string, tone: ?string, details: array<string, mixed>}  $payload
     */
    public function __construct(public array $userIds, public array $payload) {}

    public function handle(): void
    {
        if ($this->userIds === []) {
            return;
        }

        $notification = new OverlabelsNotification(NotificationPayload::make(...$this->payload));

        foreach (array_chunk($this->userIds, 500) as $chunk) {
            Notification::send(User::whereIn('id', $chunk)->get(), $notification);
        }
    }
}
