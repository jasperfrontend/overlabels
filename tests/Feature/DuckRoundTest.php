<?php

use App\Jobs\EvaluateDuckPond;
use App\Models\Duck;
use App\Models\DuckPond;
use App\Models\OverlayAccessToken;
use App\Models\User;
use App\Services\Ducks\DuckPondGate;
use App\Services\Ducks\DuckService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->user = User::factory()->create(['twitch_id' => (string) fake()->unique()->randomNumber(9)]);
    $this->gate = new class extends DuckPondGate
    {
        public bool $open = true;

        public function isOpen(User $streamer): bool
        {
            return $this->open;
        }
    };
    $this->app->instance(DuckPondGate::class, $this->gate);
    $this->ducks = app(DuckService::class);
});

function roundOf(User $user): DuckPond
{
    return DuckPond::where('user_id', $user->id)->firstOrFail();
}

/**
 * Put the pond in a live round. Call it AFTER the ducks join: a live round
 * with one duck in it ends on the spot, that duck being champion. Test-only.
 */
function liveRound(User $user): void
{
    DuckPond::updateOrCreate(['user_id' => $user->id], ['state' => DuckPond::LIVE, 'state_until' => null, 'round' => 1]);
}

/** Park a duck still at a track spot. Test-only write. */
function parkRoundDuck(Duck $duck, float $x, array $extra = []): Duck
{
    Duck::whereKey($duck->id)->update(['start_x' => $x, 'speed' => 0] + $extra);

    return $duck->fresh();
}

test('two ducks and an open gate start the countdown', function () {
    $this->ducks->join($this->user, 'quietfox', 'QuietFox');
    expect(roundOf($this->user)->state)->toBe(DuckPond::RESTING);

    $this->ducks->join($this->user, 'noodlebyte', 'noodlebyte');

    $round = roundOf($this->user);
    expect($round->state)->toBe(DuckPond::STARTING)
        ->and($round->state_until)->toEqualWithDelta(DuckService::now() + DuckService::COUNTDOWN_SECONDS, 0.01);
});

test('a closed gate (offline, no Test mode, or no OBS pond) keeps the pond resting', function () {
    $this->gate->open = false;

    $this->ducks->join($this->user, 'quietfox', 'QuietFox');
    $this->ducks->join($this->user, 'noodlebyte', 'noodlebyte');

    expect(roundOf($this->user)->state)->toBe(DuckPond::RESTING)
        ->and(roundOf($this->user)->next_check_at)->not->toBeNull();
});

test('the countdown ends in a live round, numbered', function () {
    $this->ducks->join($this->user, 'quietfox', 'QuietFox');
    $this->ducks->join($this->user, 'noodlebyte', 'noodlebyte');

    $this->travel((int) DuckService::COUNTDOWN_SECONDS + 1)->seconds();
    $this->ducks->evaluate($this->user);

    expect(roundOf($this->user)->state)->toBe(DuckPond::LIVE)
        ->and(roundOf($this->user)->round)->toBe(1);
});

test('the idle timer starts when the round goes live, not when the duck joined', function () {
    $this->ducks->join($this->user, 'quietfox', 'QuietFox');
    $this->travel(10)->seconds();
    $this->ducks->join($this->user, 'noodlebyte', 'noodlebyte');

    $this->travel((int) DuckService::COUNTDOWN_SECONDS + 1)->seconds();
    $this->ducks->evaluate($this->user);

    expect(roundOf($this->user)->state)->toBe(DuckPond::LIVE);
    foreach (Duck::where('user_id', $this->user->id)->get() as $duck) {
        expect($duck->leaves_at)->toEqualWithDelta(DuckService::now() + DuckService::LEAVE_SECONDS, 0.01);
    }
});

test('a duck joining between rounds gives every duck a fresh idle timer, so nobody leaves before the round', function () {
    $first = $this->ducks->join($this->user, 'quietfox', 'QuietFox');
    $this->travel(50)->seconds();
    $this->ducks->join($this->user, 'noodlebyte', 'noodlebyte');

    expect($first->fresh()->leaves_at)->toEqualWithDelta(DuckService::now() + DuckService::LEAVE_SECONDS, 0.01);
});

