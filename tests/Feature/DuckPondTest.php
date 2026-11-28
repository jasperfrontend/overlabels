<?php

use App\Events\DuckPondUpdated;
use App\Models\Duck;
use App\Models\OverlayAccessToken;
use App\Models\OverlayTemplate;
use App\Models\User;
use App\Services\Ducks\DuckMotion;
use App\Services\Ducks\DuckService;
use App\Services\TwitchApiService;
use App\Services\TwitchTokenService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Testing\TestResponse;

uses(RefreshDatabase::class);

beforeEach(function () {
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
});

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
        ->and(abs($duck->spawned_at - microtime(true)))->toBeLessThan(5.0);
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
            && $e->broadcastWith() === ['duck' => $duck->toPond()]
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
    $service = app(DuckService::class);
    $a = $service->join($this->user, 'quietfox', 'QuietFox');
    $b = $service->join($this->user, 'noodlebyte', 'noodlebyte');

    $response = renderDuckOverlay($this->user, '<div class="pond">[[[duck_pond]]]</div>')->assertOk();

    $pond = $response->json('duck_pond');
    expect(abs($pond['server_now'] - microtime(true)))->toBeLessThan(5.0)
        ->and($pond['ducks'])->toHaveCount(2)
        ->and($pond['ducks'][0])->toBe($a->fresh()->toPond())
        ->and($pond['ducks'][1]['login'])->toBe('noodlebyte')
        ->and(array_keys($pond['ducks'][0]))->toBe(['id', 'login', 'name', 'species', 'startX', 'speed', 'direction', 'spawnedAt']);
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

test('DuckService is the only code that writes ducks', function () {
    // The referee rule: every change to a pond goes through one service, so
    // nothing can move, add or remove a duck behind the referee's back. A
    // structural scan, the way IntegrationProvisioningTest guards provision().
    $offenders = [];
    $pattern = '/\bDuck::(create|insert|upsert|updateOrCreate|firstOrCreate|query\(\)->(update|delete)|where\(.*\)->(update|delete))|\$duck->(save|update|delete)\(/';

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
