<?php

namespace App\Http\Controllers\Api\Internal;

use App\Contracts\StatefulExternalServiceDriver;
use App\Events\CheckinsUpdated;
use App\Events\ExternalEventStored;
use App\Http\Controllers\Controller;
use App\Models\Checkin;
use App\Models\ExternalEvent;
use App\Models\ExternalIntegration;
use App\Models\OverlayControl;
use App\Models\RecipeInstance;
use App\Models\StreamSession;
use App\Models\User;
use App\Services\EventMeter;
use App\Services\External\ExternalAlertService;
use App\Services\External\ExternalControlService;
use App\Services\External\ExternalServiceRegistry;
use App\Services\Geo\PlaceResolverService;
use App\Services\Geo\ResolvedPlace;
use App\Services\LiveRecheck;
use App\Services\Location\GeoMath;
use App\Services\StreamSessionService;
use App\Services\ViewerErasureService;
use App\Services\ViewerNoticeService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class BotCheckinController extends Controller
{
    public function __construct(
        private readonly PlaceResolverService $resolver,
        private readonly ExternalControlService $controlService,
        private readonly ExternalAlertService $alertService,
        private readonly ViewerErasureService $erasures,
        private readonly ViewerNoticeService $notices,
        private readonly LiveRecheck $liveRecheck,
    ) {}

    /**
     * Handle one `!checkin <place>` from chat, relayed by the bot.
     *
     * The bot is a thin relay: everything happens here. Place resolution is
     * the local gazetteer (PlaceResolverService), the pin upserts into
     * `checkins` (latest wins - a re-checkin moves the pin), and the event
     * then runs the SAME pipeline as ExternalWebhookController::handle steps
     * 7-11: store with dedup, meter, feed hook, control updates, alert
     * dispatch, last_received_at. Checkins have no public webhook route -
     * the driver's verifyRequest() refuses everything - so this endpoint is
     * the single door.
     *
     * Replies follow the followage convention: the returned `reply` string is
     * spoken inline by the bot; null means stay silent.
     */
    public function store(Request $request, string $login): JsonResponse
    {
        $data = $request->validate([
            'chatter_id' => 'required|string|max:32',
            'chatter_login' => 'required|string|max:64',
            'chatter_display_name' => 'required|string|max:64',
            'args' => 'nullable|string|max:200',
        ]);

        $user = $this->resolveUser($login);

        if (! $user) {
            return response()->json(['error' => 'channel not found'], 404);
        }

        $integration = ExternalIntegration::where('user_id', $user->id)
            ->where('service', 'checkin')
            ->where('enabled', true)
            ->first();

        if (! $integration) {
            return response()->json(['reply' => null]);
        }

        // A viewer who asked to be forgotten is not stored again. Silent
        // rather than an explanatory reply: they asked us to stop, and a bot
        // answering them by name every time would be its own kind of ignoring
        // that. See ViewerErasureService.
        if ($this->erasures->isSuppressed($data['chatter_id'])) {
            return response()->json(['reply' => null]);
        }

        $args = trim($data['args'] ?? '');

        if ($args === '') {
            return response()->json(['reply' => 'Where are you? Try !checkin City, CC - like !checkin Rotterdam, NL']);
        }

        // Server-side cooldown backstop (the bot has its own command cooldown,
        // but this endpoint must defend itself). Silent: a cooldown reply per
        // spammed command would itself be spam.
        $settings = $integration->settings ?? [];
        $cooldown = max(5, (int) ($settings['cooldown_seconds'] ?? 30));

        if (! Cache::add("checkin:cooldown:{$user->id}:{$data['chatter_id']}", 1, $cooldown)) {
            return response()->json(['reply' => null]);
        }

        // Checkins are a live-stream ritual: the whole command follows the
        // house isConfidentlyLive gate (the same one handleEvent applies to
        // every *_this_stream counter). Nothing lands offline - no pin, no
        // event, no controls - and the reply says so, because a silently
        // swallowed command means the viewer retypes it later and hands
        // Twitch's repeated-message filter a reason to eat it. The reply
        // sits behind the cooldown above, so offline spam stays quiet. We can
        // be wrong about offline, so the refusal has Twitch asked again.
        if (! StreamSessionService::isLive($user)) {
            return response()->json(['reply' => $this->liveRecheck->refuse(
                $user,
                '!checkin',
                'Checkins open when the stream is live. Come back then!',
            )]);
        }

        $place = $this->resolver->resolve($args);

        if (! $place) {
            return response()->json(['reply' => "Couldn't find that place. Try City, CC - like Rotterdam, NL"]);
        }

        $payload = $this->applyCheckin($user, $settings, $place, $data);

        $this->runPipeline($user, $integration, $payload);

        $reply = "{$data['chatter_display_name']} checked in from {$place->label()}!";

        if ($payload['distance'] !== null && $payload['distance'] >= 1) {
            // Speak the stored value, not an opinion about it: the control
            // holds km rounded to one decimal, so the reply says 57.5 where
            // the overlay's |distance:km shows 57.5. Trailing .0 drops, and
            // thousands keep their separator (12,345.7 km).
            $km = rtrim(rtrim(number_format((float) $payload['distance'], 1), '0'), '.');
            $reply .= " That is {$km} km away.";
        }

        return response()->json(['reply' => $this->notices->decorate($reply, $data['chatter_id'])]);
    }

    /**
     * Where distances are measured from, as [lat, lng], or null for nowhere.
     *
     * An install of the Chat Checkin product keeps the streamer's hometown as
     * the `hometown` control on its globe overlay, set in the designer, and
     * that control is the whole answer once it exists: empty means measure
     * nothing, and a place the gazetteer cannot find measures nothing too.
     * An account using the integration without the product (or an install
     * from before the control) keeps the home in the integration settings.
     *
     * @param  array<string, mixed>  $settings
     * @return array{0: float, 1: float}|null
     */
    private function homeFor(User $user, array $settings): ?array
    {
        $instance = RecipeInstance::where('user_id', $user->id)
            ->whereHas('recipe', fn ($q) => $q->where('slug', 'chat-checkin'))
            ->first();
        $overlayIds = array_values($instance->primitive_map['overlays'] ?? []);

        $control = $overlayIds === [] ? null : OverlayControl::whereIn('overlay_template_id', $overlayIds)
            ->where('key', 'hometown')
            ->first();

        if ($control !== null) {
            $query = trim((string) $control->value);
            $place = $query === '' ? null : $this->resolver->resolve($query);

            return $place ? [$place->lat, $place->lng] : null;
        }

        if (isset($settings['home_lat'], $settings['home_lng'])) {
            return [(float) $settings['home_lat'], (float) $settings['home_lng']];
        }

        return null;
    }

    /**
     * Upsert the pin (latest wins) and assemble the enriched payload the
     * checkin driver normalizes. All derived facts are computed here, once:
     * the driver maps them onto controls and never re-derives.
     *
     * @return array<string, mixed>
     */
    private function applyCheckin(User $user, array $settings, ResolvedPlace $place, array $data): array
    {
        $distanceKm = null;
        $home = $this->homeFor($user, $settings);

        if ($home !== null) {
            $distanceKm = round(GeoMath::haversineDistance($home[0], $home[1], $place->lat, $place->lng), 1);
        }

        $existing = Checkin::where('user_id', $user->id)
            ->where('chatter_twitch_id', $data['chatter_id'])
            ->first();

        // "New this stream" is what the per-stream counter counts: a viewer's
        // first pin since this stream started. A pin move within the stream
        // increments nothing. Off-stream, only a brand new pin counts (the
        // counter resets at go-live anyway).
        $session = StreamSession::activeFor($user);
        $newThisStream = $existing === null
            || ($session !== null && $existing->checked_in_at->lt($session->started_at));

        $now = now();
        $checkin = Checkin::updateOrCreate(
            ['user_id' => $user->id, 'chatter_twitch_id' => $data['chatter_id']],
            [
                'chatter_login' => strtolower($data['chatter_login']),
                'chatter_display_name' => $data['chatter_display_name'],
                'place_label' => $place->label(),
                'country_code' => $place->countryCode,
                'lat' => $place->lat,
                'lng' => $place->lng,
                'distance_km' => $distanceKm,
                'checked_in_at' => $now,
            ],
        );

        $pinLifetime = ($settings['pin_lifetime'] ?? 'per_stream');

        CheckinsUpdated::dispatch(
            $user->twitch_id,
            $checkin->toPinArray(),
            Checkin::windowCountFor($user, $pinLifetime),
        );

        return [
            'type' => 'checkin',
            'chatter_id' => $data['chatter_id'],
            'chatter_login' => strtolower($data['chatter_login']),
            'chatter_display_name' => $data['chatter_display_name'],
            'place_label' => $place->label(),
            'place_name' => $place->name,
            'country_code' => $place->countryCode,
            'country_name' => $place->countryName,
            'lat' => $place->lat,
            'lng' => $place->lng,
            // Kilometers - the |distance: pipe's input unit. Only the DB
            // column keeps the unit in its name, as documentation at rest.
            'distance' => $distanceKm,
            'at' => $now->getTimestamp(),
            'pin_created' => $existing === null,
            'new_this_stream' => $newThisStream,
            'total_pins' => Checkin::where('user_id', $user->id)->count(),
        ];
    }

    /**
     * ExternalWebhookController::handle steps 7-11 for a controller-built
     * payload: normalize, store with dedup, meter, feed hook, controls,
     * alert, last_received_at. The stored event is passed to the alert
     * dispatch so the delivery ledger sees checkin alerts, and the
     * controls_updated / alert_dispatched flags are written like the webhook
     * path writes them.
     */
    private function runPipeline(User $user, ExternalIntegration $integration, array $payload): void
    {
        $driver = ExternalServiceRegistry::driver('checkin');
        $normalizedEvent = $driver->normalizeEvent($payload, 'checkin');

        try {
            // The nested transaction is a savepoint: on the unique violation
            // Postgres rolls back to it instead of aborting the surrounding
            // transaction (which is how this path behaves under test).
            $storedEvent = DB::transaction(fn () => ExternalEvent::create([
                'user_id' => $user->id,
                'service' => 'checkin',
                'event_type' => 'checkin',
                'message_id' => $normalizedEvent->getMessageId(),
                'raw_payload' => $normalizedEvent->getRaw(),
                'normalized_payload' => $normalizedEvent->getTemplateTags(),
            ]));
        } catch (UniqueConstraintViolationException) {
            // Same viewer, same second: the pin already moved above, the rest
            // of the pipeline has nothing new to say. Intended.
            return;
        }

        app(EventMeter::class)->record($user->id);

        ExternalEventStored::dispatch($user->id, 'checkin', 'checkin', $normalizedEvent->getTemplateTags());

        $controlUpdates = $driver->getControlUpdates($normalizedEvent);

        if ($driver instanceof StatefulExternalServiceDriver) {
            $driver->beforeControlUpdates($integration, $normalizedEvent, $controlUpdates);
        }

        if (! empty($controlUpdates)) {
            $this->controlService->applyUpdates($user, 'checkin', $controlUpdates);
            $storedEvent->update(['controls_updated' => true]);
        }

        if ($this->alertService->dispatch($normalizedEvent, $user, $storedEvent)) {
            $storedEvent->update(['alert_dispatched' => true]);
        }

        $integration->update(['last_received_at' => now()]);
    }

    private function resolveUser(string $login): ?User
    {
        $login = strtolower($login);

        return User::where('bot_enabled', true)
            ->whereNotNull('twitch_data')
            ->get()
            ->first(fn (User $u) => strtolower($u->twitch_data['login'] ?? '') === $login);
    }
}
