<?php

use App\Models\OverlayControl;
use App\Models\OverlayRevision;
use App\Models\OverlayTemplate;
use App\Models\ProductVersion;
use App\Models\RecipeInstance;
use App\Models\User;
use App\Services\Recipes\RecipeCatalog;
use App\Services\Recipes\RecipeInstaller;
use App\Services\Revisions\OverlayRevisions;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;

uses(DatabaseTransactions::class);

/**
 * Overlays made before overlay_revisions existed get their first revision
 * from the backfill. Their history cannot be recovered, so `edited` is
 * decided here, and only here, by comparing the overlay with what its version
 * ships today filled with that install's own ingredient answers.
 */
function revisionBackfillUser(): User
{
    return User::factory()->create([
        'twitch_id' => (string) fake()->unique()->randomNumber(9),
        'twitch_data' => ['login' => 'backfill'.fake()->unique()->randomNumber(5)],
    ]);
}

/** A Chat Tower install as it would look before history existed: no revisions. */
function towerInstallWithoutHistory(): array
{
    $catalog = app(RecipeCatalog::class);
    $instance = app(RecipeInstaller::class)->install($catalog->sync($catalog->find('chat-tower')), revisionBackfillUser(), 'chat_tower');
    app(OverlayRevisions::class)->flush();

    $template = OverlayTemplate::find(array_values($instance->primitive_map['overlays'])[0]);
    OverlayRevision::query()->delete();

    return [$instance, $template];
}

function revisionBackfillOf(OverlayTemplate $template): ?OverlayRevision
{
    return OverlayRevision::where('overlay_template_id', $template->id)->where('author', 'backfill')->first();
}

it('backfills an untouched product install as not edited, based on its version', function () {
    [, $template] = towerInstallWithoutHistory();

    Artisan::call('revisions:backfill');

    $revision = revisionBackfillOf($template);
    expect($revision)->not->toBeNull()
        ->and($revision->edited)->toBeFalse()
        ->and($revision->productVersion->slug)->toBe('chat-tower');
});

it('backfills a hand-edited product install as edited', function () {
    [, $template] = towerInstallWithoutHistory();
    $template->update(['css' => $template->css."\n.mine { color: red; }"]);
    OverlayRevision::query()->delete();

    Artisan::call('revisions:backfill');

    expect(revisionBackfillOf($template)->edited)->toBeTrue();
});

it('backfills a product install with a control the streamer added as edited', function () {
    [, $template] = towerInstallWithoutHistory();
    OverlayControl::createForTemplate($template, $template->owner, ['key' => 'my_own', 'type' => 'text', 'value' => 'x']);
    OverlayRevision::query()->delete();

    Artisan::call('revisions:backfill');

    expect(revisionBackfillOf($template)->edited)->toBeTrue();
});

/**
 * The cold review's catch: the installer writes ingredient answers into the
 * overlay text, so an untouched install never equals the raw shipped
 * document. Simulated here by putting a placeholder into the stored document
 * where the install has its answer.
 */
it('compares with the shipped document filled with the install\'s own answers', function () {
    [$instance, $template] = towerInstallWithoutHistory();

    $piece = substr($template->html, 0, 24);
    $row = ProductVersion::where('slug', 'chat-tower')->sole();
    $row->update(['document' => preg_replace('/'.preg_quote($piece, '/').'/', '{{opening}}', $row->document, 1)]);

    RecipeInstance::whereKey($instance->id)->update(['ingredients' => json_encode(['opening' => $piece])]);
    // recipes:sync would put the real document back; keep this one.
    $this->mock(RecipeCatalog::class, fn ($mock) => $mock->shouldReceive('syncAll')->andReturn([]));

    Artisan::call('revisions:backfill');
    expect(revisionBackfillOf($template)->edited)->toBeFalse();

    OverlayRevision::query()->delete();
    RecipeInstance::whereKey($instance->id)->update(['ingredients' => json_encode([])]);

    Artisan::call('revisions:backfill');
    expect(revisionBackfillOf($template)->edited)->toBeTrue();
});

it('backfills an overlay that is not a product as not edited, with no version', function () {
    $template = OverlayTemplate::factory()->create(['owner_id' => revisionBackfillUser()->id]);
    app(OverlayRevisions::class)->flush();
    OverlayRevision::query()->delete();

    Artisan::call('revisions:backfill');

    expect(revisionBackfillOf($template))
        ->edited->toBeFalse()
        ->product_version_id->toBeNull();
});

it('never touches an overlay that already has a history, so a second run writes nothing', function () {
    [, $template] = towerInstallWithoutHistory();

    Artisan::call('revisions:backfill');
    $count = OverlayRevision::count();
    Artisan::call('revisions:backfill');

    expect(OverlayRevision::count())->toBe($count)
        ->and(OverlayRevision::where('overlay_template_id', $template->id)->count())->toBe(1);
});
