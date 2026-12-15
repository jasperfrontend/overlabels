<?php

use App\Events\DuckPondUpdated;
use App\Models\Duck;
use App\Models\DuckPond;
use App\Models\OverlayAccessToken;
use App\Models\OverlayTemplate;
use App\Models\User;
use App\Services\Ducks\DuckMotion;
use App\Services\Ducks\DuckPondGate;
use App\Services\Ducks\DuckService;
use App\Services\TwitchApiService;
use App\Services\TwitchTokenService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Testing\TestResponse;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->freezeTime(); // timers are asserted to the hundredth of a second (#347)
    $this->user = User::factory()->create([
        'twitch_id' => (string) fake()->unique()->randomNumber(9),
        'access_token' => 'fake-twitch-token',
    ]);

    $this->mock(TwitchTokenService::class, function ($mock) {
        $mock->shouldReceive('ensureValidToken')->andReturnTrue();
    });
    $this->mock(TwitchApiService::class, function ($mock) {
        $mock->shouldReceive('getExtendedUserData')->andReturn([]);
        $mock->shouldReceive('enrichEventWithUserAvatars')->andReturnUsing(fn ($t, $e) => $e);
    });

    // The gate (live or Test mode, and an OBS pond on screen) is open unless
    // a test closes it. The real gate asks Reverb.
    $this->gate = new class extends DuckPondGate
    {
        public bool $open = true;

        public function isOpen(User $streamer): bool
        {
            return $this->open;
        }
    };
    $this->app->instance(DuckPondGate::class, $this->gate);
});

/** Put the pond in a live round, for tests about what happens during one. Test-only write. */
function livePond(User $user): void
{
    DuckPond::updateOrCreate(['user_id' => $user->id], ['state' => DuckPond::LIVE, 'state_until' => null, 'round' => 1]);
}

function renderDuckOverlay(User $user, string $html): TestResponse
{
    $plain = bin2hex(random_bytes(32));
    OverlayAccessToken::create([
        'user_id' => $user->id,
        'token_hash' => hash('sha256', $plain),
        'token_prefix' => substr($plain, 0, 8),
        'name' => 'duck-render-test',
        'is_active' => true,
    ]);

    $template = OverlayTemplate::factory()->create([
        'owner_id' => $user->id,
        'fork_of_id' => null,
        'type' => 'static',
        'html' => $html,
        'slug' => 'ducks-'.fake()->unique()->lexify('????????'),
        'metadata' => null,
    ]);
    $template->template_tags = $template->extractTemplateTags();
    $template->save();

    return test()->postJson('/api/overlay/render', ['slug' => $template->slug, 'token' => $plain]);
}

test('a duck joins with motion inputs inside the allowed ranges', function () {
    $duck = app(DuckService::class)->join($this->user, 'QuietFox', 'QuietFox', '123');

    expect($duck->chatter_login)->toBe('quietfox')
        ->and($duck->chatter_display_name)->toBe('QuietFox')
        ->and($duck->species)->toBeGreaterThanOrEqual(0)->toBeLessThan(DuckService::SPECIES_COUNT)
        ->and($duck->start_x)->toBeGreaterThanOrEqual(0.0)->toBeLessThanOrEqual(DuckMotion::TRACK_LENGTH)
        ->and($duck->speed)->toBeGreaterThanOrEqual(DuckService::MIN_SPEED)->toBeLessThanOrEqual(DuckService::MAX_SPEED)
        ->and($duck->direction)->toBeIn([1, -1])
        ->and(abs($duck->spawned_at - DuckService::now()))->toBeLessThan(5.0);
});

test('joining twice keeps the first duck exactly as it was', function () {
    $service = app(DuckService::class);
    $first = $service->join($this->user, 'quietfox', 'QuietFox');
    $again = $service->join($this->user, 'QUIETFOX', 'QuietFox');

    expect($again->id)->toBe($first->id)
        ->and($again->start_x)->toBe($first->start_x)
        ->and($again->species)->toBe($first->species)
        ->and(Duck::count())->toBe(1);
});

test('the duck a join returns is exactly the duck stored, to the last digit', function () {
    // The referee and every pond read the stored row; the model a join hands
    // back must not be a slightly different duck.
    for ($i = 0; $i < 20; $i++) {
        $duck = app(DuckService::class)->join($this->user, "chatter{$i}", "Chatter{$i}");

        expect($duck->fresh()->toPond())->toBe($duck->toPond());
    }
});

test('a new duck is broadcast to the ponds as one small delta, a repeat join is not', function () {
    Event::fake([DuckPondUpdated::class]);
    $service = app(DuckService::class);

    $duck = $service->join($this->user, 'quietfox', 'QuietFox');
    $service->join($this->user, 'quietfox', 'QuietFox');

    Event::assertDispatchedTimes(DuckPondUpdated::class, 1);
    Event::assertDispatched(DuckPondUpdated::class, function (DuckPondUpdated $e) use ($duck) {
        return $e->broadcasterId === (string) $this->user->twitch_id
            && $e->broadcastAs() === 'duck.updated'
            && $e->broadcastWith() === ['ducks' => [$duck->toPond()], 'pop' => null, 'round' => null, 'removed' => []]
            && strlen(json_encode($e->broadcastWith())) < 1024;
    });
});

