<?php

use App\Events\DuckPondUpdated;
use App\Models\Duck;
use App\Models\DuckPond;
use App\Models\User;
use App\Services\Ducks\DuckMotion;
use App\Services\Ducks\DuckPondGate;
use App\Services\Ducks\DuckService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;

uses(RefreshDatabase::class);

/*
 * The hailstorm (2026-11-29): every duck left out of pops starts a storm after
 * a warning; hail falls until one duck is left; a quack in the storm is a dive
 * that nothing lands on.
 */

beforeEach(function () {
    $this->freezeTime();
    $this->user = User::factory()->create(['twitch_id' => (string) fake()->unique()->randomNumber(9)]);
    $this->app->instance(DuckPondGate::class, new class extends DuckPondGate
    {
        public function isOpen(User $streamer): bool
        {
            return true;
        }
    });
    $this->ducks = app(DuckService::class);
});

function stormPond(User $user): DuckPond
{
    return DuckPond::where('user_id', $user->id)->firstOrFail();
}

/** A live round already in its storm, started `$ago` seconds back. Test-only write. */
function stormRaging(User $user, float $ago): void
{
    $now = DuckService::now();
    DuckPond::updateOrCreate(['user_id' => $user->id], [
        'state' => DuckPond::LIVE, 'state_until' => null, 'round' => 1,
        'storm_at' => $now - $ago, 'next_hail_at' => $now,
    ]);
}

/** A duck parked still at a track spot, with a long leave timer. Test-only write. */
function stormDuck(DuckService $ducks, User $user, string $login, float $x, array $extra = []): Duck
{
    $duck = $ducks->join($user, $login, $login);
    Duck::whereKey($duck->id)->update(['start_x' => $x, 'speed' => 0, 'leaves_at' => DuckService::now() + 600] + $extra);

    return $duck->fresh();
}

test('every duck out of pops in a live round brings the storm, after a warning', function () {
    stormDuck($this->ducks, $this->user, 'quietfox', 200, ['pops' => 0]);
    stormDuck($this->ducks, $this->user, 'noodlebyte', 700, ['pops' => 0]);
    DuckPond::updateOrCreate(['user_id' => $this->user->id], ['state' => DuckPond::LIVE, 'state_until' => null, 'round' => 1]);
    Event::fake([DuckPondUpdated::class]);

    $this->ducks->evaluate($this->user);

    $pond = stormPond($this->user);
    expect($pond->storm_at)->toEqualWithDelta(DuckService::now() + DuckService::STORM_WARNING, 0.01)
        ->and($pond->toPond()['stormAt'])->toBe($pond->storm_at);
    // Only the warning: no hail before the storm starts.
    Event::assertDispatched(DuckPondUpdated::class, fn ($e) => $e->round !== null && $e->round['stormAt'] !== null);
    Event::assertNotDispatched(DuckPondUpdated::class, fn ($e) => ($e->pop['hail'] ?? false) === true);
});

test('no storm while any duck still has a pop', function () {
    stormDuck($this->ducks, $this->user, 'quietfox', 200, ['pops' => 0]);
    stormDuck($this->ducks, $this->user, 'noodlebyte', 700, ['pops' => 1]);
    DuckPond::updateOrCreate(['user_id' => $this->user->id], ['state' => DuckPond::LIVE, 'state_until' => null, 'round' => 1]);

    $this->ducks->evaluate($this->user);

    expect(stormPond($this->user)->storm_at)->toBeNull();
});

test('once the warning is over the sky drops hail, and keeps dropping it', function () {
    stormDuck($this->ducks, $this->user, 'quietfox', 200, ['pops' => 0]);
    stormDuck($this->ducks, $this->user, 'noodlebyte', 700, ['pops' => 0]);
    DuckPond::updateOrCreate(['user_id' => $this->user->id], ['state' => DuckPond::LIVE, 'state_until' => null, 'round' => 1]);
    $this->ducks->evaluate($this->user);
    Event::fake([DuckPondUpdated::class]);

    $this->travel((int) DuckService::STORM_WARNING + 1)->seconds();
    $this->ducks->evaluate($this->user);

    Event::assertDispatched(DuckPondUpdated::class, fn ($e) => ($e->pop['hail'] ?? false) === true && $e->pop['byId'] === 0
        && $e->pop['landsAt'] > DuckService::now() && $e->pop['landX'] >= 0 && $e->pop['landX'] <= 1000);
    expect(stormPond($this->user)->next_hail_at)->toEqualWithDelta(DuckService::now() + DuckService::HAIL_TICK, 0.01);
});

