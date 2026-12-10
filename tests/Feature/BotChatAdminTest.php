<?php

use App\Jobs\SyncLivingTitle;
use App\Models\BotAlias;
use App\Models\BotChatOutbox;
use App\Models\BotCommand;
use App\Models\User;
use App\Services\OverloadReports\BusyStretch;
use App\Services\TwitchScopeService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;

uses(DatabaseTransactions::class);

beforeEach(function () {
    config(['services.twitchbot.listener_secret' => 'test-bot-secret']);
});

function adminUser(string $login = 'streamer_b'): User
{
    return User::factory()->create([
        'bot_enabled' => true,
        'twitch_data' => ['login' => $login],
        'twitch_id' => (string) fake()->unique()->randomNumber(9),
    ]);
}

function managePayload(array $overrides = []): array
{
    return array_merge([
        'channel_login' => 'streamer_b',
        'chatter_id' => '11111',
        'chatter_login' => 'somemod',
        'chatter_display_name' => 'SomeMod',
        'badges' => ['moderator'],
        'subject' => 'cmd',
        'action' => 'add',
    ], $overrides);
}

function postManage(array $payload): TestResponse
{
    return test()->postJson(
        '/api/internal/bot/manage',
        $payload,
        ['X-Internal-Secret' => 'test-bot-secret'],
    );
}

// ──────────────────────────────────────────────────────────────────────────────
// cmd: add / edit / delete / options
// ──────────────────────────────────────────────────────────────────────────────

it('cmd add creates a Bot Command and queues a chat reply', function () {
    $user = adminUser();

    postManage(managePayload([
        'name' => 'lol',
        'payload' => 'HAHA [[[bot:from_user]]]',
    ]))->assertOk();

    expect(BotCommand::where('user_id', $user->id)->where('command', 'lol')->exists())->toBeTrue();
    expect(BotChatOutbox::where('user_id', $user->id)->latest('id')->first()?->message)->toBe('added !lol');
});

it('strips leading ! from command names so `!ol cmd add !test foo` lands as `test`', function () {
    $user = adminUser();

    // Single bang on cmd add.
    postManage(managePayload([
        'name' => '!greet',
        'payload' => 'hello [[[bot:from_user]]]',
    ]))->assertOk();
    expect(BotCommand::where('user_id', $user->id)->where('command', 'greet')->exists())->toBeTrue();
    expect(BotChatOutbox::where('user_id', $user->id)->latest('id')->first()?->message)->toBe('added !greet');

    // Double bang on cmd delete - ltrim strips all leading `!` chars.
    postManage(managePayload([
        'action' => 'delete',
        'name' => '!!greet',
    ]))->assertOk();
    expect(BotCommand::where('user_id', $user->id)->where('command', 'greet')->exists())->toBeFalse();

    // Leading bang on alias add - name stripped to plain, target_template's
    // own leading bang stripped by the alias validator.
    postManage(managePayload([
        'subject' => 'alias',
        'action' => 'add',
        'name' => '!w',
        'payload' => '!increment wins {1}',
    ]))->assertOk();
    $alias = BotAlias::where('user_id', $user->id)->where('command', 'w')->first();
    expect($alias)->not->toBeNull();
    expect($alias->target_template)->toBe('increment wins {1}');
});

it('cmd add rejects collision with a builtin', function () {
    $user = adminUser();

    postManage(managePayload([
        'name' => 'reset',
        'payload' => 'denied',
    ]))->assertOk();

    expect(BotCommand::where('user_id', $user->id)->where('command', 'reset')->exists())->toBeFalse();
    expect(BotChatOutbox::where('user_id', $user->id)->latest('id')->first()?->message)
        ->toStartWith('error:')
        ->toContain('built-in');
});

it('cmd add rejects a reply that starts with a slash command', function () {
    $user = adminUser();

    postManage(managePayload([
        'name' => 'vanish',
        'payload' => '/timeout [[[bot:from_user]]] 1',
    ]))->assertOk();

    expect(BotCommand::where('user_id', $user->id)->where('command', 'vanish')->exists())->toBeFalse();
    expect(BotChatOutbox::where('user_id', $user->id)->latest('id')->first()?->message)
        ->toStartWith('error:')
        ->toContain("can't start with '/'");
});

