<?php

use App\Jobs\SendDiscordNotification;
use App\Models\User;
use App\Notifications\Discord\DiscordWebhook;
use App\Notifications\NotificationKinds;
use App\Notifications\NotificationPayload;
use App\Notifications\NotificationRouting;
use App\Notifications\OverlabelsNotification;
use App\Notifications\RemovalNotices;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

uses(DatabaseTransactions::class);

/**
 * The Discord driver (Part N, N5), with Discord faked: the URL encrypted and
 * never shown back, only ticked kinds going out, the embed per tone, after
 * commit only, and a dead webhook reported once and then left alone.
 */
const DISCORD_HOOK = 'https://discord.com/api/webhooks/123456789012345678/abcDEF-ghi_jkl';

function discordUser(array $ticked = []): User
{
    $user = User::factory()->create();
    $user->forceFill(['discord_webhook_url' => DISCORD_HOOK])->save();
    foreach ($ticked as $kind) {
        NotificationRouting::set($user, $kind, NotificationKinds::DISCORD, true);
    }
    $user->save();

    return $user->fresh();
}

function notifyKind(User $user, string $kind, ?string $tone = null): void
{
    $details = match ($kind) {
        NotificationKinds::PRODUCT_UPDATE => ['product' => 'Chat Tower', 'version' => 2],
        default => [],
    };
    $user->notify(new OverlabelsNotification(NotificationPayload::make(kind: $kind, title: 'Chat Tower just got updated', body: 'Version 2', tone: $tone, details: $details)));
}

it('stores the webhook URL encrypted and never hands it back', function () {
    $user = discordUser();

    $raw = DB::table('users')->where('id', $user->id)->value('discord_webhook_url');
    expect($raw)->not->toBe(DISCORD_HOOK)->not->toContain('webhooks')
        ->and($user->discord_webhook_url)->toBe(DISCORD_HOOK)
        ->and($user->toArray())->not->toHaveKey('discord_webhook_url');

    $this->actingAs($user)->get(route('settings.notifications'))->assertOk()
        ->assertInertia(fn ($page) => $page->component('settings/Notifications')->where('discord.saved', true))
        ->assertDontSee('abcDEF-ghi_jkl', false);
});

it('accepts only Discord webhook URLs', function (string $url, bool $ok) {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->put(route('settings.notifications.discord'), ['url' => $url]);

    $ok ? $response->assertSessionHasNoErrors() : $response->assertSessionHasErrors('url');
    expect($user->fresh()->discord_webhook_url)->toBe($ok ? $url : null);
})->with([
    'discord.com' => [DISCORD_HOOK, true],
    'canary' => ['https://canary.discord.com/api/webhooks/1/abc', true],
    'another host' => ['https://evil.example/api/webhooks/1/abc', false],
    'lookalike host' => ['https://discord.com.evil.example/api/webhooks/1/abc', false],
    'http' => ['http://discord.com/api/webhooks/1/abc', false],
    'not a webhook' => ['https://discord.com/channels/1/2', false],
]);

it('sends only the kinds the streamer ticked, and nothing without a webhook', function () {
    Http::fake(['discord.com/*' => Http::response(null, 204)]);

    notifyKind(discordUser(), NotificationKinds::PRODUCT_UPDATE);
    Http::assertNothingSent();

    $noHook = User::factory()->create();
    NotificationRouting::set($noHook, NotificationKinds::PRODUCT_UPDATE, NotificationKinds::DISCORD, true);
    $noHook->save();
    notifyKind($noHook, NotificationKinds::PRODUCT_UPDATE);
    Http::assertNothingSent();

    notifyKind(discordUser([NotificationKinds::PRODUCT_UPDATE]), NotificationKinds::PRODUCT_UPDATE);
    Http::assertSentCount(1);
    Http::assertSent(fn (HttpRequest $request) => $request->url() === DISCORD_HOOK
        && $request['embeds'][0]['title'] === "\u{1F504} Chat Tower just got updated"
        && $request['embeds'][0]['description'] === 'Version 2'
        && $request['allowed_mentions'] === ['parse' => []]);
});

it('colours and marks the embed by tone', function (string $tone, int $colour, string $symbol) {
    $embed = DiscordWebhook::embed(['kind' => NotificationKinds::ANNOUNCEMENT, 'title' => 'Hello', 'tone' => $tone], 'https://overlabels.test/notifications');

    expect($embed['color'])->toBe($colour)
        ->and($embed['title'])->toBe($symbol.' Hello')
        ->and($embed['url'])->toBe('https://overlabels.test/notifications');
})->with([
    ['updated', 0x3B82F6, "\u{1F504}"],
    ['success', 0x22C55E, "\u{2705}"],
    ['problem', 0xF97316, "\u{26A0}\u{FE0F}"],
    ['removal', 0xEF4444, "\u{1F6D1}"],
    ['news', 0x8B5CF6, "\u{1F4E3}"],
    ['neutral', 0xA1A1AA, "\u{1F514}"],
]);

