<?php

namespace App\Http\Controllers;

use App\Models\ExternalIntegration;
use App\Services\Geo\PlaceResolverService;
use App\Services\GpsSessionAggregator;
use App\Services\MapSlugService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class GpsSessionController extends Controller
{
    private const int PER_PAGE = 20;

    public function __construct(
        private GpsSessionAggregator $aggregator,
        private PlaceResolverService $places,
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();

        $integration = ExternalIntegration::where('user_id', $user->id)
            ->where('service', 'gps')
            ->first();

        $settings = $integration?->settings ?? [];
        $speedUnit = $settings['speed_unit'] ?? 'kmh';
        $mapSharingEnabled = ! empty($settings['map_sharing_enabled']);

        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'sort' => ['nullable', 'in:'.implode(',', GpsSessionAggregator::SORTS)],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        // The search box is a place search: the text becomes a town or city
        // through the local gazetteer, and the list narrows to sessions that
        // came near it. Nothing leaves the server. A name the gazetteer does
        // not know matches nothing, and the page says so.
        $search = trim($validated['search'] ?? '');
        $place = $search !== '' ? $this->places->resolve($search) : null;

        $sessions = $search !== '' && $place === null
            ? new LengthAwarePaginator([], 0, self::PER_PAGE, 1, ['path' => LengthAwarePaginator::resolveCurrentPath()])
            : $this->aggregator->page($user->id, [
                'place' => $place,
                'from' => $validated['from'] ?? null,
                'to' => $validated['to'] ?? null,
                'sort' => $validated['sort'] ?? null,
            ], self::PER_PAGE, (int) ($validated['page'] ?? 1));

        return Inertia::render('dashboard/gps-sessions', [
            'sessions' => $sessions,
            'filters' => [
                'search' => $search,
                'from' => $validated['from'] ?? '',
                'to' => $validated['to'] ?? '',
                'sort' => $validated['sort'] ?? GpsSessionAggregator::SORTS[0],
            ],
            'place' => $place ? ['label' => $place->name.', '.$place->countryName, 'radius_km' => (int) GpsSessionAggregator::PLACE_RADIUS_KM] : null,
            'speedUnit' => $speedUnit,
            'mapSharingEnabled' => $mapSharingEnabled,
            'mapSlug' => app(MapSlugService::class)->encode($user->twitch_id),
        ]);
    }

    /**
     * DELETE /dashboard/gps-sessions/{sessionId}
     * Remove all events for a given session.
     */
    public function destroy(string $sessionId): JsonResponse
    {
        $userId = auth()->id();

        $deleted = DB::table('external_events')
            ->where('service', 'gps')
            ->where('user_id', $userId)
            ->whereRaw("raw_payload->>'session_id' = ?", [$sessionId])
            ->delete();

        if ($deleted === 0) {
            return response()->json(['error' => 'Session not found.'], 404);
        }

        // Clear cached GeoJSON for this session
        Cache::forget("gps_session_geojson_{$userId}_$sessionId");

        return response()->json(['status' => 'ok', 'deleted' => $deleted]);
    }
}
