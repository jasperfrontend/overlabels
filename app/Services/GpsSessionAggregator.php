<?php

namespace App\Services;

use App\Services\Geo\ResolvedPlace;
use App\Services\Location\GeoMath;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

/**
 * Aggregates GPS session stats from external_events.
 *
 * Used by the authenticated GPS Sessions dashboard (full list) and by the
 * public map endpoints that want to surface a single session's meta on the
 * shared route view. Both call sites agree on the same shape so the frontend
 * formatter (useSessionDataFormatter) treats them identically.
 */
class GpsSessionAggregator
{
    /** The orders the dashboard offers. The first is the default. */
    public const array SORTS = ['newest', 'oldest', 'distance', 'duration'];

    /** A place search matches a session with any ping within this many km of the place. */
    public const float PLACE_RADIUS_KM = 10.0;

    /**
     * One page of a user's sessions, filtered and ordered in SQL so the count
     * and the pages agree. `from` / `to` are Y-m-d dates, both inclusive,
     * compared against the session's start in UTC.
     *
     * @param  array{place?: ResolvedPlace|null, from?: string|null, to?: string|null, sort?: string}  $filters
     */
    public function page(int $userId, array $filters, int $perPage, int $page): LengthAwarePaginator
    {
        $where = '';
        $whereBindings = [];
        $place = $filters['place'] ?? null;

        if ($place !== null) {
            // A box around the place, not a circle: close enough for "near
            // Amsterdam", and the box is what keeps it a plain range check.
            $dLat = self::PLACE_RADIUS_KM / 111.0;
            $dLng = self::PLACE_RADIUS_KM / (111.0 * max(cos(deg2rad($place->lat)), 0.01));
            $where = "
                AND raw_payload->>'session_id' IN (
                    SELECT raw_payload->>'session_id'
                    FROM external_events
                    WHERE service = 'gps'
                        AND user_id = ?
                        AND event_type = 'location_update'
                        AND (raw_payload->>'lat')::float BETWEEN ? AND ?
                        AND (raw_payload->>'lon')::float BETWEEN ? AND ?
                )";
            $whereBindings = [$userId, $place->lat - $dLat, $place->lat + $dLat, $place->lng - $dLng, $place->lng + $dLng];
        }

        $having = [];
        $havingBindings = [];
        if (! empty($filters['from'])) {
            $having[] = 'MIN(created_at) >= ?';
            $havingBindings[] = $filters['from'].' 00:00:00';
        }
        if (! empty($filters['to'])) {
            $having[] = 'MIN(created_at) < ?::date + 1';
            $havingBindings[] = $filters['to'];
        }

        $aggregate = $this->aggregateSql($where, $having === [] ? '' : 'HAVING '.implode(' AND ', $having));
        $bindings = array_merge([$userId], $whereBindings, $havingBindings);

        $total = (int) DB::scalar("SELECT COUNT(*) FROM ($aggregate) s", $bindings);

        $sort = in_array($filters['sort'] ?? null, self::SORTS, true) ? $filters['sort'] : self::SORTS[0];
        $offset = max(0, ($page - 1) * $perPage);

        if ($sort === 'distance') {
            // Same sum computeDistances() makes, done in SQL so it can order
            // the whole list rather than one page of it.
            $rows = DB::select("
                WITH legs AS (
                    SELECT
                        raw_payload->>'session_id' AS sid,
                        (raw_payload->>'lat')::float AS lat,
                        (raw_payload->>'lon')::float AS lng,
                        LAG((raw_payload->>'lat')::float) OVER w AS plat,
                        LAG((raw_payload->>'lon')::float) OVER w AS plng
                    FROM external_events
                    WHERE service = 'gps'
                        AND user_id = ?
                        AND event_type = 'location_update'
                        AND raw_payload->>'session_id' IS NOT NULL
                    WINDOW w AS (PARTITION BY raw_payload->>'session_id' ORDER BY created_at)
                ),
                hops AS (
                    SELECT sid, 2 * 6371.0 * ASIN(SQRT(
                        POWER(SIN(RADIANS(lat - plat) / 2), 2)
                        + COS(RADIANS(plat)) * COS(RADIANS(lat)) * POWER(SIN(RADIANS(lng - plng) / 2), 2)
                    )) AS km
                    FROM legs
                    WHERE plat IS NOT NULL
                ),
                dist AS (
                    SELECT sid, SUM(km) AS km FROM hops WHERE km > 0.001 GROUP BY sid
                )
                SELECT s.* FROM ($aggregate) s
                LEFT JOIN dist ON dist.sid = s.session_id
                ORDER BY COALESCE(dist.km, 0) DESC, s.first_event_at DESC
                LIMIT ? OFFSET ?
            ", array_merge([$userId], $bindings, [$perPage, $offset]));
        } else {
            $order = match ($sort) {
                'oldest' => 'first_event_at ASC',
                'duration' => 'last_event_at - first_event_at DESC, first_event_at DESC',
                default => 'first_event_at DESC',
            };
            $rows = DB::select("SELECT * FROM ($aggregate) s ORDER BY $order LIMIT ? OFFSET ?", array_merge($bindings, [$perPage, $offset]));
        }

        $sessionIds = array_map(fn ($r) => $r->session_id, $rows);
        $distances = $sessionIds === [] ? [] : $this->computeDistances($userId, $sessionIds);
        $items = array_map(fn ($row) => $this->shape($row, $distances[$row->session_id] ?? 0), $rows);

        return new LengthAwarePaginator($items, $total, $perPage, $page, [
            'path' => LengthAwarePaginator::resolveCurrentPath(),
        ]);
    }

    /**
     * Stats for a single session, or null if no events match.
     *
     * @return array<string, mixed>|null
     */
    public function forSession(int $userId, string $sessionId): ?array
    {
        $rows = DB::select(
            $this->aggregateSql(' AND raw_payload->>\'session_id\' = ?'),
            [$userId, $sessionId]
        );

        if (empty($rows)) {
            return null;
        }

        $distances = $this->computeDistances($userId, [$sessionId]);

        return $this->shape($rows[0], $distances[$sessionId] ?? 0);
    }

    /**
     * Ordered + simplified coordinates for a session.
     *
     * Mirrors the simplification step in GpsSessionMapController::buildGeoJson so
     * the OG-image renderer (which has no use for tile maps and just wants the
     * polyline shape) gets the same geometry the public session map shows.
     *
     * @return array<int, array{0: float, 1: float}> [[lng, lat], ...]
     */
    public function coordinatesFor(int $userId, string $sessionId): array
    {
        $rows = DB::select("
            SELECT
                (raw_payload->>'lon')::float AS lng,
                (raw_payload->>'lat')::float AS lat
            FROM external_events
            WHERE service = 'gps'
                AND user_id = ?
                AND event_type = 'location_update'
                AND raw_payload->>'session_id' = ?
            ORDER BY created_at ASC
        ", [$userId, $sessionId]);

        if (empty($rows)) {
            return [];
        }

        $coords = array_map(fn ($r) => [(float) $r->lng, (float) $r->lat], $rows);

        if (count($coords) > 100) {
            $coords = RouteSimplifier::simplify($coords);
        }

        return $coords;
    }

    private function aggregateSql(string $extraWhere = '', string $having = ''): string
    {
        return "
            SELECT
                raw_payload->>'session_id' AS session_id,
                MIN(created_at) AS first_event_at,
                MAX(created_at) AS last_event_at,
                COUNT(*) FILTER (WHERE event_type = 'location_update') AS ping_count,
                BOOL_OR(event_type = 'session_end') AS has_end,
                MAX((raw_payload->>'spd')::float)
                    FILTER (WHERE event_type = 'location_update') AS max_speed_ms,
                AVG((raw_payload->>'spd')::float)
                    FILTER (WHERE event_type = 'location_update') AS avg_speed_ms,
                MIN((raw_payload->>'alt')::float)
                    FILTER (WHERE event_type = 'location_update' AND raw_payload->>'alt' IS NOT NULL) AS min_altitude,
                MAX((raw_payload->>'alt')::float)
                    FILTER (WHERE event_type = 'location_update' AND raw_payload->>'alt' IS NOT NULL) AS max_altitude,
                (array_agg((raw_payload->>'battery')::int ORDER BY created_at)
                    FILTER (WHERE event_type = 'location_update' AND raw_payload->>'battery' IS NOT NULL))[1] AS battery_start,
                (array_agg((raw_payload->>'battery')::int ORDER BY created_at DESC)
                    FILTER (WHERE event_type = 'location_update' AND raw_payload->>'battery' IS NOT NULL))[1] AS battery_end
            FROM external_events
            WHERE service = 'gps'
                AND user_id = ?
                AND raw_payload->>'session_id' IS NOT NULL
                $extraWhere
            GROUP BY raw_payload->>'session_id'
            $having
        ";
    }

    /**
     * @param  array<int, string>  $sessionIds
     * @return array<string, float>
     */
    private function computeDistances(int $userId, array $sessionIds): array
    {
        $placeholders = implode(',', array_fill(0, count($sessionIds), '?'));

        $pings = DB::select("
            SELECT
                raw_payload->>'session_id' AS session_id,
                (raw_payload->>'lat')::float AS lat,
                (raw_payload->>'lon')::float AS lng
            FROM external_events
            WHERE service = 'gps'
                AND user_id = ?
                AND event_type = 'location_update'
                AND raw_payload->>'session_id' IN ($placeholders)
            ORDER BY raw_payload->>'session_id', created_at
        ", array_merge([$userId], $sessionIds));

        $distances = [];
        $prevBySession = [];

        foreach ($pings as $ping) {
            $sid = $ping->session_id;

            if (isset($prevBySession[$sid])) {
                $prev = $prevBySession[$sid];
                $delta = GeoMath::haversineDistance($prev->lat, $prev->lng, $ping->lat, $ping->lng);
                if ($delta > 0.001) {
                    $distances[$sid] = ($distances[$sid] ?? 0) + $delta;
                }
            } else {
                $distances[$sid] = 0;
            }

            $prevBySession[$sid] = $ping;
        }

        return array_map(fn ($d) => round($d, 3), $distances);
    }

    /**
     * @return array<string, mixed>
     */
    private function shape(object $row, float $distanceKm): array
    {
        return [
            'session_id' => $row->session_id,
            'started_at' => $row->first_event_at,
            'ended_at' => $row->last_event_at,
            'completed' => (bool) $row->has_end,
            'ping_count' => (int) $row->ping_count,
            'max_speed_ms' => $row->max_speed_ms !== null ? round((float) $row->max_speed_ms, 2) : null,
            'avg_speed_ms' => $row->avg_speed_ms !== null ? round((float) $row->avg_speed_ms, 2) : null,
            'min_altitude' => $row->min_altitude !== null ? round((float) $row->min_altitude, 1) : null,
            'max_altitude' => $row->max_altitude !== null ? round((float) $row->max_altitude, 1) : null,
            'battery_start' => $row->battery_start !== null ? (int) $row->battery_start : null,
            'battery_end' => $row->battery_end !== null ? (int) $row->battery_end : null,
            'distance_km' => $distanceKm,
        ];
    }
}
