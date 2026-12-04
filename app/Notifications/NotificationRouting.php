<?php

namespace App\Notifications;

use App\Models\User;
use InvalidArgumentException;

/**
 * Where a kind of notification goes for one streamer: their own choice per
 * kind and destination, kept in `preferences.notifications.<kind>.<destination>`
 * (no table), falling back to the kind's default. A locked destination (removal
 * and ban notices in-app) is always on, whatever is stored.
 */
final class NotificationRouting
{
    public static function wants(User $user, string $kind, string $destination): bool
    {
        if (NotificationKinds::isLocked($kind, $destination)) {
            return true;
        }

        $stored = data_get($user->preferences ?? [], "notifications.{$kind}.{$destination}");

        return is_bool($stored) ? $stored : NotificationKinds::defaultFor($kind, $destination);
    }

    /**
     * Change one cell of the grid. Does not save: the caller does.
     */
    public static function set(User $user, string $kind, string $destination, bool $on): void
    {
        if (! NotificationKinds::exists($kind) || ! in_array($destination, NotificationKinds::DESTINATIONS, true)) {
            throw new InvalidArgumentException("Unknown notification route {$kind}.{$destination}.");
        }

        if (NotificationKinds::isLocked($kind, $destination)) {
            return;
        }

        $preferences = $user->preferences ?? [];
        data_set($preferences, "notifications.{$kind}.{$destination}", $on);
        $user->preferences = $preferences;
    }

    /**
     * The whole grid for one streamer, kind => destination => on.
     *
     * @return array<string, array<string, bool>>
     */
    public static function grid(User $user): array
    {
        $grid = [];

        foreach (array_keys(NotificationKinds::KINDS) as $kind) {
            foreach (NotificationKinds::DESTINATIONS as $destination) {
                $grid[$kind][$destination] = self::wants($user, $kind, $destination);
            }
        }

        return $grid;
    }
}