test('one pond per streamer: the same chatter can have a duck in two channels', function () {
    $other = User::factory()->create(['twitch_id' => '999000111']);
    $service = app(DuckService::class);

    $service->join($this->user, 'quietfox', 'QuietFox');
    $service->join($other, 'quietfox', 'QuietFox');

    expect(Duck::count())->toBe(2)
        ->and($service->pond($this->user)['ducks'])->toHaveCount(1);
});

test('a template that draws a pond gets every duck, its motion inputs and the server clock', function () {
    $this->gate->open = false; // two ducks and an open gate would start a countdown
    $service = app(DuckService::class);
    $a = $service->join($this->user, 'quietfox', 'QuietFox');
    $b = $service->join($this->user, 'noodlebyte', 'noodlebyte');

    $response = renderDuckOverlay($this->user, '<div class="pond">[[[duck_pond]]]</div>')->assertOk();

    $pond = $response->json('duck_pond');
    expect(array_key_first($pond))->toBe('server_now')
        ->and(abs($pond['server_now'] - microtime(true)))->toBeLessThan(5.0)
        ->and($pond['ducks'])->toHaveCount(2)
        ->and($pond['ducks'][0])->toBe($a->fresh()->toPond())
        ->and($pond['ducks'][1]['login'])->toBe('noodlebyte')
        ->and(array_keys($pond['ducks'][0]))->toBe(['id', 'login', 'name', 'species', 'design', 'startX', 'speed', 'direction', 'spawnedAt', 'pops', 'hitAt', 'leavesAt', 'quacksLeft', 'lastQuackAt', 'fake'])
        ->and($pond['round'])->toBe(['state' => DuckPond::RESTING, 'until' => null, 'number' => 0, 'championId' => null, 'stormAt' => null]);
});

test('a template without a pond ships no pond', function () {
    app(DuckService::class)->join($this->user, 'quietfox', 'QuietFox');

    expect(renderDuckOverlay($this->user, '<div>[[[channel_name]]]</div>')->assertOk()->json('duck_pond'))->toBeNull();
});

test('the artisan scaffolding adds ducks through the service', function () {
    $this->user->update(['twitch_data' => ['login' => 'pondowner']]);

    $this->artisan('ducks:join', ['streamer' => 'pondowner', 'logins' => ['quietfox', 'noodlebyte']])->assertSuccessful();

    expect(Duck::where('user_id', $this->user->id)->pluck('chatter_login')->sort()->values()->all())->toBe(['noodlebyte', 'quietfox']);
});

/** Park a duck at a fixed track spot so a pop's outcome is certain. Test-only write. */
function parkDuck(Duck $duck, float $x, int $pops = 1): Duck
{
    Duck::whereKey($duck->id)->update(['start_x' => $x, 'speed' => 0, 'pops' => $pops]);

    return $duck->fresh();
}

/**
 * Ducks join BEFORE the round goes live: a live round with a single duck in it
 * ends on the spot (that duck is champion), so single-duck tests add a
 * bystander parked far away.
 */
function bystander(DuckService $service, User $user): Duck
{
    return parkDuck($service->join($user, 'bystander', 'bystander'), 980);
}

test('a pop spends one pop and broadcasts the popper and the ball', function () {
    $service = app(DuckService::class);
    $popper = parkDuck($service->join($this->user, 'quietfox', 'QuietFox'), 500, pops: 2);
    bystander($service, $this->user);
    livePond($this->user);
    Event::fake([DuckPondUpdated::class]);

    $pop = $service->pop($this->user, 'quietfox', 'QuietFox', side: -1, angle: 45);

    expect($pop['byId'])->toBe($popper->id)
        ->and($pop['side'])->toBe(-1)
        ->and($pop['angle'])->toBe(45)
        ->and($pop['hitId'])->toBeNull()
        ->and($popper->fresh()->pops)->toBe(1)
        ->and($popper->fresh()->leaves_at)->toEqualWithDelta(DuckService::now() + DuckService::LEAVE_SECONDS, 0.01);
    Event::assertDispatched(DuckPondUpdated::class, fn (DuckPondUpdated $e) => $e->pop === $pop
        && count($e->ducks) === 1
        && $e->ducks[0]['pops'] === 1);
});

test('a pop at 0 degrees lands on the popper, a moment later', function () {
    $service = app(DuckService::class);
    $popper = parkDuck($service->join($this->user, 'quietfox', 'QuietFox'), 500);
    bystander($service, $this->user);
    livePond($this->user);

    $pop = $service->pop($this->user, 'quietfox', 'QuietFox', side: 1, angle: 0);

    expect($pop['hitId'])->toBe($popper->id)
        ->and($popper->fresh()->hit_at)->toBe($pop['landsAt'])
        ->and($pop['landsAt'])->toBeGreaterThan(DuckService::now());
});

