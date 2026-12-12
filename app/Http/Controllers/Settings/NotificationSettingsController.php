<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Notifications\Discord\DiscordWebhook;
use App\Notifications\NotificationKinds;
use App\Notifications\NotificationRouting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/**
 * /settings/notifications (Part N, N5): the routing grid (kinds down the side,
 * destinations across the top) and the Discord webhook.
 *
 * The webhook URL never goes back to the browser. It is a credential: the
 * page only learns whether one is saved and whether Discord has said it is
 * gone.
 */
class NotificationSettingsController extends Controller
{
    public function show(Request $request): Response
    {
        $user = $request->user();
        $grid = NotificationRouting::grid($user);

        return Inertia::render('settings/Notifications', [
            'kinds' => collect(NotificationKinds::KINDS)->map(fn (array $meta, string $kind) => [
                'kind' => $kind,
                'label' => $meta['label'],
                'tone' => $meta['tone'],
                'locked' => $meta['locked'],
                'routes' => $grid[$kind],
            ])->values(),
            'destinations' => NotificationKinds::DESTINATIONS,
            'discord' => [
                'saved' => $user->discord_webhook_url !== null,
                'failed_at' => $user->discord_webhook_failed_at?->toIso8601String(),
            ],
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();
        $validated = $request->validate([
            'routes' => ['required', 'array:'.implode(',', array_keys(NotificationKinds::KINDS))],
            'routes.*' => ['array:'.implode(',', NotificationKinds::DESTINATIONS)],
            'routes.*.*' => ['boolean'],
        ]);

        foreach ($validated['routes'] as $kind => $destinations) {
            foreach ($destinations as $destination => $on) {
                NotificationRouting::set($user, $kind, $destination, (bool) $on);
            }
        }
        $user->save();

        return back()->with('success', 'Notification settings saved.');
    }

    public function saveDiscord(Request $request): RedirectResponse
    {
        $request->validate([
            'url' => ['required', 'string', 'max:300', 'regex:'.DiscordWebhook::URL_PATTERN],
        ], [
            'url.regex' => 'That is not a Discord webhook URL. In Discord: channel settings, Integrations, Webhooks, Copy Webhook URL.',
        ]);

        // A new URL is a fresh start: whatever Discord said about the old one no longer applies.
        $request->user()->forceFill([
            'discord_webhook_url' => trim((string) $request->input('url')),
            'discord_webhook_failed_at' => null,
        ])->save();

        return back()->with('success', 'Discord webhook saved. Switch on what should go there below.');
    }

    public function removeDiscord(Request $request): RedirectResponse
    {
        $request->user()->forceFill(['discord_webhook_url' => null, 'discord_webhook_failed_at' => null])->save();

        return back()->with('success', 'Discord webhook removed. Nothing goes to Discord any more.');
    }

    /**
     * Send one test message now, not queued, so the streamer sees the answer.
     * A webhook Discord says is gone is reported here but NOT marked failed:
     * the streamer is looking at the page and can fix it on the spot.
     */
    public function testDiscord(Request $request): RedirectResponse
    {
        $url = $request->user()->discord_webhook_url;

        if (! DiscordWebhook::isWebhookUrl($url)) {
            return back()->withErrors(['url' => 'Save a Discord webhook URL first.']);
        }

        try {
            $response = DiscordWebhook::post($url, DiscordWebhook::embed([
                'kind' => NotificationKinds::ANNOUNCEMENT,
                'title' => 'Test from Overlabels',
                'body' => 'Notifications you tick on /settings/notifications will arrive here.',
                'tone' => 'neutral',
            ], url('/settings/notifications')));
        } catch (Throwable) {
            return back()->withErrors(['url' => 'Discord could not be reached. Try again in a minute.']);
        }

        if (DiscordWebhook::isDead($response)) {
            return back()->withErrors(['url' => 'Discord says this webhook does not exist. Copy the URL again from Discord and save it.']);
        }

        if ($response->failed()) {
            return back()->withErrors(['url' => "Discord answered with an error ({$response->status()}). Try again in a minute."]);
        }

        return back()->with('success', 'Test message sent. Check your Discord channel.');
    }
}