test('hail never takes the last duck standing, so the storm ends with a winner', function () {
    // Three ducks on one spot, deep into the storm: most stones are aimed at them.
    $all = collect([
        stormDuck($this->ducks, $this->user, 'quietfox', 500, ['pops' => 0]),
        stormDuck($this->ducks, $this->user, 'noodlebyte', 500, ['pops' => 0]),
        stormDuck($this->ducks, $this->user, 'pixelmoth', 520, ['pops' => 0]),
    ]);
    stormRaging($this->user, 100);

    for ($tick = 0; $tick < 120 && stormPond($this->user)->state === DuckPond::LIVE; $tick++) {
        $this->ducks->evaluate($this->user);
        $standing = Duck::whereIn('id', $all->pluck('id'))->whereNull('hit_at')->count();
        expect($standing)->toBeGreaterThanOrEqual(1);
        $this->travel(1)->seconds();
        Duck::whereIn('id', $all->pluck('id'))->update(['leaves_at' => DuckService::now() + 600]);
    }
    $this->ducks->evaluate($this->user);

    $pond = stormPond($this->user);
    expect($pond->state)->toBe(DuckPond::CHAMPION)
        ->and(Duck::find($pond->champion_duck_id)->hit_at)->toBeNull()
        ->and($pond->storm_at)->toBeNull(); // the storm is over with the round
});

test('nothing lands on a diving duck', function () {
    $diver = stormDuck($this->ducks, $this->user, 'quietfox', 500, ['pops' => 0]);
    $others = collect([
        stormDuck($this->ducks, $this->user, 'noodlebyte', 500, ['pops' => 0]),
        stormDuck($this->ducks, $this->user, 'pixelmoth', 500, ['pops' => 0]),
        stormDuck($this->ducks, $this->user, 'ticanuk', 500, ['pops' => 0]),
    ]);
    $othersHit = 0;

    for ($trial = 0; $trial < 25; $trial++) {
        stormRaging($this->user, 100);
        // Timed so the dive covers every stone of this batch: they land from
        // HAIL_FALL to HAIL_TICK + HAIL_FALL from now. The extra 0.1 keeps the last
        // stone from rounding onto the exact moment the dive ends (#351).
        $quackAt = DuckService::now() + DuckService::HAIL_TICK + DuckService::HAIL_FALL - DuckService::DIVE_SECONDS + 0.1;
        Duck::whereKey($diver->id)->update(['last_quack_at' => $quackAt, 'hit_at' => null]);
        Duck::whereIn('id', $others->pluck('id'))->update(['hit_at' => null]);

        $this->ducks->evaluate($this->user);

        expect($diver->fresh()->hit_at)->toBeNull();
        $othersHit += Duck::whereIn('id', $others->pluck('id'))->whereNotNull('hit_at')->count();
    }

    expect($othersHit)->toBeGreaterThan(0); // the hail was landing on the spot all along
});

test('a quack in the storm dives under a ball already on its way', function () {
    $duck = stormDuck($this->ducks, $this->user, 'quietfox', 500, ['pops' => 0, 'hit_at' => DuckService::now() + 1]);
    stormDuck($this->ducks, $this->user, 'noodlebyte', 700, ['pops' => 0]);
    stormRaging($this->user, 10);
    // Only the ball on its way is under test: no hail batch now, which can land past the dive.
    DuckPond::where('user_id', $this->user->id)->update(['next_hail_at' => DuckService::now() + 60]);

    expect($this->ducks->quack($this->user, 'quietfox'))->toBeTrue()
        ->and($duck->fresh()->hit_at)->toBeNull();
});

test('outside a storm a quack is only a quack: a ball on its way still lands', function () {
    $landsAt = DuckService::now() + 1;
    $duck = stormDuck($this->ducks, $this->user, 'quietfox', 500, ['hit_at' => $landsAt]);
    stormDuck($this->ducks, $this->user, 'noodlebyte', 700);
    DuckPond::updateOrCreate(['user_id' => $this->user->id], ['state' => DuckPond::LIVE, 'state_until' => null, 'round' => 1]);

    expect($this->ducks->quack($this->user, 'quietfox'))->toBeTrue()
        ->and($duck->fresh()->hit_at)->toEqualWithDelta($landsAt, 0.01);
});

