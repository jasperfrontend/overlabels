<?php

namespace App\Services\Ducks\Extension;

use App\Models\User;
use App\Services\TwitchApiService;
use App\Services\TwitchEventSubService;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Who a request from the Overlabels extension panel is, as an Overlabels
 * account (XP1, docs/private/duck-extension-panel-milestones.md).
 *
 * A viewer is known only by the Twitch id they chose to share with the
 * extension (`user_id` in the token Twitch signs). A viewer who only ever uses
 * the panel gets a viewer account (ROLE_DUCK_DESIGNER) from that id, so their
 * ducks are on /ducks if they log in there later: Jasper's call, 2026-12-08.
 *
 * - The account is made on the first WRITE only (a save, a number pick),
 *   never because someone opened the panel: find() never creates.
 * - A banned account, or one that was deleted, is refused and never revived.
 *   The /ducks login revives a deleted one because that is the viewer coming
 *   back through Twitch on purpose; a panel opening is not.
 * - Every write counts as activity, like a login: ducks:prune-designers reads
 *   updated_at.
 */
final class ExtensionViewers
{
    public function __construct(
        private readonly TwitchApiService $twitch,
        private readonly TwitchEventSubService $eventSub,
    ) {}

    /**
     * The shared Twitch id, or null for a viewer who has not shared it or an
     * anonymous session (opaque id starting with A), which must never be tied
     * to stored data.
     *
     * @param  array<string, mixed>  $claims
     */
    public static function twitchId(array $claims): ?string
    {
        $id = (string) ($claims['user_id'] ?? '');
        $opaque = (string) ($claims['opaque_user_id'] ?? '');

        return $id !== '' && ctype_digit($id) && ! str_starts_with($opaque, 'A') ? $id : null;
    }

    /**
     * The viewer's account if it exists and may be used. Creates nothing.
     *
     * @param  array<string, mixed>  $claims
     */
    public function find(array $claims): ?User
    {
        $id = self::twitchId($claims);
        if ($id === null) {
            return null;
        }

        $user = User::where('twitch_id', $id)->first();

        return $user === null || $user->isBanned() ? null : $user;
    }

    /**
     * The account a panel write acts on: found, or made now. Null when the
     * viewer has not shared their id, is banned, or deleted their account.
     * Touches the account: a write is activity.
     *
     * @param  array<string, mixed>  $claims
     */
    public function forWrite(array $claims): ?User
    {
        $id = self::twitchId($claims);
        if ($id === null) {
            return null;
        }

        $user = User::withTrashed()->where('twitch_id', $id)->first();

        if ($user !== null) {
            if ($user->trashed() || $user->isBanned()) {
                return null;
            }
            $user->touch();

            return $user;
        }

        $profile = $this->profile($id);

        return User::create([
            'name' => $profile['name'],
            'twitch_id' => $id,
            'avatar' => $profile['avatar'],
            'role' => User::ROLE_DUCK_DESIGNER,
            'eventsub_auto_connect' => false,
        ]);
    }

    /**
     * Name and picture from Twitch with the app token. A Twitch hiccup must
     * not lose the viewer's duck, so it falls back to the id; the name is
     * refreshed the next time they log in on /ducks.
     *
     * @return array{name: string, avatar: ?string}
     */
    private function profile(string $twitchId): array
    {
        try {
            $token = $this->eventSub->getAppAccessToken();
            $info = $token ? $this->twitch->getUserInfo($token, $twitchId) : null;
        } catch (Throwable $e) {
            Log::warning('Extension viewer profile lookup failed', ['twitch_id' => $twitchId, 'error' => $e->getMessage()]);
            $info = null;
        }

        $name = is_array($info) ? (string) ($info['display_name'] ?? $info['login'] ?? '') : '';

        return [
            'name' => $name !== '' ? $name : $twitchId,
            'avatar' => is_array($info) && is_string($info['profile_image_url'] ?? null) ? $info['profile_image_url'] : null,
        ];
    }
}
