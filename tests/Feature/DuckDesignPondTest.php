<?php

use App\Events\DuckPondUpdated;
use App\Models\Duck;
use App\Models\DuckDesign;
use App\Models\User;
use App\Services\Ducks\DuckPondGate;
use App\Services\Ducks\DuckService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/*
 * Duck Designer D4 (2026-11-30): a chatter with an active design gets their
 * own duck in any pond. Only the design's short public id rides Reverb; the
 * pond fetches the design from api.overlay.duck-design.
 */

beforeEach(function () {
    $this->streamer = User::factory()->create(['twitch_id' => '900100200']);
    $this->app->instance(DuckPondGate::class, new class extends DuckPondGate
    {
        public function isOpen(User $streamer): bool
        {
            return false; // no rounds needed here
        }
    });
    $this->ducks = app(DuckService::class);
});

/** A viewer whose active duck is a saved design. */
function viewerWithDuck(string $twitchId = '700000001'): array
{
    $viewer = User::factory()->create(['twitch_id' => $twitchId, 'role' => User::ROLE_DUCK_DESIGNER]);
    $design = DuckDesign::factory()->create(['user_id' => $viewer->id]);
    $viewer->forceFill(['active_duck_design_id' => $design->id])->save();

    return [$viewer, $design];
}

test('a chatter with an active design joins as their own duck, in any channel', function () {
    [, $design] = viewerWithDuck();
    $other = User::factory()->create(['twitch_id' => '900100300']);

    $here = $this->ducks->join($this->streamer, 'quietfox', 'QuietFox', '700000001');
    $there = $this->ducks->join($other, 'quietfox', 'QuietFox', '700000001');

    expect($here->design_public_id)->toBe($design->public_id)
        ->and($there->design_public_id)->toBe($design->public_id)
        ->and($here->toPond()['design'])->toBe($design->public_id)
        ->and($here->toPond())->toHaveKey('species'); // the fallback stays
});

test('no active design, no Twitch id, or a saved-but-unused design: a random species', function () {
    $viewer = User::factory()->create(['twitch_id' => '700000002']);
    DuckDesign::factory()->create(['user_id' => $viewer->id]); // saved, never "Use this duck"

    expect($this->ducks->join($this->streamer, 'noodlebyte', 'noodlebyte', '700000002')->design_public_id)->toBeNull()
        ->and($this->ducks->join($this->streamer, 'pixelmoth', 'pixelmoth', null)->design_public_id)->toBeNull()
        ->and($this->ducks->join($this->streamer, 'stranger', 'stranger', '799999999')->design_public_id)->toBeNull();
});

test('a banned Overlabels account never gets its duck in a pond', function () {
    [$viewer] = viewerWithDuck();
    $viewer->ban();

    expect($this->ducks->join($this->streamer, 'quietfox', 'QuietFox', '700000001')->design_public_id)->toBeNull();
});

test('a duck already swimming keeps its looks when the design is deleted', function () {
    [, $design] = viewerWithDuck();
    $duck = $this->ducks->join($this->streamer, 'quietfox', 'QuietFox', '700000001');

    $design->delete();

    expect($duck->fresh()->design_public_id)->toBe($design->public_id);
});

test('the pond fetches a design by id, cacheable forever once minted', function () {
    [, $design] = viewerWithDuck();

    $response = $this->getJson("/api/overlay/duck-designs/{$design->public_id}")->assertOk();

    // Unminted, it can still be minted and gain a sheen (Part D, E6).
    expect($response->json('id'))->toBe($design->public_id)
        ->and($response->json('design'))->toEqualCanonicalizing($design->design)
        ->and($response->headers->get('Cache-Control'))->not->toContain('immutable');

    $design->markMinted(random_int(100_000_000_000, 999_999_999_999));

    expect($this->getJson("/api/overlay/duck-designs/{$design->public_id}")->headers->get('Cache-Control'))->toContain('immutable');
});

test('a gone design or a banned author answers 404, so the pond draws the species', function () {
    [$viewer, $design] = viewerWithDuck();

    $this->getJson('/api/overlay/duck-designs/zzzzzzzzzz')->assertNotFound();

    $viewer->ban();
    $this->getJson("/api/overlay/duck-designs/{$design->public_id}")->assertNotFound();
});

test('thirty custom ducks in one broadcast stay far under Reverb\'s 10 KB', function () {
    $ducks = [];
    for ($i = 0; $i < 30; $i++) {
        [, $design] = viewerWithDuck((string) (710000000 + $i));
        $ducks[] = $this->ducks->join($this->streamer, 'viewer_with_a_long_name_'.$i, 'Viewer_With_A_Long_Name_'.$i, (string) (710000000 + $i))->toPond();
    }

    $event = new DuckPondUpdated('900100200', $ducks);
    $bytes = strlen(json_encode(['event' => 'duck.updated', 'data' => $event->broadcastWith()]));

    expect(collect($ducks)->whereNotNull('design'))->toHaveCount(30)
        ->and($bytes)->toBeLessThan(10 * 1024);
});

test('a design never rides the broadcast, only its id', function () {
    viewerWithDuck();
    $pond = $this->ducks->join($this->streamer, 'quietfox', 'QuietFox', '700000001')->toPond();

    expect(json_encode($pond))->not->toContain('#1f6a3a');
    expect(Duck::count())->toBe(1);
});