it('cmd edit updates the reply payload', function () {
    $user = adminUser();
    BotCommand::create([
        'user_id' => $user->id,
        'command' => 'discord',
        'permission_level' => 'everyone',
        'cooldown_seconds' => 0,
        'reply' => 'old text',
        'enabled' => true,
    ]);

    postManage(managePayload([
        'action' => 'edit',
        'name' => 'discord',
        'payload' => 'new text [[[bot:from_user]]]',
    ]))->assertOk();

    expect(BotCommand::where('user_id', $user->id)->where('command', 'discord')->first()?->reply)
        ->toBe('new text [[[bot:from_user]]]');
});

it('cmd delete removes the command', function () {
    $user = adminUser();
    BotCommand::create([
        'user_id' => $user->id,
        'command' => 'gone',
        'permission_level' => 'everyone',
        'cooldown_seconds' => 0,
        'reply' => 'bye',
        'enabled' => true,
    ]);

    postManage(managePayload([
        'action' => 'delete',
        'name' => 'gone',
    ]))->assertOk();

    expect(BotCommand::where('user_id', $user->id)->where('command', 'gone')->exists())->toBeFalse();
});

it('cmd options sets cooldown', function () {
    $user = adminUser();
    BotCommand::create([
        'user_id' => $user->id,
        'command' => 'slow',
        'permission_level' => 'everyone',
        'cooldown_seconds' => 0,
        'reply' => 'yo',
        'enabled' => true,
    ]);

    postManage(managePayload([
        'action' => 'options',
        'name' => 'slow',
        'option' => 'cooldown',
        'value' => '30',
    ]))->assertOk();

    expect(BotCommand::where('user_id', $user->id)->where('command', 'slow')->first()?->cooldown_seconds)->toBe(30);
});

it('cmd options canonicalises permission shortforms', function () {
    $user = adminUser();
    BotCommand::create([
        'user_id' => $user->id,
        'command' => 'mod_only',
        'permission_level' => 'everyone',
        'cooldown_seconds' => 0,
        'reply' => 'yo',
        'enabled' => true,
    ]);

    postManage(managePayload([
        'action' => 'options',
        'name' => 'mod_only',
        'option' => 'permission',
        'value' => 'mod',
    ]))->assertOk();

    expect(BotCommand::where('user_id', $user->id)->where('command', 'mod_only')->first()?->permission_level)
        ->toBe('moderator');
});

it('cmd options rejects out-of-range cooldown', function () {
    $user = adminUser();
    BotCommand::create([
        'user_id' => $user->id,
        'command' => 'slow',
        'permission_level' => 'everyone',
        'cooldown_seconds' => 5,
        'reply' => 'yo',
        'enabled' => true,
    ]);

    postManage(managePayload([
        'action' => 'options',
        'name' => 'slow',
        'option' => 'cooldown',
        'value' => '999999',
    ]))->assertOk();

    expect(BotCommand::where('user_id', $user->id)->where('command', 'slow')->first()?->cooldown_seconds)->toBe(5);
    expect(BotChatOutbox::where('user_id', $user->id)->latest('id')->first()?->message)
        ->toContain('0 and 86400');
});

it('cmd options destroy sets a self-destruct timer', function () {
    $user = adminUser();
    BotCommand::create([
        'user_id' => $user->id,
        'command' => 'temp',
        'permission_level' => 'everyone',
        'cooldown_seconds' => 0,
        'reply' => 'fleeting',
        'enabled' => true,
    ]);

    postManage(managePayload([
        'action' => 'options',
        'name' => 'temp',
        'option' => 'destroy',
        'value' => '12',
    ]))->assertOk();

    $command = BotCommand::where('user_id', $user->id)->where('command', 'temp')->first();
    expect($command->destroy_at)->not->toBeNull();
    expect($command->destroy_at->between(now()->addHours(12)->subMinute(), now()->addHours(12)->addMinute()))->toBeTrue();
    expect(BotChatOutbox::where('user_id', $user->id)->latest('id')->first()?->message)
        ->toContain('destroyed in 12h');
});

