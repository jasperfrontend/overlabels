<?php

use App\Models\BotAlias;
use App\Models\BotCommand;
use App\Models\ListAppender;
use App\Models\ListMetaCommand;
use App\Models\OptionSet;
use App\Models\User;
use App\Services\Bot\BotAliasValidator;
use App\Services\Bot\BotCommandValidator;
use App\Support\CommandNames;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Validation\ValidationException;

uses(DatabaseTransactions::class);

/**
 * Built-ins, Bot Commands, aliases, recipe triggers, list append commands and
 * the !list meta-command are one namespace in chat, and the command map settles
 * a clash silently. Each save path used to check its own subset: a Bot Command
 * called `apple` saved fine and quietly took `!apple` from the apple appender.
 */
function namesUser(): User
{
    return User::factory()->create(['twitch_id' => (string) fake()->unique()->randomNumber(9)]);
}

function appleAppender(User $user): ListAppender
{
    $list = OptionSet::create(['user_id' => $user->id, 'slug' => 'apple', 'items' => []]);

    return ListAppender::create([
        'user_id' => $user->id,
        'target_list_id' => $list->id,
        'command' => 'apple',
        'value_template' => '[[[bot:from_user]]]',
        'dedup_policy' => ListAppender::DEDUP_NONE,
    ]);
}

function botCommandInput(string $command): array
{
    return [
        'command' => $command,
        'permission_level' => 'everyone',
        'cooldown_seconds' => 0,
        'reply' => 'hello',
        'enabled' => true,
    ];
}

function aliasInput(string $command): array
{
    return [
        'command' => $command,
        'target_template' => '!followage',
        'permission_level' => 'everyone',
        'cooldown_seconds' => 0,
        'enabled' => true,
    ];
}

function refusalFor(callable $save): string
{
    try {
        $save();
    } catch (ValidationException $e) {
        return $e->validator->errors()->first('command');
    }

    return '';
}

it('refuses a Bot Command named after a list append command', function () {
    $user = namesUser();
    appleAppender($user);

    $message = refusalFor(fn () => app(BotCommandValidator::class)->validateAndNormalize($user->id, botCommandInput('apple')));

    expect($message)->toBe("'!apple' is already your list append command for 'apple'. Pick a different name.");
});

it('refuses a Bot Command named after the !list meta-command', function () {
    $user = namesUser();
    ListMetaCommand::create(['user_id' => $user->id, 'command' => 'list', 'enabled' => true]);

    $message = refusalFor(fn () => app(BotCommandValidator::class)->validateAndNormalize($user->id, botCommandInput('list')));

    expect($message)->toBe("'!list' is already the command for your list actions. Pick a different name.");
});

it('refuses a Bot Command named after an alias, and lets it keep its own name on edit', function () {
    $user = namesUser();
    BotAlias::create(['user_id' => $user->id, 'command' => 'fa', 'target_template' => '!followage', 'permission_level' => 'everyone', 'cooldown_seconds' => 0, 'enabled' => true]);

    $message = refusalFor(fn () => app(BotCommandValidator::class)->validateAndNormalize($user->id, botCommandInput('fa')));
    expect($message)->toBe("'!fa' is already one of your aliases. Pick a different name.");

    $own = BotCommand::create(['user_id' => $user->id, 'command' => 'hello', 'reply' => 'hi', 'permission_level' => 'everyone', 'cooldown_seconds' => 0, 'enabled' => true]);
    $saved = app(BotCommandValidator::class)->validateAndNormalize($user->id, botCommandInput('hello'), $own);
    expect($saved['command'])->toBe('hello');
});

it('refuses an alias named after a list append command', function () {
    $user = namesUser();
    appleAppender($user);

    $message = refusalFor(fn () => app(BotAliasValidator::class)->validateAndNormalize($user->id, aliasInput('apple')));

    expect($message)->toBe("'!apple' is already your list append command for 'apple'. Pick a different name.");
});

it('refuses a list append command named after an alias', function () {
    $user = namesUser();
    BotAlias::create(['user_id' => $user->id, 'command' => 'join', 'target_template' => '!followage', 'permission_level' => 'everyone', 'cooldown_seconds' => 0, 'enabled' => true]);
    $queue = OptionSet::create(['user_id' => $user->id, 'slug' => 'queue', 'items' => []]);

    $this->actingAs($user)->postJson("/lists/{$queue->id}/appenders", [
        'command' => 'join',
        'permission_level' => 'everyone',
        'cooldown_seconds' => 0,
        'value_template' => '[[[bot:from_user]]]',
        'dedup_policy' => 'none',
    ])->assertStatus(422)
        ->assertJsonPath('errors.command.0', "'!join' is already one of your aliases. Pick a different name.");
});

it('refuses a !list meta-command named after an alias', function () {
    $user = namesUser();
    BotAlias::create(['user_id' => $user->id, 'command' => 'l', 'target_template' => '!followage', 'permission_level' => 'everyone', 'cooldown_seconds' => 0, 'enabled' => true]);

    $this->actingAs($user)->putJson('/lists/meta-command', ['command' => 'l'])
        ->assertStatus(422)
        ->assertJsonPath('errors.command.0', "'!l' is already one of your aliases. Pick a different name.");
});

it('answers null for a free name and names a built-in for a default verb', function () {
    $user = namesUser();

    expect(CommandNames::owner($user->id, 'freebie'))->toBeNull()
        ->and(CommandNames::owner($user->id, '!ping'))->toBe('a built-in bot command');
});
