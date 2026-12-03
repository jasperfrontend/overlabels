<?php

use App\Http\Controllers\Ducks\DuckDesignController;
use App\Models\DuckDesign;
use App\Models\User;
use App\Services\UserDeletionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

/*
 * Duck Designer D3 (2026-11-30): the designer page. Save up to ten designs,
 * pick the one that swims ("Use this duck"), delete; saving never activates.
 */

function viewer(): User
{
    return User::factory()->create(['role' => User::ROLE_DUCK_DESIGNER]);
}

function validDesign(array $overrides = []): array
{
    return [
        'H' => '#1f6a3a', 'K' => '#1f5a30', 'N' => '#ffffff', 'R' => '#6a3a24', 'F' => '#c8c8c4',
        'W' => '#8a8478', 'S' => '#3a5fd0', 'T' => '#1d1d1d', 'B' => '#e8c83a', 'preset' => 'mallard',
        ...$overrides,
    ];
}

test('every species link names the bare designer as its canonical page', function () {
    $this->get('/ducks?from=pintail')->assertOk()
        ->assertSee('<link rel="canonical" href="'.url('/ducks').'" />', false);
});

test('the designer shares its own title, description and image, not the site defaults', function () {
    $this->get('/ducks?from=pintail')->assertOk()
        ->assertSee('<title>Duck Designer - design your own duck for Duck&#039;n Quack</title>', false)
        ->assertSee('<meta property="og:url" content="'.url('/ducks').'" />', false)
        ->assertSee('<meta property="og:image" content="'.url('/products/duckn-quack-hero.jpg').'" />', false)
        ->assertDontSee('Free Twitch Chat Games and Chat Overlay', false);
});

test('a shared saved duck opens on the bench with its own preview card', function () {
    $design = viewer()->duckDesigns()->create(['design' => validDesign()]);

    $html = $this->get("/ducks?duck={$design->public_id}")->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('sharedDesign', validDesign()))
        ->assertSee('<meta property="og:title" content="Designed in the Overlabels Duck Designer" />', false)
        ->assertSee('<meta property="og:url" content="'.url("/ducks?duck={$design->public_id}").'" />', false)
        ->assertSee('<link rel="canonical" href="'.url('/ducks').'" />', false)
        ->getContent();

    // A rendered card is /og/<hash>.png; without resvg (CI) the render falls
    // back to /ogimage.png. Either way it is not the designer's own hero.
    preg_match('#<meta property="og:image" content="([^"]+)"#', $html, $m);
    expect($m[1] ?? '')->toMatch('#/og/[0-9a-f]{64}\.png$|/ogimage\.png$#');
});

test('a ?d= link, an unknown id or a banned author gets the plain designer card', function () {
    $author = viewer();
    $design = $author->duckDesigns()->create(['design' => validDesign()]);
    $author->ban();

    foreach (['/ducks?d=AbUAFWpKMFo6JP_______6ioqGpqaipaOh0dHWp6iv___w', '/ducks?duck=zzzzzzzzzz', '/ducks?duck=../../etc', "/ducks?duck={$design->public_id}"] as $url) {
        $this->get($url)->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('sharedDesign', null))
            ->assertSee('<meta property="og:image" content="'.url('/products/duckn-quack-hero.jpg').'" />', false);
    }
});

test('a guest sees the designer and can design, not save', function () {
    $this->get('/ducks')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('ducks/Designer')
        ->where('loggedIn', false)
        ->where('designs', [])
        ->where('maxSaved', DuckDesignController::MAX_SAVED));

    $this->post('/ducks/designs', ['design' => validDesign()])->assertRedirect();
    expect(DuckDesign::count())->toBe(0);
});

