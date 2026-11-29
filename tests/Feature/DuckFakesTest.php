<?php

use App\Models\Duck;
use App\Models\DuckPond;
use App\Models\ExternalIntegration;
use App\Models\User;
use App\Services\Bot\BotChatAdminService;
use App\Services\Ducks\DuckPondGate;
use App\Services\Ducks\DuckService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->user = User::factory()->create(['twitch_id' => '888111']);
    $this->gate = new class extends DuckPondGate
    {
        public bool $open = true;

        public function isOpen(User $streamer): bool
        {
            return $this->open;
        }
    };
    $this->app->instance(DuckPondGate::class, $this->gate);
    $this->integration = ExternalIntegration::create(['user_id' => $this->user->id, 'service' => 'ducks', 'enabled' => true, 'settings' => []]);
    $this->ducks = app(DuckService::class);
    $this->admin = app(BotChatAdminService::class);
});

function duckAdmin(string $action, string $payload = ''): string
{
    return test()->admin->dispatch(test()->user, ['subject' => 'duck', 'action' => $action, 'payload' => $payload]);
}

test('the PHP species names match duckSprites.ts, in order', function () {
    $ts = file_get_contents(base_path('resources/js/ducks/duckSprites.ts'));
    preg_match_all("/name: '([^']+)'/", $ts, $m);

    expect($m[1])->toBe(DuckService::SPECIES_NAMES)
        ->and(count(DuckService::SPECIES_NAMES))->toBe(DuckService::SPECIES_COUNT);
});

test('!ol duck spawn adds fake ducks named after their species, never like a viewer', function () {
    expect(duckAdmin('spawn', '3'))->toBe('3 fake ducks in the pond');

    $fakes = Duck::where('is_fake', true)->get();
    expect($fakes)->toHaveCount(3);
    foreach ($fakes as $fake) {
        expect($fake->chatter_login)->toStartWith(DuckService::FAKE_PREFIX)
            ->and($fake->chatter_login)->toContain(':') // a colon is never in a Twitch login
            ->and(strtolower($fake->chatter_display_name))->not->toContain('ducky')
            ->and($fake->chatter_display_name)->toStartWith(DuckService::SPECIES_NAMES[$fake->species])
            ->and($fake->pops)->toBe(0)
            ->and($fake->next_act_at)->not->toBeNull();
    }
});

test('fake ducks joining between rounds give the ducks already waiting a fresh idle timer', function () {
    $this->gate->open = false; // keep the pond resting
    $waiting = $this->ducks->join($this->user, 'quietfox', 'QuietFox');
    $this->travel(50)->seconds();

    $this->ducks->spawnFakes($this->user, 1);

    expect($waiting->fresh()->leaves_at)->toEqualWithDelta(DuckService::now() + DuckService::LEAVE_SECONDS, 0.01);
});

test('there are never more than 10 fake ducks in play, however often spawning is asked for', function () {
    duckAdmin('spawn', '10');
    expect(duckAdmin('spawn', '5'))->toBe('the pond already holds 10 fake ducks')
        ->and(Duck::where('is_fake', true)->count())->toBe(DuckService::MAX_FAKES);
});

test('spawn takes 1 to 10, and a bare spawn adds one', function () {
    expect(duckAdmin('spawn', '11'))->toStartWith('usage:')
        ->and(duckAdmin('spawn', '0'))->toStartWith('usage:')
        ->and(duckAdmin('spawn'))->toBe('1 fake duck in the pond');
});

test('fake ducks start with the streamer\'s spawn pops', function () {
    expect(duckAdmin('options', 'spawn pops 3'))->toBe('saved: fake ducks start with 3 pops');
    duckAdmin('spawn', '2');

    expect(Duck::where('is_fake', true)->pluck('pops')->unique()->all())->toBe([3])
        ->and(duckAdmin('options', 'spawn pops 99'))->toStartWith('usage:');
});

test('auto-spawn adds its ducks each tick and can never flood the pond past 10', function () {
    expect(duckAdmin('spawn', 'auto 4 10'))->toBe('auto-spawn on: 4 every 10 seconds, never more than 10 at once')
        ->and(Duck::where('is_fake', true)->count())->toBe(4);

    for ($tick = 0; $tick < 6; $tick++) {
        $this->travel(11)->seconds();
        // Keep everyone from timing out while the clock jumps.
        Duck::query()->update(['leaves_at' => DuckService::now() + 60]);
        $this->ducks->evaluate($this->user);
    }

    // In play: fakes start with no pops, so the round's hailstorm takes some,
    // and a duck that was hit keeps its row until the round ends.
    expect(Duck::where('is_fake', true)->get()->filter(fn (Duck $d) => $d->inPlayAt(DuckService::now()))->count())->toBe(DuckService::MAX_FAKES);
});

