<?php

use App\Models\DuckDesign;
use App\Models\User;
use App\Services\Ducks\DuckNumbers;
use App\Services\Ducks\DuckService;
use Illuminate\Foundation\Testing\DatabaseTransactions;

uses(DatabaseTransactions::class);

/**
 * The switch-over (Part D, E7): with DUCK_MINT_REQUIRED on, only a minted
 * duck swims. Off, nothing changes, which is how it ships until the
 * extension is live on Twitch.
 */
function switchViewer(): User
{
    return User::factory()->create(['twitch_id' => (string) fake()->unique()->numberBetween(400000000, 499999999), 'role' => 'duck_designer']);
}

function switchMinted(User $viewer): DuckDesign
{
    $design = DuckDesign::factory()->create(['user_id' => $viewer->id]);
    do {
        $number = random_int(10_000_000, 99_999_999_999);
    } while (! DuckNumbers::availableFor($number));
    $design->markMinted($number);

    return $design->fresh();
}

it('lets any saved duck swim while the switch is off', function () {
    config(['services.twitch_extension.mint_required' => false]);
    $viewer = switchViewer();
    $design = DuckDesign::factory()->create(['user_id' => $viewer->id]);

    $this->actingAs($viewer)->post(route('ducks.active'), ['id' => $design->public_id])->assertSessionHasNoErrors();

    expect(DuckService::activeDesignFor($viewer->twitch_id))->toBe($design->public_id);
    $this->actingAs($viewer)->get(route('ducks.designer'))->assertInertia(fn ($page) => $page->where('mintRequired', false));
});

it('refuses to make an unminted design swim once minting is required, and takes a minted one', function () {
    config(['services.twitch_extension.mint_required' => true]);
    $viewer = switchViewer();
    $unminted = DuckDesign::factory()->create(['user_id' => $viewer->id]);
    $minted = switchMinted($viewer);

    $this->actingAs($viewer)->post(route('ducks.active'), ['id' => $unminted->public_id])->assertSessionHasErrors('id');
    expect($viewer->fresh()->active_duck_design_id)->toBeNull();

    $this->actingAs($viewer)->post(route('ducks.active'), ['id' => $minted->public_id])->assertSessionHasNoErrors();
    expect(DuckService::activeDesignFor($viewer->twitch_id))->toBe($minted->public_id);

    // Stopping is always allowed.
    $this->actingAs($viewer)->post(route('ducks.active'), ['id' => null])->assertSessionHasNoErrors();
    expect($viewer->fresh()->active_duck_design_id)->toBeNull();

    $this->actingAs($viewer)->get(route('ducks.designer'))->assertInertia(fn ($page) => $page->where('mintRequired', true));
});

it('stops an unminted duck that was already picked from swimming, so it joins as a random species', function () {
    $viewer = switchViewer();
    $design = DuckDesign::factory()->create(['user_id' => $viewer->id]);
    $viewer->forceFill(['active_duck_design_id' => $design->id])->save();

    config(['services.twitch_extension.mint_required' => true]);

    expect(DuckService::activeDesignFor($viewer->twitch_id))->toBeNull()
        ->and($viewer->fresh()->active_duck_design_id)->toBe($design->id); // the pick is kept, not erased
});