it('cmd options destroy 0 cancels a pending timer', function () {
    $user = adminUser();
    BotCommand::create([
        'user_id' => $user->id,
        'command' => 'temp',
        'permission_level' => 'everyone',
        'cooldown_seconds' => 0,
        'reply' => 'fleeting',
        'enabled' => true,
        'destroy_at' => now()->addHours(3),
    ]);

    postManage(managePayload([
        'action' => 'options',
        'name' => 'temp',
        'option' => 'destroy',
        'value' => '0',
    ]))->assertOk();

    expect(BotCommand::where('user_id', $user->id)->where('command', 'temp')->first()?->destroy_at)->toBeNull();
    expect(BotChatOutbox::where('user_id', $user->id)->latest('id')->first()?->message)
        ->toContain('cancelled');
});

it('cmd options destroy rejects out-of-range and non-numeric values', function () {
    $user = adminUser();
    BotCommand::create([
        'user_id' => $user->id,
        'command' => 'temp',
        'permission_level' => 'everyone',
        'cooldown_seconds' => 0,
        'reply' => 'fleeting',
        'enabled' => true,
    ]);

    postManage(managePayload([
        'action' => 'options',
        'name' => 'temp',
        'option' => 'destroy',
        'value' => '99999',
    ]))->assertOk();
    expect(BotCommand::where('user_id', $user->id)->where('command', 'temp')->first()?->destroy_at)->toBeNull();

    postManage(managePayload([
        'action' => 'options',
        'name' => 'temp',
        'option' => 'destroy',
        'value' => 'soon',
    ]))->assertOk();
    expect(BotCommand::where('user_id', $user->id)->where('command', 'temp')->first()?->destroy_at)->toBeNull();
    expect(BotChatOutbox::where('user_id', $user->id)->latest('id')->first()?->message)
        ->toContain('whole number of hours');
});

it('alias options destroy is refused (commands only)', function () {
    $user = adminUser();
    BotAlias::create([
        'user_id' => $user->id,
        'command' => 'w',
        'target_template' => 'increment wins {1}',
        'permission_level' => 'moderator',
        'cooldown_seconds' => 0,
        'enabled' => true,
    ]);

    postManage(managePayload([
        'subject' => 'alias',
        'action' => 'options',
        'name' => 'w',
        'option' => 'destroy',
        'value' => '12',
    ]))->assertOk();

    expect(BotChatOutbox::where('user_id', $user->id)->latest('id')->first()?->message)
        ->toContain('only works on commands');
});

// ──────────────────────────────────────────────────────────────────────────────
// alias: add / delete / options
// ──────────────────────────────────────────────────────────────────────────────

it('alias add creates a Bot Alias', function () {
    $user = adminUser();

    postManage(managePayload([
        'subject' => 'alias',
        'action' => 'add',
        'name' => 'w',
        'payload' => '!increment wins {1}',
    ]))->assertOk();

    $alias = BotAlias::where('user_id', $user->id)->where('command', 'w')->first();
    expect($alias)->not->toBeNull();
    expect($alias->target_template)->toBe('increment wins {1}');
    expect($alias->permission_level)->toBe('moderator');
});

it('alias add rejects self-loop', function () {
    $user = adminUser();

    postManage(managePayload([
        'subject' => 'alias',
        'action' => 'add',
        'name' => 'w',
        'payload' => '!w wins {1}',
    ]))->assertOk();

    expect(BotAlias::where('user_id', $user->id)->where('command', 'w')->exists())->toBeFalse();
    expect(BotChatOutbox::where('user_id', $user->id)->latest('id')->first()?->message)
        ->toContain('point to itself');
});

it('alias delete removes the alias', function () {
    $user = adminUser();
    BotAlias::create([
        'user_id' => $user->id,
        'command' => 'gone',
        'target_template' => 'increment wins',
        'permission_level' => 'moderator',
        'cooldown_seconds' => 0,
        'enabled' => true,
    ]);

    postManage(managePayload([
        'subject' => 'alias',
        'action' => 'delete',
        'name' => 'gone',
    ]))->assertOk();

    expect(BotAlias::where('user_id', $user->id)->where('command', 'gone')->exists())->toBeFalse();
});

// ──────────────────────────────────────────────────────────────────────────────
// list / help / gates
// ──────────────────────────────────────────────────────────────────────────────

