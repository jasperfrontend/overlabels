<?php

namespace App\Services\Ducks;

use App\Models\ExternalIntegration;
use App\Models\StreamState;
use App\Models\User;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Whether a channel's pond may start a round right now. Two conditions:
 *
 *  - The stream is confidently live, the house gate every per-stream feature
 *    uses, or the streamer has Test mode on (offline play).
 *  - An OBS pond is connected. The OBS copy of the overlay joins its own Reverb
 *    channel, `private-duck-pond.<twitch id>`, and nothing else does (not the
 *    designer preview, not a product demo), so "anyone on that channel" means
 *    the pond is on screen. A streamer who switches away from the scene with
 *    "Shutdown source when not visible" drops the connection, and rounds stop.
 *    The overlay only listens; this asks Reverb, never the overlay.
 *
 * Verified in M0: Reverb answers `occupied` for a channel through Pusher's API.
 */
class DuckPondGate
{
    public const string SERVICE = 'ducks';

    public function isOpen(User $streamer): bool
    {
        return ($this->testMode($streamer) || StreamState::forUser($streamer)->isConfidentlyLive())
            && $this->pondOnScreen($streamer);
    }

    public function testMode(User $streamer): bool
    {
        return (bool) ExternalIntegration::where('user_id', $streamer->id)
            ->where('service', self::SERVICE)
            ->value('test_mode');
    }

    public static function presenceChannel(User $streamer): string
    {
        return 'duck-pond.'.$streamer->twitch_id;
    }

    /**
     * Is any OBS pond connected? If Reverb cannot be asked, assume yes and log
     * it: a hiccup in a status call must never quietly stop every round, and
     * with Reverb truly down no pond would get the round anyway.
     */
    public function pondOnScreen(User $streamer): bool
    {
        try {
            $info = Broadcast::driver('reverb')->getPusher()->getChannelInfo('private-'.self::presenceChannel($streamer));

            return (bool) ($info->occupied ?? false);
        } catch (Throwable $e) {
            Log::warning('duck pond presence check failed, assuming the pond is on screen', ['user_id' => $streamer->id, 'error' => $e->getMessage()]);

            return true;
        }
    }
}