test('a duck joining mid-round leaves the other ducks alone', function () {
    $first = $this->ducks->join($this->user, 'quietfox', 'QuietFox');
    $second = $this->ducks->join($this->user, 'noodlebyte', 'noodlebyte');
    liveRound($this->user);
    $this->travel(20)->seconds();
    $before = [$first->fresh()->leaves_at, $second->fresh()->leaves_at];

    $this->ducks->join($this->user, 'pixelmoth', 'pixelmoth');

    expect([$first->fresh()->leaves_at, $second->fresh()->leaves_at])->toBe($before);
});

test('the countdown falls back to resting when a duck leaves before it ends', function () {
    $this->ducks->join($this->user, 'quietfox', 'QuietFox');
    $leaver = $this->ducks->join($this->user, 'noodlebyte', 'noodlebyte');
    Duck::whereKey($leaver->id)->update(['leaves_at' => DuckService::now() - 1]);

    $this->ducks->evaluate($this->user);

    expect(roundOf($this->user)->state)->toBe(DuckPond::RESTING);
});

test('pops do nothing between rounds, and spend nothing', function () {
    $duck = $this->ducks->join($this->user, 'quietfox', 'QuietFox', pops: 3);

    expect($this->ducks->pop($this->user, 'quietfox', 'QuietFox', side: 1, angle: 45))->toBeNull()
        ->and($duck->fresh()->pops)->toBe(3);
});

test('the last duck in play is the champion, but only once every ball has landed', function () {
    // Frozen: a flat ball lands 0.11 s after the pop, and on a loaded machine
    // more than that passed between the pop and the assertion.
    $this->freezeTime();
    $a = parkRoundDuck($this->ducks->join($this->user, 'quietfox', 'QuietFox'), 500, ['pops' => 1]);
    parkRoundDuck($this->ducks->join($this->user, 'noodlebyte', 'noodlebyte'), 600);
    liveRound($this->user);

    $pop = $this->ducks->pop($this->user, 'quietfox', 'QuietFox', side: 1, angle: 90);
    expect(roundOf($this->user)->state)->toBe(DuckPond::LIVE); // the ball is still in the air

    $this->travel(2)->seconds();
    $this->ducks->evaluate($this->user);

    $round = roundOf($this->user);
    expect($pop['hitId'])->not->toBeNull()
        ->and($round->state)->toBe(DuckPond::CHAMPION)
        ->and($round->champion_duck_id)->toBe($a->id);
});

test('after the celebration the round is cleared: out ducks leave, the champion stays with its pops, quacks come back', function () {
    DuckPond::create(['user_id' => $this->user->id, 'state' => DuckPond::LIVE, 'round' => 1]);
    $champ = parkRoundDuck($this->ducks->join($this->user, 'quietfox', 'QuietFox'), 500, ['pops' => 3, 'quacks_left' => 1]);
    $loser = parkRoundDuck($this->ducks->join($this->user, 'noodlebyte', 'noodlebyte'), 600, ['hit_at' => DuckService::now() - 1]);

    $this->ducks->evaluate($this->user);
    expect(roundOf($this->user)->state)->toBe(DuckPond::CHAMPION);

    $this->travel((int) DuckService::CHAMPION_SECONDS + 1)->seconds();
    // Keep the champion from timing out while the clock jumps.
    Duck::whereKey($champ->id)->update(['leaves_at' => DuckService::now() + 60]);
    $this->ducks->evaluate($this->user);

    expect(roundOf($this->user)->state)->toBe(DuckPond::RESTING)
        ->and(Duck::find($loser->id))->toBeNull()
        ->and($champ->fresh()->pops)->toBe(3)
        ->and($champ->fresh()->quacks_left)->toBe(DuckService::QUACKS_PER_ROUND);
});

test('the last ducks leaving together means nobody wins', function () {
    $a = $this->ducks->join($this->user, 'quietfox', 'QuietFox');
    $b = $this->ducks->join($this->user, 'noodlebyte', 'noodlebyte');
    liveRound($this->user);
    Duck::whereIn('id', [$a->id, $b->id])->update(['leaves_at' => DuckService::now() - 1]);

    $this->ducks->evaluate($this->user);

    expect(roundOf($this->user)->state)->toBe(DuckPond::RESTING)
        ->and(roundOf($this->user)->champion_duck_id)->toBeNull()
        ->and(Duck::count())->toBe(0);
});

