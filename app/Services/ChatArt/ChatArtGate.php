<?php

namespace App\Services\ChatArt;

use App\Models\ExternalIntegration;
use App\Models\StreamState;
use App\Models\User;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Whether chat can play Chat Makes Art right now ("scene active means chat
 * can play"). The same two conditions as Duck'n Quack's DuckPondGate:
 *
 *  - The stream is confidently live, or the streamer has Test mode on.
 *  - An OBS copy of the overlay is connected. It joins its own Reverb
 *    channel, `private-chat-art.<twitch id>`, and nothing else does (not the
 *    designer preview, not a product demo), so anyone on that channel means
 *    the art is on screen. This asks Reverb, never the overlay.
 *
 * Closed: `!shape` is ignored, and a half-built stack waits with its idle
 * timer standing still (decision D1).
 */
class ChatArtGate
{
    public function isOpen(User $streamer): bool
    {
        return ($this->testMode($streamer) || StreamState::forUser($streamer)->isConfidentlyLive())
            && $this->onScreen($streamer);
    }

    public function testMode(User $streamer): bool
    {
        return (bool) ExternalIntegration::where('user_id', $streamer->id)
            ->where('service', ChatArtService::SERVICE)
            ->value('test_mode');
    }

    public static function presenceChannel(User $streamer): string
    {
        return 'chat-art.'.$streamer->twitch_id;
    }

    /**
     * Is any OBS copy connected? If Reverb cannot be asked, assume yes and log
     * it, like the duck pond: a hiccup in a status call must never quietly
     * stop every round, and with Reverb truly down no overlay gets the round
     * anyway.
     */
    public function onScreen(User $streamer): bool
    {
        try {
            $info = Broadcast::driver('reverb')->getPusher()->getChannelInfo('private-'.self::presenceChannel($streamer));

            return (bool) ($info->occupied ?? false);
        } catch (Throwable $e) {
            Log::warning('chat art presence check failed, assuming the overlay is on screen', ['user_id' => $streamer->id, 'error' => $e->getMessage()]);

            return true;
        }
    }
}