test('a thrown ball does not land on a diving duck either', function () {
    stormDuck($this->ducks, $this->user, 'quietfox', 500, ['pops' => 1]);
    $diver = stormDuck($this->ducks, $this->user, 'noodlebyte', 600, ['pops' => 0, 'last_quack_at' => DuckService::now()]);
    stormRaging($this->user, 10);
    // Only the thrown ball is under test: no hail batch now, which can land past the dive.
    DuckPond::where('user_id', $this->user->id)->update(['next_hail_at' => DuckService::now() + 60]);

    $pop = $this->ducks->pop($this->user, 'quietfox', 'quietfox', side: 1, angle: 90);

    expect($pop['hitId'])->toBeNull()
        ->and($diver->fresh()->hit_at)->toBeNull();
});

/** Two moving ducks out of pops in a live round, the storm announced. Test-only writes. */
function stormAnnounced(DuckService $ducks, User $user): array
{
    $a = $ducks->join($user, 'quietfox', 'quietfox');
    $b = $ducks->join($user, 'noodlebyte', 'noodlebyte');
    Duck::whereKey($a->id)->update(['start_x' => 200, 'speed' => 40, 'direction' => 1, 'pops' => 0]);
    Duck::whereKey($b->id)->update(['start_x' => 990, 'speed' => 80, 'direction' => 1, 'pops' => 0]);
    DuckPond::updateOrCreate(['user_id' => $user->id], ['state' => DuckPond::LIVE, 'state_until' => null, 'round' => 1]);
    $ducks->evaluate($user);

    return [$a->fresh(), $b->fresh()];
}

test('the storm warning freezes every duck where it is, then lets it swim on', function () {
    $a = $this->ducks->join($this->user, 'quietfox', 'quietfox');
    $b = $this->ducks->join($this->user, 'noodlebyte', 'noodlebyte');
    // noodlebyte turns around at the far end before the freeze.
    Duck::whereKey($a->id)->update(['start_x' => 200, 'speed' => 40, 'direction' => 1, 'pops' => 0, 'spawned_at' => DuckService::now() - 3]);
    Duck::whereKey($b->id)->update(['start_x' => 990, 'speed' => 80, 'direction' => 1, 'pops' => 0, 'spawned_at' => DuckService::now() - 3]);
    $now = DuckService::now();
    $before = [$a->id => $a->fresh(), $b->id => $b->fresh()];
    DuckPond::updateOrCreate(['user_id' => $this->user->id], ['state' => DuckPond::LIVE, 'state_until' => null, 'round' => 1]);

    $this->ducks->evaluate($this->user);

    $stormAt = stormPond($this->user)->storm_at;
    expect(stormPond($this->user)->frozenAt($now))->toBeTrue();
    foreach ($before as $id => $old) {
        $frozen = Duck::find($id);
        $was = DuckMotion::at($old->start_x, $old->speed, $old->direction, $old->spawned_at, $now);
        foreach ([$now, $now + 2.5, $stormAt] as $at) {
            $is = DuckMotion::at($frozen->start_x, $frozen->speed, $frozen->direction, $frozen->spawned_at, $at);
            expect($is['x'])->toEqualWithDelta($was['x'], 0.001)->and($is['facing'])->toBe($was['facing']);
        }
        // After the freeze it swims on the way it was going.
        $later = DuckMotion::at($frozen->start_x, $frozen->speed, $frozen->direction, $frozen->spawned_at, $stormAt + 1);
        expect($later['x'])->toEqualWithDelta($was['x'] + $was['facing'] * $old->speed, 0.001)
            ->and($frozen->leaves_at)->toEqualWithDelta($old->leaves_at + DuckService::STORM_WARNING, 0.01);
    }
});

test('pops, quacks and joins wait out the freeze', function () {
    [$a] = stormAnnounced($this->ducks, $this->user);
    Duck::whereKey($a->id)->update(['pops' => 1]);

    expect($this->ducks->pop($this->user, 'quietfox', 'quietfox', side: 1, angle: 45))->toBeNull()
        ->and($this->ducks->quack($this->user, 'quietfox'))->toBeFalse()
        ->and($a->fresh()->pops)->toBe(1)
        ->and($a->fresh()->quacks_left)->toBe(DuckService::QUACKS_PER_ROUND);

    $late = $this->ducks->join($this->user, 'pixelmoth', 'pixelmoth');
    expect($late->spawned_at)->toBe(stormPond($this->user)->storm_at);

    $this->travel((int) DuckService::STORM_WARNING + 1)->seconds();
    expect($this->ducks->quack($this->user, 'quietfox'))->toBeTrue();
});
