<?php

namespace App\Services\Ducks;

use App\Models\ExternalIntegration;
use App\Models\User;
use App\Services\TwitchApiService;
use App\Services\TwitchScopeService;
use App\Services\TwitchTokenService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * How chat support feeds a Duck'n Quack pond (milestone M7). Decides HOW MANY
 * pops and for WHOM; DuckService, the only writer, hands them out.
 *
 *  - Starting pops: 1 for everyone, tier 2 subs 2, tier 3 subs 3, VIPs +1 on
 *    top (may overflow). Read from Helix, cached a while. VIP needs
 *    `channel:read:vips`, asked only of streamers who install Duck'n Quack
 *    (TwitchScopeService::PRODUCT_SCOPES); without it, no VIP bonus.
 *  - Follows refill every duck in play (1 per follow), a gift to the pond.
 *  - Subs and resubs refill the subscriber's own duck by tier (1, 2, 3), and
 *    spawn one if they have none. Tier 3 also gets the extra stack above the
 *    magazine: 6 in all.
 *  - Gift subs credit the GIFTER only, as if they subbed at that tier: a gift
 *    bomb never drops a hundred ducks for people who may not be in chat. An
 *    anonymous gift credits nobody. The gifted recipient's own sub event is
 *    ignored for the same reason.
 *  - Raids give every duck 1 pop per 100 raiders (at least 1, at most 3) and
 *    bring the raiding streamer's own duck with the same.
 *  - Bits and donations never count.
 *
 * Called last in the event pipeline, like the Overload Report's BusyStretch,
 * so nothing else waits on or fails because of it; floods arrive counted
 * (FloodGate), and the magazine cap absorbs a count of hundreds in one go.
 */
class DuckSupport
{
    public const int MAGAZINE = 3;

    /** A tier 3 sub's magazine plus the extra stack floating above it. */
    public const int TIER3_STACK = 6;

    private const int TIER_CACHE_SECONDS = 600;

    public function __construct(
        private readonly DuckService $ducks,
        private readonly TwitchApiService $twitch,
        private readonly TwitchTokenService $tokens,
        private readonly TwitchScopeService $scopes,
    ) {}

    /** Pops for a sub tier ('1000', '2000', '3000'), and the magazine they may fill to. */
    public static function forTier(?string $tier): array
    {
        return match ($tier) {
            '3000' => ['pops' => self::TIER3_STACK, 'cap' => self::TIER3_STACK],
            '2000' => ['pops' => 2, 'cap' => self::MAGAZINE],
            default => ['pops' => 1, 'cap' => self::MAGAZINE],
        };
    }

    /**
     * Starting pops for a chatter joining: 1, or 2 / 3 for a tier 2 / 3 sub,
     * and a VIP gets +1 on top, which may overflow the magazine (a VIP tier 3
     * sub starts on 4). VIP is only asked when the streamer granted
     * `channel:read:vips` (asked of Duck'n Quack installs only). Helix fails
     * soft: a lookup that cannot be made counts as no sub and no VIP.
     */
    public function startingPops(User $streamer, ?string $chatterId): int
    {
        if (! $chatterId) {
            return 1;
        }

        $standing = Cache::remember("ducks:standing:{$streamer->id}:{$chatterId}", self::TIER_CACHE_SECONDS, function () use ($streamer, $chatterId) {
            $standing = ['tier' => null, 'vip' => false];
            try {
                // A bot-internal path: no middleware refreshed the token.
                $this->tokens->ensureValidToken($streamer);
                $token = (string) $streamer->access_token;
                $standing['tier'] = $this->twitch->getUserSubscriptionTier($token, (string) $streamer->twitch_id, $chatterId);
                if ($this->scopes->hasScope($streamer, 'channel:read:vips')) {
                    $standing['vip'] = $this->twitch->isVip($token, (string) $streamer->twitch_id, $chatterId);
                }
            } catch (Throwable $e) {
                Log::warning('duck starting pops: Helix lookup failed', ['user_id' => $streamer->id, 'error' => $e->getMessage()]);
            }

            return $standing;
        });

        $base = match ($standing['tier']) {
            '3000' => 3,
            '2000' => 2,
            default => 1,
        };

        return $base + ($standing['vip'] ? 1 : 0);
    }

    /**
     * One Twitch event (or `$n` of them, counted by FloodGate) for a channel.
     *
     * @param  array<string, mixed>  $event
     */
    public function note(User $streamer, string $eventType, array $event, int $n = 1): void
    {
        if (! $this->installed($streamer)) {
            return;
        }

        switch ($eventType) {
            case 'channel.follow':
                $this->ducks->refillAll($streamer, max(1, $n), self::MAGAZINE);
                break;

            case 'channel.subscribe':
                if (($event['is_gift'] ?? false) === true) {
                    break; // the gifter is credited by the gift event, not each recipient
                }
                // no break: a new sub is credited like a resub
            case 'channel.subscription.message':
                $this->creditViewer($streamer, $event['user_login'] ?? null, $event['user_name'] ?? null, $event['user_id'] ?? null, $event['tier'] ?? null);
                break;

            case 'channel.subscription.gift':
                if (($event['is_anonymous'] ?? false) !== true) {
                    $this->creditViewer($streamer, $event['user_login'] ?? null, $event['user_name'] ?? null, $event['user_id'] ?? null, $event['tier'] ?? null);
                }
                break;

            case 'channel.raid':
                $amount = max(1, min(self::MAGAZINE, intdiv((int) ($event['viewers'] ?? 0), 100)));
                $this->ducks->refillAll($streamer, $amount, self::MAGAZINE);
                if (! empty($event['from_broadcaster_user_login'])) {
                    $this->ducks->refillOne(
                        $streamer,
                        (string) $event['from_broadcaster_user_login'],
                        (string) ($event['from_broadcaster_user_name'] ?? $event['from_broadcaster_user_login']),
                        isset($event['from_broadcaster_user_id']) ? (string) $event['from_broadcaster_user_id'] : null,
                        $amount,
                        self::MAGAZINE,
                    );
                }
                break;
        }
    }

    private function creditViewer(User $streamer, ?string $login, ?string $name, ?string $id, ?string $tier): void
    {
        if (! $login) {
            return;
        }
        ['pops' => $pops, 'cap' => $cap] = self::forTier($tier);
        $this->ducks->refillOne($streamer, $login, $name ?: $login, $id, $pops, $cap);
    }

    private function installed(User $streamer): bool
    {
        return ExternalIntegration::where('user_id', $streamer->id)
            ->where('service', DuckPondGate::SERVICE)
            ->where('enabled', true)
            ->exists();
    }
}