test('auto-spawn refuses an interval under 10 seconds or more than 10 ducks', function () {
    expect(duckAdmin('spawn', 'auto 2 5'))->toStartWith('usage:')
        ->and(duckAdmin('spawn', 'auto 11 30'))->toStartWith('usage:')
        ->and(Duck::count())->toBe(0);
});

test('a bare spawn auto uses the saved default, and off stops it', function () {
    expect(duckAdmin('options', 'spawn auto 2 20'))->toBe('saved: !ol duck spawn auto now means 2 every 20 seconds')
        ->and(duckAdmin('spawn', 'auto'))->toBe('auto-spawn on: 2 every 20 seconds, never more than 10 at once')
        ->and(Duck::where('is_fake', true)->count())->toBe(2);

    expect(duckAdmin('spawn', 'auto off'))->toBe('auto-spawn off');
    $this->travel(25)->seconds();
    Duck::query()->update(['leaves_at' => DuckService::now() + 60]);
    $this->ducks->evaluate($this->user);

    expect(Duck::where('is_fake', true)->count())->toBe(2)
        ->and(DuckPond::where('user_id', $this->user->id)->value('next_spawn_at'))->toBeNull();
});

test('auto-spawn waits while the gate is closed', function () {
    $this->gate->open = false;
    duckAdmin('spawn', 'auto 3 10');

    expect(Duck::count())->toBe(0);
});

test('a fake duck pops in a live round when its moment comes, and quacks to stay when its timer runs low', function () {
    $this->gate->open = false; // no countdown noise
    duckAdmin('options', 'spawn pops 3');
    duckAdmin('spawn', '2');
    DuckPond::where('user_id', $this->user->id)->update(['state' => DuckPond::LIVE, 'round' => 1]);
    $this->freezeTime();

    // Make every fake due now; at 3 pops and a live round, some pop (a 6 in 10 roll each, over a few tries).
    for ($i = 0; $i < 10 && Duck::where('is_fake', true)->sum('pops') === 6; $i++) {
        Duck::query()->update(['next_act_at' => DuckService::now() - 1]);
        $this->ducks->evaluate($this->user);
    }
    expect((int) Duck::where('is_fake', true)->sum('pops'))->toBeLessThan(6);

    // Out of pops, with the leave timer under half: it quacks. Between rounds,
    // since every duck out of pops in a live round freezes the game for a storm.
    DuckPond::where('user_id', $this->user->id)->update(['state' => DuckPond::RESTING]);
    Duck::query()->update(['pops' => 0, 'next_act_at' => DuckService::now() - 1, 'leaves_at' => DuckService::now() + 5, 'hit_at' => null]);
    $this->ducks->evaluate($this->user);
    expect(Duck::where('is_fake', true)->where('quacks_left', '<', DuckService::QUACKS_PER_ROUND)->count())->toBeGreaterThan(0);
});

test('a round with only fake ducks still ends', function () {
    // Nobody at the keyboard: three fakes, a live round, the clock stepping on.
    // Quacks run out, pops run out, leave timers do the rest.
    $this->gate->open = false; // no new countdown once it ends, so "not live" sticks
    duckAdmin('options', 'spawn pops 2');
    duckAdmin('spawn', '3');
    DuckPond::where('user_id', $this->user->id)->update(['state' => DuckPond::LIVE, 'round' => 1]);
    $this->freezeTime();

    $ended = false;
    for ($s = 0; $s < 60 && ! $ended; $s++) { // 60 steps of 5 s = 5 minutes
        $this->travel(5)->seconds();
        $this->ducks->evaluate($this->user);
        $ended = DuckPond::where('user_id', $this->user->id)->value('state') !== DuckPond::LIVE;
    }

    expect($ended)->toBeTrue();
});

test('fake ducks are refilled by follows like everyone', function () {
    duckAdmin('spawn', '1');

    $this->ducks->refillAll($this->user, 1, 3);

    expect(Duck::where('is_fake', true)->value('pops'))->toBe(1);
});
