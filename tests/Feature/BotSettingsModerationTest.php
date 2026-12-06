<?php

use App\Models\BotToken;
use App\Models\User;
use App\Services\BotModeratedChannels;
use App\Support\ProductSetup;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

uses(DatabaseTransactions::class);

/**
 * The bot settings page says whether the bot is a moderator in the
 * streamer's chat, so the /mod overlabels step does not vanish the moment
 * the bot is switched on.
 */
function botSettingsUser(array $attrs = []): User
{
    return User::factory()->create(array_merge([
        'twitch_id' => '424242',
        'twitch_data' => ['login' => 'botsettingstester'],
        'bot_enabled' => true,
    ], $attrs));
}

function botSettingsToken(): void
{
    BotToken::updateOrCreate(['account' => 'overlabels'], [
        'access_token' => 'bot-access',
        'refresh_token' => 'bot-refresh',
        'expires_at' => now()->addHour()->timestamp,
        'obtained_at' => now()->timestamp,
        'scopes' => ['user:bot', BotModeratedChannels::SCOPE],
    ]);
}

function moderationOnPage(User $user): mixed
{
    $value = 'never loaded';

    test()->actingAs($user)
        ->get(route('settings.integrations.bot.show'))
        ->assertInertia(function (Assert $page) use (&$value) {
            $page->missing('moderation')
                ->loadDeferredProps(function (Assert $reload) use (&$value) {
                    $value = $reload->toArray()['props']['moderation'];
                });
        });

    return $value;
}

beforeEach(function () {
    Cache::flush();
    config(['services.twitchbot.user_id' => '1130071166', 'services.twitchbot.client_id' => 'bot-client']);
});

it('says modded when Twitch lists the channel among the ones the bot moderates', function () {
    botSettingsToken();
    Http::fake(['api.twitch.tv/helix/moderation/channels*' => Http::response(['data' => [['broadcaster_id' => '424242']]])]);

    expect(moderationOnPage(botSettingsUser()))->toBe('modded');
});

it('says not modded when Twitch does not list the channel', function () {
    botSettingsToken();
    Http::fake(['api.twitch.tv/helix/moderation/channels*' => Http::response(['data' => [['broadcaster_id' => '999']]])]);

    expect(moderationOnPage(botSettingsUser()))->toBe('not_modded');
});

it('says unknown when Twitch refuses, rather than accusing the streamer', function () {
    botSettingsToken();
    Http::fake(['api.twitch.tv/helix/moderation/channels*' => Http::response([], 503)]);

    expect(moderationOnPage(botSettingsUser()))->toBe('unknown');
});

it('says unknown when Twitch cannot be reached at all', function () {
    botSettingsToken();
    Http::fake(fn () => throw new ConnectionException('timed out'));

    expect(moderationOnPage(botSettingsUser()))->toBe('unknown');
});

it('asks Twitch afresh on every view instead of serving a cached no', function () {
    botSettingsToken();
    Http::fake(['api.twitch.tv/helix/moderation/channels*' => Http::sequence()
        ->push(['data' => []])
        ->push(['data' => [['broadcaster_id' => '424242']]])]);
    $user = botSettingsUser();

    expect(moderationOnPage($user))->toBe('not_modded')
        ->and(moderationOnPage($user))->toBe('modded');
});

it('checks nothing while the bot is off', function () {
    Http::fake();

    expect(moderationOnPage(botSettingsUser(['bot_enabled' => false])))->toBeNull();
    Http::assertNothingSent();
});

it('names the command of the bot product being installed', function () {
    $user = botSettingsUser(['bot_enabled' => false]);
    ProductSetup::start($user, 'chat-checkin');

    $this->actingAs($user)->get(route('settings.integrations.bot.show'))
        ->assertInertia(fn (Assert $page) => $page->where('setup_command', '!checkin'));
});

it('names no command outside an install flow', function () {
    $this->actingAs(botSettingsUser(['bot_enabled' => false]))->get(route('settings.integrations.bot.show'))
        ->assertInertia(fn (Assert $page) => $page->where('setup_command', null));
});
