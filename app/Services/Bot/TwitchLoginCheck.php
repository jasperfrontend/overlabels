<?php

namespace App\Services\Bot;

use App\Services\TwitchApiService;
use App\Services\TwitchEventSubService;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Whether a word a chatter typed is a real Twitch account, for
 * `bot:args.<n>_is_user`.
 *
 * Anything that cannot be a login (longer than 25 characters, or a character
 * other than a letter, digit or underscore) is refused without asking Twitch,
 * so a wall of gibberish costs nothing. A plausible login is looked up once
 * with the app token and the answer is cached: a found account for a day, a
 * missing one for ten minutes, so a name registered a moment ago is not
 * refused for long.
 *
 * When Twitch cannot be asked (no app token, an error, a rate limit), the
 * login counts as real and nothing is cached: an outage must not silence
 * every give-it-to-someone command in every channel.
 */
final class TwitchLoginCheck
{
    public const int FOUND_TTL = 86400;

    public const int MISSING_TTL = 600;

    public function __construct(
        private readonly TwitchApiService $twitch,
        private readonly TwitchEventSubService $eventSub,
    ) {}

    /** Shape only: what a login can look like, after `|login`. */
    public static function looksLikeLogin(string $login): bool
    {
        return preg_match('/^[a-z0-9_]{1,25}$/', $login) === 1;
    }

    public function exists(string $login): bool
    {
        if (! self::looksLikeLogin($login)) {
            return false;
        }

        $key = 'twitch:login-exists:'.$login;
        $cached = Cache::get($key);

        if ($cached !== null) {
            return $cached === '1';
        }

        try {
            $token = $this->eventSub->getAppAccessToken();
            $found = $token ? $this->twitch->loginExists($token, $login) : null;
        } catch (Throwable) {
            $found = null;
        }

        if ($found === null) {
            return true;
        }

        Cache::put($key, $found ? '1' : '0', $found ? self::FOUND_TTL : self::MISSING_TTL);

        return $found;
    }
}
