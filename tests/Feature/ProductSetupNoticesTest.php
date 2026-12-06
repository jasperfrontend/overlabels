<?php

use App\Models\BotChatOutbox;
use App\Models\BotToken;
use App\Models\OverlayAccessLog;
use App\Models\OverlayAccessToken;
use App\Models\OverlayTemplate;
use App\Models\ProductInstall;
use App\Models\RecipeInstance;
use App\Models\User;
use App\Notifications\NotificationKinds;
use App\Services\BotModeratedChannels;
use App\Services\Recipes\ProductSetupNotices;
use App\Services\Recipes\RecipeCatalog;
use App\Services\Recipes\RecipeInstaller;
use App\Support\ProductDesigner;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

uses(DatabaseTransactions::class);

/**
 * One reminder a day after an install that is still unfinished, and one
 * "fully set up" (plus, for a bot product, one chat line) when it finishes.
 * Chat Checkin is the fixture: it needs the bot, a moderator, and its globe
 * loaded in OBS.
 */
function setupNoticeUser(): User
{
    return User::factory()->create([
        'twitch_id' => (string) fake()->unique()->randomNumber(9),
        'twitch_data' => ['login' => 'setupnotice'.fake()->unique()->randomNumber(5)],
        'bot_enabled' => true,
    ]);
}

function setupNoticeInstall(User $user, int $hoursAgo = 0): ProductInstall
{
    $catalog = app(RecipeCatalog::class);
    $instance = app(RecipeInstaller::class)->install($catalog->sync($catalog->find('chat-checkin')), $user, 'chat_checkin');

    $install = ProductInstall::where('recipe_instance_id', $instance->id)->firstOrFail();
    $install->update(['installed_at' => now()->subHours($hoursAgo)]);

    return $install->refresh();
}

/** Twitch's answer to "which channels does the bot moderate": true, false or no answer. */
function setupNoticeModded(User $user, ?bool $modded): void
{
    BotToken::updateOrCreate(['account' => 'overlabels'], [
        'access_token' => 'bot-access',
        'refresh_token' => 'bot-refresh',
        'expires_at' => now()->addHour()->timestamp,
        'obtained_at' => now()->timestamp,
        'scopes' => ['user:bot', BotModeratedChannels::SCOPE],
    ]);

    // One fake for the whole test, reading the answer at request time: a
    // second Http::fake() adds a stub behind the first instead of replacing it.
    app()->instance('setupNotice.modded', match ($modded) {
        true => 'yes',
        false => 'no',
        null => 'unknown',
    });
    if (! app()->bound('setupNotice.faked')) {
        app()->instance('setupNotice.faked', true);
        Http::fake(['api.twitch.tv/helix/moderation/channels*' => function () use ($user) {
            $now = app('setupNotice.modded');

            return $now === 'unknown'
                ? Http::response([], 503)
                : Http::response(['data' => $now === 'yes' ? [['broadcaster_id' => $user->twitch_id]] : []]);
        }]);
    }
}

/** OBS loading the product's overlay through a link: a real one, or the designer's preview. */
function setupNoticeLoad(ProductInstall $install, bool $preview = false): void
{
    $instance = RecipeInstance::findOrFail($install->recipe_instance_id);
    $token = OverlayAccessToken::create([
        'user_id' => $install->user_id,
        'name' => 'OBS',
        'token_hash' => hash('sha256', Str::random(40)),
        'token_prefix' => Str::lower(Str::random(8)),
        'is_active' => true,
        'metadata' => $preview ? ['purpose' => ProductDesigner::TOKEN_PURPOSE] : null,
    ]);

    OverlayTemplate::whereIn('id', array_values($instance->primitive_map['overlays'] ?? []))
        ->where('type', '!=', 'alert')
        ->each(fn (OverlayTemplate $overlay) => OverlayAccessLog::create([
            'token_id' => $token->id,
            'template_slug' => $overlay->slug,
            'accessed_at' => now(),
        ]));
}

function setupNoticesOf(User $user, string $kind)
{
    return $user->notifications()->where('kind', $kind)->get();
}

function runSetupNotices(): void
{
    Cache::flush();
    app(ProductSetupNotices::class)->run();
}

beforeEach(function () {
    Cache::flush();
    config(['services.twitchbot.user_id' => '1130071166', 'services.twitchbot.client_id' => 'bot-client']);
});

it('reminds once, a day after the install, to mod the bot when the globe is already in OBS', function () {
    $user = setupNoticeUser();
    $install = setupNoticeInstall($user, hoursAgo: 25);
    setupNoticeModded($user, false);
    setupNoticeLoad($install);

    runSetupNotices();
    runSetupNotices();

    $reminders = setupNoticesOf($user, NotificationKinds::UNFINISHED_SETUP);
    expect($reminders)->toHaveCount(1)
        ->and($reminders[0]->data['title'])->toBe('Chat Checkin is not finished yet')
        ->and($reminders[0]->data['body'])->toBe("Hey, we noticed you haven't finished installing something. There's 1 step missing before you can show Chat Checkin on your stream: type /mod overlabels in your own chat. Click here to make that work for you!")
        ->and($reminders[0]->data['link'])->toBe('/products/chat-checkin/install')
        ->and($install->refresh()->reminded_at)->not->toBeNull()
        ->and(BotChatOutbox::where('user_id', $user->id)->count())->toBe(0);
});

