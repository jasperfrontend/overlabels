<?php

namespace App\Http\Controllers\Ducks;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\AbstractProvider;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirect;

/**
 * The Duck Designer's own Twitch login, for viewers. It asks Twitch for NO
 * scopes at all: the Twitch provider's default `user:read:email` is replaced,
 * not added to, so the consent screen asks for nothing beyond who you are.
 *
 * Twitch only sends people back to a registered redirect URI, so this flow
 * returns through the streamer callback (/auth/callback/twitch), which hands
 * over to callback() here on its first line when the session says the login
 * started at /ducks/login. Nothing of the streamer login runs for a viewer:
 * no tokens are stored, no EventSub, no onboarding, no channel data.
 *
 * A streamer (or admin) who comes through here is simply logged in with their
 * own account, untouched: streamers may design ducks too.
 */
class DuckDesignerAuthController extends Controller
{
    /** Session key that marks a Twitch round trip as a Duck Designer login. */
    public const FLOW_KEY = 'ducks.login';

    public function redirect(Request $request): SymfonyRedirect
    {
        $request->session()->put(self::FLOW_KEY, true);

        /** @var AbstractProvider $driver */
        $driver = Socialite::driver('twitch');

        return $driver->setScopes([])->redirect();
    }

    public function callback(Request $request): RedirectResponse
    {
        $twitchUser = Socialite::driver('twitch')->user();

        $user = User::withTrashed()->where('twitch_id', $twitchUser->getId())->first();

        // Restored on re-login, as the streamer login does.
        if ($user?->trashed()) {
            $user->restore();
        }

        if (! $user) {
            $user = User::create([
                'name' => $twitchUser->getNickname() ?? $twitchUser->getName(),
                'twitch_id' => $twitchUser->getId(),
                'avatar' => $twitchUser->getAvatar(),
                'role' => User::ROLE_DUCK_DESIGNER,
                'eventsub_auto_connect' => false,
            ]);
        } elseif ($user->isDuckDesigner()) {
            // A login is activity: the 90-day prune (ducks:prune-designers) reads updated_at.
            $user->forceFill([
                'name' => $twitchUser->getNickname() ?? $twitchUser->getName(),
                'avatar' => $twitchUser->getAvatar(),
            ])->save();
            $user->touch();
        }
        // A streamer or admin row is left exactly as it is.

        Auth::login($user, true);

        // Banned is banned, on this door too: the same plain 404 as the streamer login.
        if ($user->isBanned()) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            abort(404);
        }

        return redirect()->route('ducks.designer');
    }
}