test('a quack spends one, pushes the leave timer back, and waits out its cooldown', function () {
    $duck = $this->ducks->join($this->user, 'quietfox', 'QuietFox');
    $this->travel(10)->seconds();

    expect($this->ducks->quack($this->user, 'quietfox'))->toBeTrue();
    $fresh = $duck->fresh();
    expect($fresh->quacks_left)->toBe(DuckService::QUACKS_PER_ROUND - 1)
        ->and($fresh->leaves_at)->toEqualWithDelta(DuckService::now() + DuckService::LEAVE_SECONDS, 0.01)
        ->and($this->ducks->quack($this->user, 'quietfox'))->toBeFalse(); // inside the cooldown

    $this->travel((int) DuckService::QUACK_COOLDOWN + 1)->seconds();
    expect($this->ducks->quack($this->user, 'quietfox'))->toBeTrue();
});

test('quacks run out: never unlimited', function () {
    $this->ducks->join($this->user, 'quietfox', 'QuietFox');
    for ($i = 0; $i < DuckService::QUACKS_PER_ROUND; $i++) {
        expect($this->ducks->quack($this->user, 'quietfox'))->toBeTrue();
        $this->travel((int) DuckService::QUACK_COOLDOWN + 1)->seconds();
    }

    expect($this->ducks->quack($this->user, 'quietfox'))->toBeFalse();
});

test('a duck whose leave timer ran out is out of play: it cannot quack, pop or be hit', function () {
    parkRoundDuck($this->ducks->join($this->user, 'quietfox', 'QuietFox'), 500, ['pops' => 2]);
    $gone = parkRoundDuck($this->ducks->join($this->user, 'noodlebyte', 'noodlebyte'), 600);
    parkRoundDuck($this->ducks->join($this->user, 'pixelmoth', 'pixelmoth'), 50); // keeps the round going
    liveRound($this->user);
    Duck::whereKey($gone->id)->update(['leaves_at' => DuckService::now() - 1]);

    $pop = $this->ducks->pop($this->user, 'quietfox', 'QuietFox', side: 1, angle: 90);

    expect($pop['hitId'])->toBeNull()
        ->and($this->ducks->quack($this->user, 'noodlebyte'))->toBeFalse()
        ->and($gone->fresh()->hit_at)->toBeNull();
});

test('a duck that is out waits for the round to end, then joins again fresh', function () {
    $this->gate->open = false;
    $old = $this->ducks->join($this->user, 'quietfox', 'QuietFox');
    liveRound($this->user);
    Duck::whereKey($old->id)->update(['hit_at' => DuckService::now() - 1]);

    expect($this->ducks->join($this->user, 'quietfox', 'QuietFox')->id)->toBe($old->id);

    DuckPond::where('user_id', $this->user->id)->update(['state' => DuckPond::RESTING]);
    $new = $this->ducks->join($this->user, 'quietfox', 'QuietFox');

    expect($new->id)->not->toBe($old->id)
        ->and($new->hit_at)->toBeNull();
});

test('a wake-up that runs a moment early still schedules the one it was meant to be', function () {
    // Found in Firefox: the database queue keeps whole seconds, so the job for
    // a leave timer at :50.356 ran at :50.0. The ducks were still in play, the
    // stored next check was that very moment, so nothing was scheduled and the
    // round stayed live with nobody left in it.
    $a = $this->ducks->join($this->user, 'quietfox', 'QuietFox');
    $this->ducks->join($this->user, 'noodlebyte', 'noodlebyte');
    liveRound($this->user);
    $leavesAt = $a->fresh()->leaves_at;
    DuckPond::where('user_id', $this->user->id)->update(['next_check_at' => $leavesAt]);

    Queue::fake();
    $this->travelTo(Carbon::createFromTimestampMs((int) round(($leavesAt - 0.3) * 1000)));
    $this->ducks->evaluate($this->user);

    Queue::assertPushed(EvaluateDuckPond::class);
});

test('only the OBS pond channel of the token owner can be joined with an overlay token', function () {
    config(['broadcasting.connections.reverb.key' => 'test-key', 'broadcasting.connections.reverb.secret' => 'test-secret']);
    $plain = bin2hex(random_bytes(32));
    OverlayAccessToken::create(['user_id' => $this->user->id, 'token_hash' => hash('sha256', $plain), 'token_prefix' => substr($plain, 0, 8), 'name' => 'pond', 'is_active' => true]);
    $auth = fn (string $channel) => $this->postJson('/api/overlay/broadcasting/auth', ['slug' => 'any', 'token' => $plain, 'socket_id' => '123.456', 'channel_name' => $channel]);

    $auth('private-duck-pond.'.$this->user->twitch_id)->assertOk()->assertJsonStructure(['auth']);
    $auth('private-duck-pond.999999999')->assertForbidden();
});
