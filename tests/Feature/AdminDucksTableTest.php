<?php

use App\Models\DuckDesign;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;

uses(DatabaseTransactions::class);

// /admin/ducks through the shared admin table (AT11). AdminDuckDesignTest keeps the page's behaviour.

function ducksTableUser(array $attrs = []): User
{
    return User::factory()->create(array_merge([
        'twitch_id' => (string) fake()->unique()->randomNumber(9),
    ], $attrs));
}

function ducksTableIds($response): array
{
    return collect($response->viewData('page')['props']['rows']['data'])->pluck('id')->sort()->values()->all();
}

test('the search finds a duck by its designer, in any case, or by its id', function () {
    $viewer = ducksTableUser(['role' => User::ROLE_DUCK_DESIGNER, 'name' => 'QuietFoxZq']);
    $byOwner = DuckDesign::factory()->create(['user_id' => $viewer->id]);
    $other = DuckDesign::factory()->create(['user_id' => ducksTableUser()->id]);
    $admin = ducksTableUser(['role' => 'admin']);

    expect(ducksTableIds($this->actingAs($admin)->get('/admin/ducks?search=quietfoxzq')))->toBe([$byOwner->public_id])
        ->and(ducksTableIds($this->actingAs($admin)->get('/admin/ducks?search='.$other->public_id)))->toBe([$other->public_id]);
});

test('the swimming filter finds the design each designer has on the water', function () {
    $viewer = ducksTableUser(['role' => User::ROLE_DUCK_DESIGNER, 'name' => 'SwimTestZq']);
    $swimming = DuckDesign::factory()->create(['user_id' => $viewer->id]);
    $resting = DuckDesign::factory()->create(['user_id' => $viewer->id]);
    $viewer->forceFill(['active_duck_design_id' => $swimming->id])->save();
    $admin = ducksTableUser(['role' => 'admin']);

    expect(ducksTableIds($this->actingAs($admin)->get('/admin/ducks?search=swimtestzq&swimming=1')))->toBe([$swimming->public_id])
        ->and(ducksTableIds($this->actingAs($admin)->get('/admin/ducks?search=swimtestzq&swimming=0')))->toBe([$resting->public_id]);
});

test('a banned designer is marked on their ducks', function () {
    $viewer = ducksTableUser(['role' => User::ROLE_DUCK_DESIGNER, 'name' => 'BannedDuckZq']);
    DuckDesign::factory()->create(['user_id' => $viewer->id]);
    $viewer->ban();

    $rows = $this->actingAs(ducksTableUser(['role' => 'admin']))->get('/admin/ducks?search=bannedduckzq')->viewData('page')['props']['rows']['data'];

    expect($rows[0]['owner']['banned'])->toBeTrue()
        ->and($rows[0]['owner'])->not->toHaveKey('twitch_id');
});
