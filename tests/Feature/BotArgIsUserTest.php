<?php

use App\Models\User;
use App\Services\Bot\BotCommandResolver;
use App\Services\Bot\TwitchLoginCheck;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

uses(DatabaseTransactions::class);

// bot:args.<n>_is_user - is the word a chatter typed a real Twitch account?

beforeEach(function () {
    Cache::flush();
    Cache::put('twitch_app_access_token', 'app-token', 3000);
});

/** Helix knows exactly the logins in $known; every other login is not found. */
function isUserFakeHelix(array $known): void
{
    Http::fake([
        'api.twitch.tv/helix/users*' => function (Request $request) use ($known) {
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);
            $login = $query['login'] ?? '';

            return Http::response(['data' => in_array($login, $known, true) ? [['id' => '1', 'login' => $login]] : []]);
        },
    ]);
}

function isUserResolve(string $reply, array $context, bool $dryRun = false): string
{
    $user = User::factory()->create([
        'access_token' => null,
        'twitch_id' => (string) fake()->unique()->randomNumber(9),
    ]);

    return app(BotCommandResolver::class)->resolve($user, $reply, $context, dryRun: $dryRun);
}

function isUserHelixCalls(): int
{
    return count(Http::recorded(fn (Request $r) => str_contains($r->url(), 'helix/users')));
}

it('is set for a real account, with or without the @ and in any capitals', function (string $arg) {
    isUserFakeHelix(['xqc']);

    expect(isUserResolve('[[[if:bot:args.0_is_user]]]hug[[[else]]]who?[[[endif]]]', ['args.0' => $arg]))->toBe('hug');
})->with(['xqc', '@xqc', 'XQC', '@xQc']);

it('is empty for a login Twitch does not know', function () {
    isUserFakeHelix(['xqc']);

    expect(isUserResolve('[[[if:bot:args.0_is_user]]]hug[[[else]]]who?[[[endif]]]', ['args.0' => 'nobodyhere123']))->toBe('who?');
});

it('refuses what cannot be a login without asking Twitch', function (string $arg) {
    isUserFakeHelix(['xqc']);

    expect(isUserResolve('[[[if:bot:args.0_is_user]]]hug[[[else]]]who?[[[endif]]]', ['args.0' => $arg]))->toBe('who?');
    expect(isUserHelixCalls())->toBe(0);
})->with([
    'too long' => ['asdjksdjdsalksdajsldasdajsaldkasdklasdsadjlsadjlsdajksajsald'],
    '26 characters' => [str_repeat('a', 26)],
    'not a login character' => ['ab-cd'],
    'no word at all' => [''],
]);

it('checks any word, not only the first', function () {
    isUserFakeHelix(['xqc']);
    $context = ['args.0' => '50', 'args.1' => '@xqc'];

    expect(isUserResolve('[[[bot:args.1_is_user]]]|[[[bot:args.2_is_user]]]', $context))->toBe('1|');
});

it('asks Twitch once per login and remembers the answer', function () {
    isUserFakeHelix(['xqc']);
    $check = app(TwitchLoginCheck::class);

    expect($check->exists('xqc'))->toBeTrue();
    expect($check->exists('xqc'))->toBeTrue();
    expect($check->exists('ghostname'))->toBeFalse();
    expect($check->exists('ghostname'))->toBeFalse();

    expect(isUserHelixCalls())->toBe(2);
});

it('counts a login as real when Twitch cannot be asked, and does not remember that', function () {
    Http::fake(['api.twitch.tv/helix/users*' => Http::response(['error' => 'Service Unavailable'], 503)]);
    $check = app(TwitchLoginCheck::class);

    expect($check->exists('anyone'))->toBeTrue();
    expect(Cache::has('twitch:login-exists:anyone'))->toBeFalse();
});

it('counts a login as real when there is no app token', function () {
    Cache::forget('twitch_app_access_token');
    Http::fake([
        'id.twitch.tv/*' => Http::response([], 500),
        'api.twitch.tv/*' => Http::response(['data' => []]),
    ]);

    expect(app(TwitchLoginCheck::class)->exists('anyone'))->toBeTrue();
    expect(isUserHelixCalls())->toBe(0);
});

it('goes by the shape alone in a dry run, without asking Twitch', function () {
    isUserFakeHelix([]);

    expect(isUserResolve('[[[bot:args.0_is_user]]]', ['args.0' => 'plausible_name'], dryRun: true))->toBe('1');
    expect(isUserResolve('[[[bot:args.0_is_user]]]', ['args.0' => str_repeat('a', 30)], dryRun: true))->toBe('');
    expect(isUserHelixCalls())->toBe(0);
});
