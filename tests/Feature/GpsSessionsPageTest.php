<?php

use App\Models\GeoPlace;
use App\Models\User;
use App\Services\Geo\PlaceResolverService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

uses(DatabaseTransactions::class);

/**
 * /dashboard/gps-sessions: the list is paginated, the search box is a place
 * search through the local gazetteer, and the date range and order run in SQL
 * so every page agrees with the total.
 */
beforeEach(function () {
    PlaceResolverService::flushCountryNameMap();

    foreach ([
        ['Amsterdam', 'NL', 52.37403, 4.88969, 821752],
        ['Avarua', 'CK', -21.2075, -159.77546, 13373],
    ] as [$name, $cc, $lat, $lng, $pop]) {
        $place = GeoPlace::create([
            'geonames_id' => random_int(1, PHP_INT_MAX),
            'name' => $name,
            'ascii_name' => $name,
            'country_code' => $cc,
            'lat' => $lat,
            'lng' => $lng,
            'population' => $pop,
        ]);
        $place->names()->create(['name_normalized' => PlaceResolverService::normalize($name)]);
    }

    $this->user = User::factory()->create();
});

/**
 * A straight-line session: $pings pings from $from to $to, one a minute,
 * starting at $start, closed with a session_end.
 */
function gpsSession(User $user, string $id, array $from, array $to, int $pings, Carbon $start): void
{
    $rows = [];
    for ($i = 0; $i < $pings; $i++) {
        $f = $pings > 1 ? $i / ($pings - 1) : 0;
        $rows[] = [
            'user_id' => $user->id,
            'service' => 'gps',
            'event_type' => 'location_update',
            'message_id' => "$id-$i",
            'raw_payload' => json_encode([
                'session_id' => $id,
                'lat' => $from[0] + ($to[0] - $from[0]) * $f,
                'lon' => $from[1] + ($to[1] - $from[1]) * $f,
                'spd' => 1.4,
            ]),
            'created_at' => $start->copy()->addMinutes($i),
        ];
    }
    $rows[] = [
        'user_id' => $user->id,
        'service' => 'gps',
        'event_type' => 'session_end',
        'message_id' => "$id-end",
        'raw_payload' => json_encode(['session_id' => $id]),
        'created_at' => $start->copy()->addMinutes($pings),
    ];
    DB::table('external_events')->insert($rows);
}

function sessionIds(Assert $page): array
{
    return collect($page->toArray()['props']['sessions']['data'])->pluck('session_id')->all();
}

it('searches by place: a town name finds the sessions that came near it', function () {
    gpsSession($this->user, 'ams', [52.37, 4.89], [52.38, 4.88], 5, Carbon::parse('2026-12-01 10:00'));
    gpsSession($this->user, 'raro', [-21.207, -159.775], [-21.204, -159.804], 5, Carbon::parse('2026-12-02 10:00'));

    $this->actingAs($this->user)
        ->get('/dashboard/gps-sessions?search=amsterdamm')
        ->assertInertia(fn (Assert $page) => $page
            ->where('place.label', 'Amsterdam, Netherlands')
            ->where('sessions.total', 1)
            ->where('sessions.data.0.session_id', 'ams'));
});

it('matches nothing for a name the gazetteer does not know', function () {
    gpsSession($this->user, 'raro', [-21.207, -159.775], [-21.204, -159.804], 5, Carbon::parse('2026-12-02 10:00'));

    $this->actingAs($this->user)
        ->get('/dashboard/gps-sessions?search=nowhereville')
        ->assertInertia(fn (Assert $page) => $page
            ->where('place', null)
            ->where('sessions.total', 0)
            ->where('filters.search', 'nowhereville'));
});

it('filters on the date range, both ends inclusive', function () {
    gpsSession($this->user, 'nov30', [52.37, 4.89], [52.38, 4.88], 3, Carbon::parse('2026-11-30 23:00'));
    gpsSession($this->user, 'dec01', [52.37, 4.89], [52.38, 4.88], 3, Carbon::parse('2026-12-01 00:30'));
    gpsSession($this->user, 'dec03', [52.37, 4.89], [52.38, 4.88], 3, Carbon::parse('2026-12-03 23:30'));
    gpsSession($this->user, 'dec04', [52.37, 4.89], [52.38, 4.88], 3, Carbon::parse('2026-12-04 00:10'));

    $this->actingAs($this->user)
        ->get('/dashboard/gps-sessions?from=2026-12-01&to=2026-12-03')
        ->assertInertia(fn (Assert $page) => expect(sessionIds($page))->toBe(['dec03', 'dec01']));
});

it('orders by distance and by duration across the whole list', function () {
    // short: ~1.1 km over 3 min; long: ~11 km over 4 min; slow: ~2.2 km over 20 min
    gpsSession($this->user, 'short', [52.37, 4.89], [52.38, 4.89], 4, Carbon::parse('2026-12-03 10:00'));
    gpsSession($this->user, 'long', [52.37, 4.89], [52.47, 4.89], 5, Carbon::parse('2026-12-02 10:00'));
    gpsSession($this->user, 'slow', [52.37, 4.89], [52.39, 4.89], 21, Carbon::parse('2026-12-01 10:00'));

    $this->actingAs($this->user)->get('/dashboard/gps-sessions')
        ->assertInertia(fn (Assert $page) => expect(sessionIds($page))->toBe(['short', 'long', 'slow']));
    $this->actingAs($this->user)->get('/dashboard/gps-sessions?sort=oldest')
        ->assertInertia(fn (Assert $page) => expect(sessionIds($page))->toBe(['slow', 'long', 'short']));
    $this->actingAs($this->user)->get('/dashboard/gps-sessions?sort=distance')
        ->assertInertia(fn (Assert $page) => expect(sessionIds($page))->toBe(['long', 'slow', 'short']));
    $this->actingAs($this->user)->get('/dashboard/gps-sessions?sort=duration')
        ->assertInertia(fn (Assert $page) => expect(sessionIds($page))->toBe(['slow', 'long', 'short']));
});

it('paginates twenty to a page, so no session is out of reach', function () {
    for ($i = 0; $i < 23; $i++) {
        gpsSession($this->user, sprintf('s%02d', $i), [52.37, 4.89], [52.38, 4.88], 2, Carbon::parse('2026-12-01 10:00')->addHours($i));
    }

    $this->actingAs($this->user)->get('/dashboard/gps-sessions')
        ->assertInertia(fn (Assert $page) => $page
            ->where('sessions.total', 23)
            ->where('sessions.last_page', 2)
            ->has('sessions.data', 20));

    $this->actingAs($this->user)->get('/dashboard/gps-sessions?page=2')
        ->assertInertia(fn (Assert $page) => expect(sessionIds($page))->toBe(['s02', 's01', 's00']));
});

it('lists only the signed-in streamer\'s sessions', function () {
    $other = User::factory()->create();
    gpsSession($other, 'theirs', [52.37, 4.89], [52.38, 4.88], 3, Carbon::parse('2026-12-01 10:00'));
    gpsSession($this->user, 'mine', [52.37, 4.89], [52.38, 4.88], 3, Carbon::parse('2026-12-01 10:00'));

    $this->actingAs($this->user)->get('/dashboard/gps-sessions?search=amsterdam')
        ->assertInertia(fn (Assert $page) => expect(sessionIds($page))->toBe(['mine']));
});