it('list returns the user commands as a single chat line', function () {
    $user = adminUser();
    BotCommand::create([
        'user_id' => $user->id,
        'command' => 'discord',
        'permission_level' => 'everyone',
        'cooldown_seconds' => 0,
        'reply' => 'd',
        'enabled' => true,
    ]);
    BotAlias::create([
        'user_id' => $user->id,
        'command' => 'w',
        'target_template' => 'increment wins {1}',
        'permission_level' => 'moderator',
        'cooldown_seconds' => 0,
        'enabled' => true,
    ]);

    postManage(managePayload([
        'subject' => 'list',
        'action' => '',
    ]))->assertOk();

    $msg = BotChatOutbox::where('user_id', $user->id)->latest('id')->first()?->message;
    expect($msg)->toContain('commands: !discord')->toContain('aliases: !w');
});

it('help returns a usage line', function () {
    adminUser();

    postManage(managePayload([
        'subject' => 'help',
        'action' => '',
    ]))->assertOk();

    expect(BotChatOutbox::latest('id')->first()?->message)->toContain('!ol');
});

// ──────────────────────────────────────────────────────────────────────────────
// title: the living Twitch title from chat
// ──────────────────────────────────────────────────────────────────────────────

it('title set saves the template, switches it on and renders at once', function () {
    Queue::fake();
    $user = adminUser();
    $user->update(['twitch_scopes' => TwitchScopeService::REQUIRED_SCOPES]);

    postManage(managePayload([
        'subject' => 'title',
        'action' => 'set',
        'payload' => 'Road to 2K | [[[followers_total]]] followers',
    ]))->assertOk();

    $settings = $user->fresh()->livingTitle();
    expect($settings['template'])->toBe('Road to 2K | [[[followers_total]]] followers');
    expect($settings['enabled'])->toBeTrue();
    expect(BotChatOutbox::where('user_id', $user->id)->latest('id')->first()?->message)
        ->toStartWith('title template saved, rendering as: Road to 2K |');
    Queue::assertPushed(SyncLivingTitle::class, 1);
});

it('title set refuses channel_title with the same sentence the settings page uses', function () {
    Queue::fake();
    $user = adminUser();

    postManage(managePayload([
        'subject' => 'title',
        'action' => 'set',
        'payload' => 'Now: [[[channel_title]]]',
    ]))->assertOk();

    expect($user->fresh()->livingTitle()['enabled'])->toBeFalse();
    expect(BotChatOutbox::where('user_id', $user->id)->latest('id')->first()?->message)
        ->toStartWith('error: ')->toContain('feed on itself');
    Queue::assertNothingPushed();
});

it('title set without text, a bare title, and an unknown verb each hint at the verbs', function (string $action, string $expected) {
    $user = adminUser();

    postManage(managePayload(['subject' => 'title', 'action' => $action, 'payload' => '']))->assertOk();

    expect(BotChatOutbox::where('user_id', $user->id)->latest('id')->first()?->message)->toStartWith($expected);
})->with([
    'bare' => ['', 'do you mean !ol title [set, show, resume, off]'],
    'unknown verb' => ['road', 'do you mean !ol title [set, show, resume, off]'],
    'set without text' => ['set', 'usage: !ol title set <text>'],
]);

it('title show, resume and off report and change the state', function () {
    Queue::fake();
    $user = adminUser();
    $user->setPreference('living_title.enabled', true);
    $user->setPreference('living_title.template', '[[[followers_total]]] followers');
    $user->setPreference('living_title.last_written', '1234 followers');
    $user->setPreference('living_title.paused', true);
    $user->setPreference('living_title.paused_title', 'Typed on Twitch');
    $user->save();

    postManage(managePayload(['subject' => 'title', 'action' => 'show']))->assertOk();
    expect(BotChatOutbox::where('user_id', $user->id)->latest('id')->first()?->message)
        ->toContain('title template: [[[followers_total]]] followers')
        ->toContain('paused')
        ->toContain('last written to Twitch: 1234 followers');

    postManage(managePayload(['subject' => 'title', 'action' => 'resume']))->assertOk();
    expect($user->fresh()->livingTitle()['paused'])->toBeFalse();
    Queue::assertPushed(SyncLivingTitle::class, 1);

    postManage(managePayload(['subject' => 'title', 'action' => 'resume']))->assertOk();
    expect(BotChatOutbox::where('user_id', $user->id)->latest('id')->first()?->message)->toBe('title is not paused');

    postManage(managePayload(['subject' => 'title', 'action' => 'off']))->assertOk();
    $settings = $user->fresh()->livingTitle();
    expect($settings['enabled'])->toBeFalse();
    expect($settings['last_written'])->toBeNull();
    expect(BotChatOutbox::where('user_id', $user->id)->latest('id')->first()?->message)->toStartWith('title updates off');
});

