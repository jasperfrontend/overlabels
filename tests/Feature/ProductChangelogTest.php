<?php

use App\Http\Controllers\ProductController;
use App\Models\Recipe;
use App\Models\RecipeInstance;
use App\Models\User;
use App\Services\Recipes\RecipeCatalog;
use App\Services\Recipes\RecipeInstaller;
use App\Services\Recipes\RecipeManifestValidator;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Inertia\Testing\AssertableInertia as Assert;

uses(DatabaseTransactions::class);

/**
 * The manifest changelog is a list, newest first, one entry per version, and
 * a version cannot ship without its entry. It is the product page's What's
 * new, the "You're on version 1. Version 2 is out." line, and the shelf
 * card's Updated badge. See docs/private/product-versioning.md, section 7.
 */
function changelogManifest(array $changelog, int $version = 2): array
{
    $manifest = json_decode(file_get_contents(base_path('resources/recipes/coin_flip/manifest.json')), true, 512, JSON_THROW_ON_ERROR);
    $manifest['version'] = $version;
    $manifest['changelog'] = $changelog;

    return $manifest;
}

function changelogErrorMessages(array $manifest): array
{
    return array_column((new RecipeManifestValidator)->validate($manifest)['errors'], 'message');
}

it('accepts every shipped manifest, each with an entry for its own version', function () {
    foreach (app(RecipeCatalog::class)->all() as $slug => $manifest) {
        expect(changelogErrorMessages($manifest))->toBe([], $slug)
            ->and(collect($manifest['changelog'])->pluck('version')->all())->toContain($manifest['version']);
    }
});

it('refuses a version without its changelog entry', function () {
    expect(changelogErrorMessages(changelogManifest([['version' => 1, 'date' => '2026-05-13', 'summary' => 'First.']])))
        ->toContain('Version 2 has no changelog entry. Add one to the changelog list, newest first.');

    $manifest = changelogManifest([]);
    unset($manifest['changelog']);
    expect(changelogErrorMessages($manifest))->toContain('Version 2 has no changelog entry. Add one to the changelog list, newest first.');
});

it('refuses an entry for a version that does not exist yet, a duplicate, and the wrong order', function () {
    expect(changelogErrorMessages(changelogManifest([
        ['version' => 3, 'date' => '2026-12-01', 'summary' => 'Future.'],
        ['version' => 2, 'date' => '2026-11-01', 'summary' => 'Now.'],
    ])))->toContain('Changelog entry for version 3, but the manifest is version 2.');

    expect(changelogErrorMessages(changelogManifest([
        ['version' => 2, 'date' => '2026-11-01', 'summary' => 'Now.'],
        ['version' => 2, 'date' => '2026-11-02', 'summary' => 'Again.'],
    ])))->toContain('Version 2 has two changelog entries.');

    expect(changelogErrorMessages(changelogManifest([
        ['version' => 1, 'date' => '2026-05-13', 'summary' => 'First.'],
        ['version' => 2, 'date' => '2026-11-01', 'summary' => 'Now.'],
    ])))->toContain('The changelog is newest first: version 2 comes before version 1.');
});

it('refuses a changelog that is not the list shape', function () {
    $manifest = changelogManifest([]);
    $manifest['changelog'] = 'Initial release.';
    expect((new RecipeManifestValidator)->validate($manifest)['valid'])->toBeFalse();

    expect((new RecipeManifestValidator)->validate(changelogManifest([
        ['version' => 2, 'date' => 'last week', 'summary' => 'Now.'],
    ]))['valid'])->toBeFalse();
});

it('shows What\'s new on every product page, latest entry first', function () {
    foreach (app(RecipeCatalog::class)->listed() as $manifest) {
        $this->get(route('products.show', $manifest['slug']))
            ->assertOk()
            ->assertSee("What's new", false)
            ->assertSee(e($manifest['changelog'][0]['summary']), false);
    }
});

it('tells an install on an older version which version is out, and what it changed', function () {
    $catalog = app(RecipeCatalog::class);
    $current = $catalog->sync($catalog->find('twitch-chat-overlay'));
    $user = User::factory()->create(['twitch_id' => (string) fake()->unique()->randomNumber(9)]);
    $instance = app(RecipeInstaller::class)->install($current, $user, 'twitch_chat_overlay');

    // An install from before version 2: its own recipe row, version 1.
    $old = $current->replicate();
    $old->version = 1;
    $old->save();
    RecipeInstance::whereKey($instance->id)->update(['recipe_id' => $old->id]);

    $this->actingAs($user)->get(route('products.manage', 'twitch-chat-overlay'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('product.version', 2)
            ->where('product.installed_version', 1)
            ->where('product.newer.0.version', 2)
            ->where('product.newer', fn ($newer) => count($newer) === 1));

    RecipeInstance::whereKey($instance->id)->update(['recipe_id' => $current->id]);

    $this->actingAs($user)->get(route('products.manage', 'twitch-chat-overlay'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('product.installed_version', 2)
            ->where('product.newer', []));
});

it('wears the Updated badge for four weeks after a later version ships, never for a first release', function () {
    $this->travelTo('2026-12-04 12:00:00');

    $updated = fn (int $version, string $date) => ProductController::recentlyUpdated(['changelog' => [['version' => $version, 'date' => $date, 'summary' => 'x']]]);

    expect($updated(2, '2026-12-01'))->toBeTrue()
        ->and($updated(2, '2026-11-06'))->toBeTrue()
        ->and($updated(2, '2026-11-05'))->toBeFalse()
        ->and($updated(1, '2026-12-01'))->toBeFalse()
        ->and(ProductController::recentlyUpdated([]))->toBeFalse();
});

it('puts the badge on the shelf card', function () {
    $this->get(route('products.index'))
        ->assertInertia(fn (Assert $page) => $page->has('products.0.updated'));
});

it('stores the list on the recipe row', function () {
    $catalog = app(RecipeCatalog::class);
    $recipe = $catalog->sync($catalog->find('twitch-chat-overlay'));

    expect(Recipe::find($recipe->id)->changelog[0]['version'])->toBe(2);
});