test('a viewer saves a design, and saving does not make it swim', function () {
    $viewer = viewer();

    $this->actingAs($viewer)->post('/ducks/designs', ['design' => validDesign(['H' => '#2255ff', 'sail' => true])])->assertRedirect();

    $saved = $viewer->duckDesigns()->sole();
    expect($saved->design['H'])->toBe('#2255ff')
        ->and($saved->design['sail'])->toBeTrue()
        ->and($viewer->fresh()->active_duck_design_id)->toBeNull();

    $this->actingAs($viewer)->get('/ducks')->assertInertia(fn (Assert $page) => $page
        ->has('designs', 1)
        ->where('designs.0.id', $saved->public_id)
        ->where('designs.0.active', false));
});

test('a design with pixels, text or a made-up switch is refused', function () {
    $viewer = viewer();

    foreach ([validDesign(['marks' => [[1, 1, '#000000']]]), validDesign(['patch' => 'swastika']), validDesign(['H' => 'red']), 'not a design'] as $design) {
        $this->actingAs($viewer)->post('/ducks/designs', ['design' => $design])->assertSessionHasErrors('design');
    }
    expect(DuckDesign::count())->toBe(0);
});

test('ten saved ducks is the most there is room for', function () {
    $viewer = viewer();
    DuckDesign::factory()->count(DuckDesignController::MAX_SAVED)->create(['user_id' => $viewer->id]);

    $this->actingAs($viewer)->post('/ducks/designs', ['design' => validDesign()])->assertSessionHasErrors('design');

    expect($viewer->duckDesigns()->count())->toBe(DuckDesignController::MAX_SAVED);
});

test('use this duck, stop using it, and only your own', function () {
    $viewer = viewer();
    $mine = DuckDesign::factory()->create(['user_id' => $viewer->id]);
    $theirs = DuckDesign::factory()->create();

    $this->actingAs($viewer)->post('/ducks/active', ['id' => $mine->public_id])->assertRedirect();
    expect($viewer->fresh()->active_duck_design_id)->toBe($mine->id);

    $this->actingAs($viewer)->post('/ducks/active', ['id' => $theirs->public_id])->assertNotFound();
    expect($viewer->fresh()->active_duck_design_id)->toBe($mine->id);

    $this->actingAs($viewer)->post('/ducks/active', ['id' => null])->assertRedirect();
    expect($viewer->fresh()->active_duck_design_id)->toBeNull();
});

test('deleting your active duck clears it, and nobody deletes yours', function () {
    $viewer = viewer();
    $mine = DuckDesign::factory()->create(['user_id' => $viewer->id]);
    $viewer->forceFill(['active_duck_design_id' => $mine->id])->save();

    $this->actingAs(viewer())->delete("/ducks/designs/{$mine->public_id}")->assertNotFound();
    expect(DuckDesign::find($mine->id))->not->toBeNull();

    $this->actingAs($viewer)->delete("/ducks/designs/{$mine->public_id}")->assertRedirect();
    expect(DuckDesign::find($mine->id))->toBeNull()
        ->and($viewer->fresh()->active_duck_design_id)->toBeNull();
});

test('a streamer can design a duck too', function () {
    $streamer = User::factory()->create();

    $this->actingAs($streamer)->post('/ducks/designs', ['design' => validDesign()])->assertRedirect();

    expect($streamer->duckDesigns()->count())->toBe(1);
});

test('erasing an account takes its ducks with it', function () {
    $viewer = viewer();
    DuckDesign::factory()->count(2)->create(['user_id' => $viewer->id]);

    app(UserDeletionService::class)->eraseAccount($viewer);

    expect(DuckDesign::count())->toBe(0);
});

test('the 27-ducks gallery and the product page lead to the designer', function () {
    $this->get('/products/duckn-quack/ducks')->assertOk()
        ->assertSee('Design your own duck')
        ->assertSee('href="'.route('ducks.designer').'"', false);

    $this->get(route('products.show', 'duckn-quack'))->assertOk()->assertSee('href="/ducks"', false);
});

test('a logged-in viewer\'s navbar points at their duck, never the dashboard', function () {
    $this->actingAs(viewer())->get('/products/duckn-quack/ducks')->assertOk()
        ->assertSee('Your duck')
        ->assertDontSee('href="'.route('dashboard.index').'"', false);
});
