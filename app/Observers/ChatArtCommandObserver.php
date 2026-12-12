<?php

namespace App\Observers;

use App\Models\ExternalIntegration;
use App\Services\Bot\BotPushAnnouncer;
use App\Services\ChatArt\ChatArtService;

/**
 * The bot's command map carries Chat Makes Art's word, read from the
 * integration's settings, so a changed word, an install or an uninstall must
 * push a refresh like every other command-map model (BotCommandMapObserver).
 *
 * Its own observer rather than BotCommandMapObserver on every integration:
 * an integration row is saved on every donation webhook (last_received_at),
 * and none of those move the map. Only the chat_art row's settings, enabled
 * switch, creation and deletion do.
 */
class ChatArtCommandObserver
{
    public function __construct(
        private readonly BotPushAnnouncer $announcer,
    ) {}

    public function saved(ExternalIntegration $integration): void
    {
        if ($integration->service === ChatArtService::SERVICE
            && ($integration->wasRecentlyCreated || $integration->wasChanged(['settings', 'enabled']))) {
            $this->announcer->commandMapChanged($integration->user);
        }
    }

    public function deleted(ExternalIntegration $integration): void
    {
        if ($integration->service === ChatArtService::SERVICE) {
            $this->announcer->commandMapChanged($integration->user);
        }
    }
}