it('title obeys the same mod-or-broadcaster gate as every other !ol verb', function () {
    $user = adminUser();

    postManage(managePayload(['subject' => 'title', 'action' => 'set', 'payload' => 'x', 'badges' => ['vip']]))
        ->assertOk()
        ->assertJson(['queued' => false, 'reason' => 'gate']);

    expect($user->fresh()->livingTitle()['template'])->toBe('');
});

it('rejects non-mod chatters', function () {
    $user = adminUser();

    postManage(managePayload([
        'badges' => [],
        'name' => 'denied',
        'payload' => 'noooo',
    ]))->assertOk()->assertJson(['queued' => false, 'reason' => 'gate']);

    expect(BotCommand::where('user_id', $user->id)->where('command', 'denied')->exists())->toBeFalse();
});

it('!ol discord points chat at the Overlabels Discord, whatever follows it', function () {
    adminUser();
    $reply = 'If you have questions about Overlabels, the best place to ask is our Discord. Please visit https://overlabels.com/discord';

    postManage(managePayload(['subject' => 'discord', 'action' => '']))
        ->assertOk()
        ->assertJsonPath('reply', $reply);

    postManage(managePayload(['subject' => 'discord', 'action' => 'please', 'badges' => ['broadcaster']]))
        ->assertJsonPath('reply', $reply);
});

it('!ol discord obeys the same mod-or-broadcaster gate as every other !ol verb', function () {
    adminUser();

    postManage(managePayload(['subject' => 'discord', 'action' => '', 'badges' => ['vip', 'subscriber']]))
        ->assertOk()
        ->assertJson(['queued' => false, 'reason' => 'gate']);
});

it('!ol help answers with a link to the help page, whatever the topic', function () {
    adminUser();
    $link = 'everything !ol can do is explained at https://overlabels.com/help/bot/commands#ol-chat-admin';

    postManage(managePayload(['subject' => 'help', 'action' => '']))
        ->assertOk()
        ->assertJsonPath('reply', $link);

    postManage(managePayload(['subject' => 'help', 'action' => '', 'name' => 'tags']))
        ->assertJsonPath('reply', $link);
});

it('answers a bare !ol and an unknown subject by pointing at !ol help', function () {
    adminUser();

    postManage(managePayload(['subject' => '', 'action' => '']))
        ->assertOk()
        ->assertJsonPath('reply', 'try !ol help');

    postManage(managePayload(['subject' => 'banana', 'action' => 'split']))
        ->assertOk()
        ->assertJsonPath('reply', 'unknown !ol command - try !ol help');
});

it('returns channel_not_found for an unknown login', function () {
    postManage(managePayload([
        'channel_login' => 'nobody_here',
    ]))->assertOk()->assertJson(['queued' => false, 'reason' => 'channel_not_found']);
});

it('refuses requests without the internal secret header', function () {
    test()->postJson('/api/internal/bot/manage', managePayload())
        ->assertStatus(403);
});

// ──────────────────────────────────────────────────────────────────────────────
// report: the Overlabels Overload Report opt-out (#345)
// ──────────────────────────────────────────────────────────────────────────────

it('!ol report stop switches Overload Reports off and says how to get them back', function () {
    $user = adminUser();
    expect(BusyStretch::settings($user)['enabled'])->toBeTrue();

    postManage(managePayload(['subject' => 'report', 'action' => 'stop']))
        ->assertOk()
        ->assertJsonPath('reply', 'Overload Reports are off - switch them back on at https://overlabels.com/settings/overload-report');

    expect(BusyStretch::settings($user->fresh())['enabled'])->toBeFalse();

    postManage(managePayload(['subject' => 'report', 'action' => 'stop']))
        ->assertJsonPath('reply', 'Overload Reports are already off - switch them back on at https://overlabels.com/settings/overload-report');
});

it('!ol report with another verb answers with the one it knows, and changes nothing', function () {
    $user = adminUser();

    postManage(managePayload(['subject' => 'report', 'action' => 'start']))
        ->assertJsonPath('reply', 'do you mean !ol report stop');

    expect(BusyStretch::settings($user->fresh())['enabled'])->toBeTrue();
});