it('reminds about OBS when the bot is a moderator but the globe never loaded', function () {
    $user = setupNoticeUser();
    setupNoticeInstall($user, hoursAgo: 25);
    setupNoticeModded($user, true);

    runSetupNotices();

    $reminders = setupNoticesOf($user, NotificationKinds::UNFINISHED_SETUP);
    expect($reminders)->toHaveCount(1)
        ->and($reminders[0]->data['body'])->toBe("Hey, we noticed you haven't finished installing something. There's 1 step missing before you can show Chat Checkin on your stream: add it to OBS as a browser source. Click here to make that work for you!")
        ->and(BotChatOutbox::where('user_id', $user->id)->count())->toBe(0);
});

it('counts every open step and names the first when more than one is missing', function () {
    $user = setupNoticeUser();
    setupNoticeInstall($user, hoursAgo: 25);
    setupNoticeModded($user, false);

    runSetupNotices();

    expect(setupNoticesOf($user, NotificationKinds::UNFINISHED_SETUP)[0]->data['body'])
        ->toBe("Hey, we noticed you haven't finished installing something. There are 2 steps missing before you can show Chat Checkin on your stream. The first one: type /mod overlabels in your own chat. Click here to make that work for you!");
});

it('does not count the designer preview as the globe loading in OBS', function () {
    $user = setupNoticeUser();
    $install = setupNoticeInstall($user, hoursAgo: 25);
    setupNoticeModded($user, true);
    setupNoticeLoad($install, preview: true);

    runSetupNotices();

    expect(setupNoticesOf($user, NotificationKinds::UNFINISHED_SETUP))->toHaveCount(1)
        ->and(setupNoticesOf($user, NotificationKinds::SUCCESS))->toHaveCount(0);
});

it('does not remind within the first day', function () {
    $user = setupNoticeUser();
    setupNoticeInstall($user, hoursAgo: 23);
    setupNoticeModded($user, false);

    runSetupNotices();

    expect(setupNoticesOf($user, NotificationKinds::UNFINISHED_SETUP))->toHaveCount(0);
});

it('congratulates once, in the app and in chat, when the last step lands', function () {
    $user = setupNoticeUser();
    $install = setupNoticeInstall($user);
    setupNoticeModded($user, false);
    runSetupNotices();

    setupNoticeModded($user, true);
    setupNoticeLoad($install);
    runSetupNotices();
    runSetupNotices();

    $rewards = setupNoticesOf($user, NotificationKinds::SUCCESS);
    $lines = BotChatOutbox::where('user_id', $user->id)->pluck('message');
    expect($rewards)->toHaveCount(1)
        ->and($rewards[0]->data['title'])->toBe('Chat Checkin is fully set up')
        ->and($lines)->toHaveCount(1)
        ->and($lines[0])->toBe('You have successfully installed Chat Checkin and the bot can react in chat! Enjoy Chat Checkin! Should you ever have questions, please use our Discord: overlabels.com/discord')
        ->and($install->refresh()->completed_at)->not->toBeNull();
});

it('waits rather than congratulates while Twitch cannot say whether the bot is a moderator', function () {
    $user = setupNoticeUser();
    $install = setupNoticeInstall($user);
    setupNoticeModded($user, null);
    setupNoticeLoad($install);

    runSetupNotices();

    expect(setupNoticesOf($user, NotificationKinds::SUCCESS))->toHaveCount(0)
        ->and(BotChatOutbox::where('user_id', $user->id)->count())->toBe(0)
        ->and($install->refresh()->completed_at)->toBeNull();
});

it('closes an install that was already finished before the notices existed without a word', function () {
    $user = setupNoticeUser();
    $install = setupNoticeInstall($user, hoursAgo: 24 * 30);
    $install->update(['predates_setup_notices' => true]);
    setupNoticeModded($user, true);
    setupNoticeLoad($install);

    runSetupNotices();

    expect($user->notifications()->count())->toBe(0)
        ->and(BotChatOutbox::where('user_id', $user->id)->count())->toBe(0)
        ->and($install->refresh()->completed_at)->not->toBeNull();
});

it('reminds an older unfinished install, then congratulates it once it is fixed', function () {
    $user = setupNoticeUser();
    $install = setupNoticeInstall($user, hoursAgo: 24 * 30);
    $install->update(['predates_setup_notices' => true]);
    setupNoticeLoad($install);
    setupNoticeModded($user, false);

    runSetupNotices();
    expect(setupNoticesOf($user, NotificationKinds::UNFINISHED_SETUP))->toHaveCount(1)
        ->and($install->refresh()->predates_setup_notices)->toBeFalse();

    setupNoticeModded($user, true);
    runSetupNotices();

    expect(setupNoticesOf($user, NotificationKinds::SUCCESS))->toHaveCount(1)
        ->and(BotChatOutbox::where('user_id', $user->id)->count())->toBe(1);
});

it('says nothing about a product the catalogue no longer lists, whose page would 404', function () {
    $user = setupNoticeUser();
    $install = setupNoticeInstall($user, hoursAgo: 25);
    $install->instance->recipe->update(['slug' => 'donation_alert']);
    setupNoticeModded($user, false);

    runSetupNotices();

    expect($user->notifications()->count())->toBe(0)
        ->and($install->refresh()->reminded_at)->toBeNull();
});

it('leaves uninstalled products alone', function () {
    $user = setupNoticeUser();
    $install = setupNoticeInstall($user, hoursAgo: 25);
    $install->update(['uninstalled_at' => now()]);
    setupNoticeModded($user, false);

    runSetupNotices();

    expect($user->notifications()->count())->toBe(0);
});
