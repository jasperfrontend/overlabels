<?php

namespace App\Jobs;

use App\Models\User;
use App\Notifications\Discord\DiscordWebhook;
use App\Notifications\NotificationKinds;
use App\Notifications\NotificationPayload;
use App\Notifications\OverlabelsNotification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * The Discord copy of one notification (Part N, N5). Queued, dispatched after
 * the sender's transaction commits, so a removal that rolls back never reaches
 * Discord, and Discord being slow never slows the sender down.
 *
 * A webhook Discord says is gone (401 or 404) is marked failed, the streamer
 * gets ONE in-app `problem` notification, and nothing more is sent until the
 * URL is saved again. Anything else (rate limit, Discord down) is retried.
 */
class SendDiscordNotification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [30, 120];

    /**
     * @param  array{title: string, body: ?string, link: ?string, tone: string, details: array<string, mixed>}  $payload
     */
    public function __construct(
        public readonly int $userId,
        public readonly string $notificationId,
        public readonly string $kind,
        public readonly array $payload,
    ) {}

    public function handle(): void
    {
        $user = User::find($this->userId);
        $url = $user?->discord_webhook_url;

        // Removed, replaced by something that is not a webhook, or already dead.
        if ($user === null || ! DiscordWebhook::isWebhookUrl($url) || $user->discord_webhook_failed_at !== null) {
            return;
        }

        $response = DiscordWebhook::post($url, DiscordWebhook::embed(['kind' => $this->kind] + $this->payload, $this->linkFor()));

        if (DiscordWebhook::isDead($response)) {
            self::markDead($user);

            return;
        }

        if ($response->status() === 429) {
            $this->release((int) ceil((float) ($response->json('retry_after') ?? 5)));

            return;
        }

        if ($response->failed()) {
            throw new RuntimeException("Discord answered {$response->status()} for user {$this->userId}.");
        }
    }

    /**
     * Mark the user's webhook dead and tell them, once. The conditional update
     * is what makes it once: of two jobs failing at the same moment, only the
     * one that flips the column sends the notification.
     */
    public static function markDead(User $user): void
    {
        $flipped = User::whereKey($user->id)
            ->whereNull('discord_webhook_failed_at')
            ->update(['discord_webhook_failed_at' => now()]);

        if ($flipped === 0) {
            return;
        }

        Log::info('Discord webhook stopped working', ['user_id' => $user->id]);

        $user->refresh()->notify(new OverlabelsNotification(NotificationPayload::make(
            kind: NotificationKinds::PROBLEM,
            title: 'Your Discord webhook stopped working',
            body: 'Discord says the webhook no longer exists, so notifications stopped going there. Save a new webhook URL to start again.',
            link: '/settings/notifications',
        )));
    }

    /** Removal and ban notices open on their own page; everything else where it leads, or the list. */
    private function linkFor(): string
    {
        if (NotificationKinds::isKept($this->kind)) {
            return url('/notices/'.$this->notificationId);
        }

        return url($this->payload['link'] ?? '/notifications');
    }
}
