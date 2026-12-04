<?php

namespace App\Notifications\Discord;

use App\Notifications\NotificationKinds;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Everything that knows what Discord looks like: which URLs are webhooks, how
 * a notification becomes an embed, and the one POST.
 *
 * The tone is the embed's coloured side bar AND a symbol in its title, the
 * same rule as the bell: shape first, colour as reinforcement, because the bar
 * alone is colour only.
 */
final class DiscordWebhook
{
    /**
     * Discord's own webhook URLs only (stable, ptb and canary; the old
     * discordapp.com host still answers). Checked on save and again before
     * every POST, so a URL can never point the server anywhere else.
     */
    public const string URL_PATTERN = '#^https://(?:(?:ptb|canary)\.)?discord(?:app)?\.com/api/webhooks/\d+/[\w-]+$#';

    /** The tone's colour, as the bell draws it (Tailwind 500s). */
    public const array COLOURS = [
        'updated' => 0x3B82F6,
        'success' => 0x22C55E,
        'problem' => 0xF97316,
        'removal' => 0xEF4444,
        'news' => 0x8B5CF6,
        'neutral' => 0xA1A1AA,
    ];

    /** The tone's shape: circular arrows, check, triangle, octagon, megaphone, bell. */
    public const array SYMBOLS = [
        'updated' => "\u{1F504}",
        'success' => "\u{2705}",
        'problem' => "\u{26A0}\u{FE0F}",
        'removal' => "\u{1F6D1}",
        'news' => "\u{1F4E3}",
        'neutral' => "\u{1F514}",
    ];

    public static function isWebhookUrl(?string $url): bool
    {
        return is_string($url) && preg_match(self::URL_PATTERN, $url) === 1;
    }

    /**
     * @param  array{kind: string, title: string, body?: ?string, link?: ?string, tone: string}  $payload
     * @param  string  $url  where the embed's title links to, absolute
     * @return array<string, mixed>
     */
    public static function embed(array $payload, string $url): array
    {
        $tone = $payload['tone'] ?? 'neutral';

        return [
            'title' => mb_strimwidth((self::SYMBOLS[$tone] ?? self::SYMBOLS['neutral']).' '.$payload['title'], 0, 256, '...'),
            'description' => isset($payload['body']) && $payload['body'] !== '' ? mb_strimwidth((string) $payload['body'], 0, 4096, '...') : null,
            'url' => $url,
            'color' => self::COLOURS[$tone] ?? self::COLOURS['neutral'],
            'footer' => ['text' => 'Overlabels - '.(NotificationKinds::KINDS[$payload['kind']]['label'] ?? 'Notification')],
        ];
    }

    /**
     * One POST. Never follows a redirect: a webhook URL that answers with one
     * is not a webhook.
     *
     * @param  array<string, mixed>  $embed
     */
    public static function post(string $webhookUrl, array $embed): Response
    {
        return Http::timeout(10)
            ->withoutRedirecting()
            ->acceptJson()
            ->post($webhookUrl, [
                'username' => 'Overlabels',
                'embeds' => [array_filter($embed, fn ($value) => $value !== null)],
                // A title never pings anyone, whatever it says.
                'allowed_mentions' => ['parse' => []],
            ]);
    }

    /** Discord's answer when the webhook was deleted or its token is wrong. */
    public static function isDead(Response $response): bool
    {
        return in_array($response->status(), [401, 404], true);
    }
}
