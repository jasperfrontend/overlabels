<?php

namespace App\Services;

use App\Events\ControlValueUpdated;
use App\Models\OverlayControl;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Ends the Fireworks Overlay's "Midnight in" (`time_zone`) when the streamer
 * said it should (`time_zone_for`, "For how long?").
 *
 * The place goes back to `local`, the clock of the computer running OBS, by
 * writing the control. The overlay does no expiring of its own, so what the
 * designer shows is always what the overlay does.
 *
 * The time counts from the last change to either control. Scheduled hourly in
 * routes/console.php.
 */
class FireworksTimeZone
{
    public const PLACE_KEY = 'time_zone';

    public const STAY_KEY = 'time_zone_for';

    public const LOCAL = 'local';

    /** The stays that are a number of days. `new_year` and `always` are not. */
    public const DAYS = ['3_days' => 3, '1_week' => 7, '2_weeks' => 14, '1_month' => 30];

    /**
     * When a stay ends, or null for one that does not (`always`, or a value
     * this does not know).
     *
     * `new_year` ends as January 2nd begins in the place itself, so the whole
     * of January 1st, and a show that runs on after midnight, is still inside.
     */
    public static function endsAt(string $place, string $stay, CarbonInterface $since): ?CarbonImmutable
    {
        $since = CarbonImmutable::instance($since);

        if (isset(self::DAYS[$stay])) {
            return $since->addDays(self::DAYS[$stay]);
        }

        if ($stay !== 'new_year' || ! in_array($place, timezone_identifiers_list(), true)) {
            return null;
        }

        $there = $since->setTimezone($place);
        $end = CarbonImmutable::create($there->year, 1, 2, 0, 0, 0, $place);

        return $there->lessThan($end) ? $end : CarbonImmutable::create($there->year + 1, 1, 2, 0, 0, 0, $place);
    }

    /** Switches every place whose stay is over back to `local`. Returns how many. */
    public function endExpired(): int
    {
        $ended = 0;

        $places = OverlayControl::query()
            ->with('template.owner')
            ->whereNotNull('overlay_template_id')
            ->where('key', self::PLACE_KEY)
            ->where('value', '!=', self::LOCAL)
            ->get();

        foreach ($places as $place) {
            $stay = OverlayControl::where('overlay_template_id', $place->overlay_template_id)
                ->where('key', self::STAY_KEY)
                ->first();
            if ($stay === null) {
                continue;
            }

            $end = self::endsAt((string) $place->value, (string) $stay->value, $place->updated_at->max($stay->updated_at));
            if ($end === null || $end->isFuture()) {
                continue;
            }

            $place->writeValue(self::LOCAL);
            $ended++;

            $owner = $place->template?->owner;
            if ($owner?->twitch_id) {
                ControlValueUpdated::dispatch($place->template->slug, $place->broadcastKey(), $place->type, self::LOCAL, $owner->twitch_id);
            }
        }

        return $ended;
    }
}
