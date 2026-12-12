<?php

namespace App\Services\ChatArt;

use App\Models\ExternalIntegration;
use App\Models\Recipe;
use App\Models\RecipeInstance;
use App\Models\User;
use App\Support\CommandNames;

/**
 * What installing and uninstalling Chat Makes Art does beyond the recipe's
 * own overlay. Called by ProductController right after the RecipeInstaller.
 *
 * Like Duck'n Quack and Chat Plinko, Chat Makes Art is NOT in
 * ExternalServiceRegistry: it has no webhook, no events and no provisioned
 * controls. Its settings live on an `ExternalIntegration` row (service
 * `chat_art`): Test mode, the command word and the game rules. This class
 * makes and removes that row; the command map reads the word from it, so an
 * uninstall takes the command out of chat with it.
 */
final class ChatArtProduct
{
    public const string SLUG = 'chat-makes-art';

    public static function installedFor(User $user): bool
    {
        return RecipeInstance::where('user_id', $user->id)
            ->whereIn('recipe_id', Recipe::where('slug', self::SLUG)->select('id'))
            ->exists();
    }

    /**
     * Make the settings row. The word is `!shape` unless another chat command
     * of the streamer's already answers to it; then there is no word until
     * the streamer picks one on the settings page.
     */
    public static function installed(User $user): void
    {
        $integration = ExternalIntegration::firstOrCreate(
            ['user_id' => $user->id, 'service' => ChatArtService::SERVICE],
            ['enabled' => true, 'settings' => []],
        );
        $settings = $integration->settings ?? [];
        if (! array_key_exists('command', $settings)) {
            $free = CommandNames::owner($user->id, ChatArtService::DEFAULT_COMMAND, CommandNames::CHAT_ART) === null;
            $settings = ['command' => $free ? ChatArtService::DEFAULT_COMMAND : null] + ChatArtService::DEFAULTS + $settings;
        }
        $integration->update(['enabled' => true, 'settings' => $settings]);
    }

    public static function uninstalled(User $user): void
    {
        app(ChatArtService::class)->clear($user);
        // Deleted as a model, not by query, so ChatArtCommandObserver hears
        // it and the bot drops the word at once.
        ExternalIntegration::where('user_id', $user->id)->where('service', ChatArtService::SERVICE)->first()?->delete();
    }
}