it('links a removal notice to its own page and never posts the facts', function () {
    Http::fake(['discord.com/*' => Http::response(null, 204)]);
    $user = discordUser([NotificationKinds::REMOVAL_NOTICE]);

    RemovalNotices::send($user, 'removed', 'your overlay "Neon"', 'Terms, section 4.2', 'Secret facts.');

    $id = $user->notifications()->where('kind', NotificationKinds::REMOVAL_NOTICE)->value('id');
    Http::assertSent(fn (HttpRequest $request) => $request['embeds'][0]['url'] === url('/notices/'.$id)
        && ! str_contains(json_encode($request->data()), 'Secret facts'));
});

it('sends nothing to Discord when the sender rolls back', function () {
    Http::fake(['discord.com/*' => Http::response(null, 204)]);
    $user = discordUser([NotificationKinds::REMOVAL_NOTICE]);

    try {
        DB::transaction(function () use ($user) {
            RemovalNotices::send($user, 'removed', 'your overlay "Neon"', 'r', 'f');
            throw new RuntimeException('the removal failed');
        });
    } catch (RuntimeException) {
    }

    Http::assertNothingSent();
});

it('reports a dead webhook once, in-app, and stops sending to it', function (int $status) {
    Http::fake(['discord.com/*' => Http::response(['message' => 'Unknown Webhook'], $status)]);
    $user = discordUser([NotificationKinds::PRODUCT_UPDATE, NotificationKinds::PROBLEM]);

    notifyKind($user, NotificationKinds::PRODUCT_UPDATE);
    notifyKind($user->fresh(), NotificationKinds::PRODUCT_UPDATE);
    SendDiscordNotification::markDead($user->fresh());

    $problems = $user->notifications()->where('kind', NotificationKinds::PROBLEM)->get();
    expect($user->fresh()->discord_webhook_failed_at)->not->toBeNull()
        ->and($problems)->toHaveCount(1)
        ->and($problems->first()->data['title'])->toBe('Your Discord webhook stopped working');
    // The first send found it dead; the second never tried, and the problem notice itself was not sent there.
    Http::assertSentCount(1);
})->with([401, 404]);

it('starts again when the webhook is saved anew', function () {
    $user = discordUser();
    $user->forceFill(['discord_webhook_failed_at' => now()])->save();

    $this->actingAs($user)->put(route('settings.notifications.discord'), ['url' => DISCORD_HOOK])->assertSessionHasNoErrors();

    expect($user->fresh()->discord_webhook_failed_at)->toBeNull();
});

it('retries anything that is not a dead webhook', function () {
    Http::fake(['discord.com/*' => Http::response(null, 500)]);
    $user = discordUser();

    expect(fn () => (new SendDiscordNotification($user->id, 'id', NotificationKinds::NEWS, ['title' => 't', 'body' => null, 'link' => null, 'tone' => 'news', 'details' => []]))->handle())
        ->toThrow(RuntimeException::class);
    expect($user->fresh()->discord_webhook_failed_at)->toBeNull();
});

it('sends a test message on request, and only reports a dead webhook there', function () {
    $user = discordUser();

    Http::fake(['discord.com/*' => Http::sequence()->push(null, 204)->push(['message' => 'Unknown Webhook'], 404)]);
    $this->actingAs($user)->post(route('settings.notifications.discord.test'))->assertSessionHasNoErrors();
    Http::assertSent(fn (HttpRequest $request) => $request['embeds'][0]['title'] === "\u{1F514} Test from Overlabels");

    $this->actingAs($user)->post(route('settings.notifications.discord.test'))->assertSessionHasErrors('url');
    expect($user->fresh()->discord_webhook_failed_at)->toBeNull();
});

it('saves the grid, keeps locked cells on and refuses unknown kinds', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->patch(route('settings.notifications.update'), ['routes' => [
        NotificationKinds::NEWS => [NotificationKinds::IN_APP => false, NotificationKinds::DISCORD => true],
        NotificationKinds::REMOVAL_NOTICE => [NotificationKinds::IN_APP => false],
    ]])->assertSessionHasNoErrors();

    $user->refresh();
    expect(NotificationRouting::wants($user, NotificationKinds::NEWS, NotificationKinds::IN_APP))->toBeFalse()
        ->and(NotificationRouting::wants($user, NotificationKinds::NEWS, NotificationKinds::DISCORD))->toBeTrue()
        ->and(NotificationRouting::wants($user, NotificationKinds::REMOVAL_NOTICE, NotificationKinds::IN_APP))->toBeTrue();

    $this->actingAs($user)->patch(route('settings.notifications.update'), ['routes' => ['sales' => ['in_app' => true]]])
        ->assertSessionHasErrors('routes');
});
