<?php

namespace App\Http\Controllers\Ducks;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\UserDeletionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\AbstractProvider;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirect;
use Symfony\Component\HttpFoundation\Response;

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

        // Banned is banned, on this door too: the same one ban page as the
        // streamer login, for this session only and never remembered.
        if ($user->isBanned()) {
            Auth::login($user);

            return redirect()->route('notices.banned');
        }

        Auth::login($user, true);

        return redirect()->route('ducks.designer');
    }

    /**
     * "Delete my account" on /ducks, for a viewer account only: a streamer's
     * account holds far more than ducks and is deleted from its own settings
     * page, never from here. Typed confirmation as on that page. Erasure is
     * UserDeletionService's, as for a streamer: saved and minted ducks go with
     * the account, their numbers stay retired (minted_duck_numbers), and the
     * purchase records stay, without the link to the account.
     */
    public function destroyAccount(Request $request, UserDeletionService $deletion): Response
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->isDuckDesigner(), 404);
        // An admin looking in through impersonation must not delete it for them.
        abort_if($request->session()->has('impersonating_user_id'), 403, 'Only the account owner can delete it.');

        $request->validate(['confirmation' => ['required', 'string']]);
        if ($request->input('confirmation') !== 'DELETE ACCOUNT') {
            throw ValidationException::withMessages(['confirmation' => 'Type DELETE ACCOUNT exactly to confirm.']);
        }

        // Erase first, then end the session (Settings\AccountController's order and reason).
        $deletion->eraseAccount($user, redactAuditTrail: true);

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return Inertia::location(route('ducks.designer'));
    }
}