test('a flat pop hits the nearest duck on that side, and only it is marked', function () {
    $service = app(DuckService::class);
    parkDuck($service->join($this->user, 'quietfox', 'QuietFox'), 500);
    $near = parkDuck($service->join($this->user, 'noodlebyte', 'noodlebyte'), 600);
    $far = parkDuck($service->join($this->user, 'pixelmoth', 'pixelmoth'), 800);
    livePond($this->user);
    Event::fake([DuckPondUpdated::class]);

    $pop = $service->pop($this->user, 'quietfox', 'QuietFox', side: 1, angle: 90);

    expect($pop['hitId'])->toBe($near->id)
        ->and($near->fresh()->hit_at)->not->toBeNull()
        ->and($far->fresh()->hit_at)->toBeNull();
    Event::assertDispatched(DuckPondUpdated::class, fn (DuckPondUpdated $e) => collect($e->ducks)->pluck('id')->sort()->values()->all() === collect([$near->id, $pop['byId']])->sort()->values()->all());
});

test('a duck already claimed by an earlier ball is never hit twice', function () {
    $service = app(DuckService::class);
    parkDuck($service->join($this->user, 'quietfox', 'QuietFox'), 500, pops: 2);
    $near = parkDuck($service->join($this->user, 'noodlebyte', 'noodlebyte'), 600);
    $far = parkDuck($service->join($this->user, 'pixelmoth', 'pixelmoth'), 800);
    livePond($this->user);

    $service->pop($this->user, 'quietfox', 'QuietFox', side: 1, angle: 90);
    $second = $service->pop($this->user, 'quietfox', 'QuietFox', side: 1, angle: 90);

    expect($second['hitId'])->toBe($far->id)
        ->and($near->fresh()->hit_at)->toBeLessThan($far->fresh()->hit_at);
});

test('an empty magazine pops nothing and broadcasts nothing', function () {
    $service = app(DuckService::class);
    $duck = parkDuck($service->join($this->user, 'quietfox', 'QuietFox'), 500, pops: 0);
    bystander($service, $this->user);
    livePond($this->user);
    Event::fake([DuckPondUpdated::class]);

    expect($service->pop($this->user, 'quietfox', 'QuietFox', side: 1, angle: 45))->toBeNull()
        ->and($duck->fresh()->pops)->toBe(0);
    Event::assertNotDispatched(DuckPondUpdated::class);
});

test('a duck that has been hit cannot pop any more', function () {
    $service = app(DuckService::class);
    $duck = parkDuck($service->join($this->user, 'quietfox', 'QuietFox'), 500, pops: 3);
    bystander($service, $this->user);
    livePond($this->user);
    Duck::whereKey($duck->id)->update(['hit_at' => DuckService::now() - 1]);

    expect($service->pop($this->user, 'quietfox', 'QuietFox', side: 1, angle: 45))->toBeNull()
        ->and($duck->fresh()->pops)->toBe(3);
});

test('popping without a duck joins first, then pops', function () {
    $service = app(DuckService::class);
    bystander($service, $this->user);
    livePond($this->user);

    $pop = $service->pop($this->user, 'newcomer', 'Newcomer', side: 1, angle: 45);

    $duck = Duck::where('chatter_login', 'newcomer')->first();
    expect($duck)->not->toBeNull()
        ->and($pop['byId'])->toBe($duck->id)
        ->and($duck->pops)->toBe(0);
});

test('the render payload drops ducks that sank a while ago, keeps the ones still sinking', function () {
    $service = app(DuckService::class);
    $long = $service->join($this->user, 'longgone', 'longgone');
    $sinking = $service->join($this->user, 'sinking', 'sinking');
    Duck::whereKey($long->id)->update(['hit_at' => DuckService::now() - DuckService::GONE_AFTER - 1]);
    Duck::whereKey($sinking->id)->update(['hit_at' => DuckService::now() - 1]);

    $logins = collect($service->pond($this->user)['ducks'])->pluck('login')->all();

    expect($logins)->toBe(['sinking']);
});

test('DuckService is the only code that writes ducks', function () {
    // The referee rule: every change to a pond goes through one service, so
    // nothing can move, add or remove a duck behind the referee's back. A
    // structural scan, the way IntegrationProvisioningTest guards provision().
    $offenders = [];
    $pattern = '/\bDuck(Pond)?::(create|insert|upsert|updateOrCreate|firstOrCreate|query\(\)->(update|delete)|where\(.*\)->(update|delete))|\$(duck|pond)->(save|update|delete)\(/';

    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(app_path())) as $file) {
        if ($file->getExtension() !== 'php' || str_ends_with($file->getPathname(), 'DuckService.php')) {
            continue;
        }
        if (preg_match($pattern, file_get_contents($file->getPathname()))) {
            $offenders[] = str_replace(base_path().DIRECTORY_SEPARATOR, '', $file->getPathname());
        }
    }

    expect($offenders)->toBe([]);
});
