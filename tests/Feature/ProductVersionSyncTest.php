<?php

use App\Models\ProductVersion;
use App\Models\Recipe;
use App\Services\Recipes\RecipeCatalog;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;

uses(DatabaseTransactions::class);

/**
 * product_versions remembers the overlay documents of every shipped product
 * version, because only the latest lives on disk. The catalogue sync writes
 * it, follows an Overlabels update (same version, changed document) instead
 * of refusing it, and keeps the rows of older versions when a version is
 * bumped. See docs/private/product-versioning.md, section 4.1.
 */
function towerManifest(): array
{
    return app(RecipeCatalog::class)->find('chat-tower');
}

it('stores every overlay document of every product on the first sync', function () {
    $catalog = app(RecipeCatalog::class);
    $catalog->syncAll();

    foreach ($catalog->all() as $slug => $manifest) {
        foreach ($manifest['installs']['overlays'] ?? [] as $overlay) {
            $row = ProductVersion::where('slug', $slug)
                ->where('version', $manifest['version'])
                ->where('overlay_ref', $overlay['ref'])
                ->first();

            $onDisk = file_get_contents(base_path("resources/recipes/{$slug}/".basename($overlay['file'])));

            expect($row)->not->toBeNull("{$slug} / {$overlay['ref']} has no row")
                ->and($row->document)->toBe($onDisk)
                ->and($row->source_hash)->toBe(hash('sha256', $onDisk))
                ->and($row->recipe->slug)->toBe($slug);
        }
    }
});

it('writes nothing on a second sync when nothing changed', function () {
    $catalog = app(RecipeCatalog::class);
    $catalog->syncAll();

    $report = $catalog->syncAll();

    expect(collect($report)->sum('documents'))->toBe(0)
        ->and(collect($report)->where('new', true))->toBeEmpty();
});

it('follows an Overlabels update: a changed document of the same version is rewritten', function () {
    $catalog = app(RecipeCatalog::class);
    $catalog->sync(towerManifest());

    // What the row would hold if the shipped document had been different
    // before today's deploy: the next sync must put today's back.
    ProductVersion::where('slug', 'chat-tower')->update(['document' => 'old', 'source_hash' => str_repeat('0', 64)]);

    $catalog->sync(towerManifest());

    $row = ProductVersion::where('slug', 'chat-tower')->sole();
    expect($row->document)->not->toBe('old')
        ->and($row->source_hash)->toBe(hash('sha256', $row->document));
});

it('keeps the old version when a version is bumped, and reports the new one', function () {
    $catalog = app(RecipeCatalog::class);
    $catalog->sync(towerManifest());

    $bumped = towerManifest();
    $bumped['version'] = towerManifest()['version'] + 1;

    $first = $catalog->sync($bumped);
    $again = $catalog->sync($bumped);

    expect(ProductVersion::where('slug', 'chat-tower')->pluck('version')->sort()->values()->all())
        ->toBe([1, 2])
        ->and(Recipe::where('slug', 'chat-tower')->count())->toBe(2)
        ->and($first->wasRecentlyCreated)->toBeTrue()
        ->and($again->wasRecentlyCreated)->toBeFalse();
});

it('drops the row of an overlay the manifest no longer names', function () {
    $catalog = app(RecipeCatalog::class);
    $catalog->sync(towerManifest());

    $without = towerManifest();
    $without['installs']['overlays'] = [];
    $catalog->sync($without);

    expect(ProductVersion::where('slug', 'chat-tower')->count())->toBe(0);
});

it('runs from the command the deploy calls', function () {
    expect(Artisan::call('recipes:sync'))->toBe(0)
        ->and(ProductVersion::count())->toBeGreaterThan(0)
        ->and(Artisan::output())->toContain('recipes synced:');
});
