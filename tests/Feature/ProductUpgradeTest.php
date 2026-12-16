<?php

use App\Events\TemplateUpdated;
use App\Models\EventTemplateMapping;
use App\Models\ExternalEventTemplateMapping;
use App\Models\ExternalIntegration;
use App\Models\OptionSet;
use App\Models\OverlayControl;
use App\Models\OverlayRevision;
use App\Models\OverlayTemplate;
use App\Models\ProductInstall;
use App\Models\ProductVersion;
use App\Models\Recipe;
use App\Models\RecipeInstance;
use App\Models\User;
use App\Services\Recipes\ProductUpgrade;
use App\Services\Recipes\RecipeCatalog;
use App\Services\Recipes\RecipeInstaller;
use App\Services\Revisions\OverlayRevisions;
use App\Services\Revisions\RevisionRestore;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Event;

uses(DatabaseTransactions::class);

/**
 * The upgrade of an UNEDITED overlay (docs/private/product-versioning.md,
 * section 5): rewritten in place, same row and slug so OBS keeps its link, a
 * snapshot first, the streamer's values carried where the new version still
 * has the control with the same type and still allows the value, and nothing
 * else touched. The fixture version 2 is the shipped document with a handful
 * of text edits, stored the way recipes:sync stores a real one.
 */
function upgradeUser(): User
{
    return User::factory()->create([
        'twitch_id' => (string) fake()->unique()->randomNumber(9),
        'twitch_data' => ['login' => 'upgrader'.fake()->unique()->randomNumber(5)],
    ]);
}

function upgradeInstall(string $slug, string $instanceSlug, ?User $user = null): RecipeInstance
{
    $catalog = app(RecipeCatalog::class);

    return app(RecipeInstaller::class)->install($catalog->sync($catalog->find($slug)), $user ?? upgradeUser(), $instanceSlug);
}

/**
 * Version 2 of an installed product: its manifest one version on with a
 * changelog entry, and every overlay document run through $edit.
 *
 * @param  callable(string): string|null  $edit
 */
function upgradeNextVersion(RecipeInstance $instance, ?callable $edit = null): Recipe
{
    $v1 = $instance->recipe;
    $manifest = $v1->manifest;
    $manifest['version'] = $v1->version + 1;
    $manifest['changelog'] = [
        ['version' => $manifest['version'], 'date' => '2026-12-01', 'summary' => 'Wind, and fewer shapes.'],
        ...$manifest['changelog'],
    ];

    $next = Recipe::create([
        'slug' => $v1->slug,
        'version' => $manifest['version'],
        'name' => $v1->name,
        'description' => $v1->description,
        'author_name' => $v1->author_name,
        'requires_integrations' => $v1->requires_integrations,
        'manifest' => $manifest,
        'is_first_party' => true,
    ]);

    foreach (ProductVersion::where('slug', $v1->slug)->where('version', $v1->version)->get() as $row) {
        $document = $edit ? $edit($row->document) : $row->document;
        // The html section, not the head (whose fence is html too).
        $document = preg_replace('/(^### `html`\n[\s\S]*?^```html\n<)([a-z]+)/m', '$1$2 data-v2', $document, 1);

        ProductVersion::create([
            'recipe_id' => $next->id,
            'slug' => $v1->slug,
            'version' => $next->version,
            'overlay_ref' => $row->overlay_ref,
            'file' => $row->file,
            'document' => $document,
            'source_hash' => hash('sha256', $document),
        ]);
    }

    return $next;
}

/**
 * Snow version 2: Fall speed becomes text, Square is no longer a shape, Flake
 * size tops out at 300, Gradient angle is gone and Wind is new.
 */
function snowVersion2(RecipeInstance $instance): Recipe
{
    return upgradeNextVersion($instance, function (string $document): string {
        $document = str_replace('| `[[[c:speed]]]` | number |', '| `[[[c:speed]]]` | text |', $document);
        $document = str_replace('{"value":"square","label":"Square","hint":"A crisp square, like pixel art."},', '', $document);
        $document = str_replace('min=25, max=400, step=5, reset_value=100', 'min=25, max=300, step=5, reset_value=100', $document);
        $document = preg_replace('/^\| `\[\[\[c:gradient_angle]]]`.*\n/m', '', $document);
        $document = preg_replace('/^- `c:gradient_angle`.*\n  - .*\n/m', '', $document);

        return str_replace(
            "| `[[[c:background_color]]]` | color | Background color | `#0b1626` | yes |\n",
            "| `[[[c:background_color]]]` | color | Background color | `#0b1626` | yes |\n| `[[[c:wind]]]` | number | Wind | `5` | no |\n",
            $document,
        );
    });
}

function snowOverlayOf(RecipeInstance $instance): OverlayTemplate
{
    return OverlayTemplate::findOrFail($instance->fresh()->primitive_map['overlays']['snow']);
}

function upgradeSet(OverlayTemplate $template, string $key, string $value): void
{
    OverlayControl::where('overlay_template_id', $template->id)->where('key', $key)->update(['value' => $value]);
}

function upgradeValue(OverlayTemplate $template, string $key): ?string
{
    return OverlayControl::where('overlay_template_id', $template->id)->where('key', $key)->value('value');
}

/** A snow install with the streamer's own look: four values, one per rule. */
function styledSnowInstall(): RecipeInstance
{
    $instance = upgradeInstall('snow-overlay', 'snow_overlay');
    $template = snowOverlayOf($instance);

    upgradeSet($template, 'opacity', '50');
    upgradeSet($template, 'flake_count', '2000');
    upgradeSet($template, 'flake_color', '#aaccff');
    upgradeSet($template, 'speed', '150');
    upgradeSet($template, 'shape', 'square');
    upgradeSet($template, 'flake_size', '350');
    upgradeSet($template, 'gradient_angle', '90');

    return $instance->fresh();
}

// ---------------------------------------------------------------------------
// The fixture is what the test thinks it is
// ---------------------------------------------------------------------------

it('builds a version 2 whose control list differs in exactly the planned ways', function () {
    $instance = upgradeInstall('snow-overlay', 'snow_overlay');
    $v2 = snowVersion2($instance);

    $shipped = collect(RecipeInstaller::overlayFromDocument(
        ProductVersion::where('slug', 'snow-overlay')->where('version', 2)->value('document'),
        [],
    )['controls'])->keyBy('key');

    expect($v2->version)->toBe(2)
        ->and($shipped->keys()->sort()->values()->all())->toBe(collect(['shape', 'flake_size', 'flake_color', 'flake_color_2', 'opacity', 'flake_count', 'speed', 'background', 'background_color', 'wind'])->sort()->values()->all())
        ->and($shipped['speed']['type'])->toBe('text')
        ->and(collect($shipped['shape']['config']['choices'])->pluck('value')->all())->toBe(['round', 'snowflake'])
        ->and((int) $shipped['flake_size']['config']['max'])->toBe(300);
});

// ---------------------------------------------------------------------------
// In place, with the streamer's style
// ---------------------------------------------------------------------------

it('rewrites the overlay in place, so OBS keeps the same link', function () {
    $instance = styledSnowInstall();
    $before = snowOverlayOf($instance);

    app(ProductUpgrade::class)->upgrade($instance, snowVersion2($instance));

    $after = snowOverlayOf($instance);
    expect($after->id)->toBe($before->id)
        ->and($after->slug)->toBe($before->slug)
        ->and($after->html)->toContain('data-v2')
        ->and($before->html)->not->toContain('data-v2')
        ->and(OverlayTemplate::where('owner_id', $before->owner_id)->count())->toBe(1);
});

it('carries a value whose control is still there, with the same type, and still allows it', function () {
    $instance = styledSnowInstall();

    app(ProductUpgrade::class)->upgrade($instance, snowVersion2($instance));

    $template = snowOverlayOf($instance);
    expect(upgradeValue($template, 'opacity'))->toBe('50')
        ->and(upgradeValue($template, 'flake_count'))->toBe('2000')
        ->and(upgradeValue($template, 'flake_color'))->toBe('#aaccff');
});

it('falls back to the new default when the type changed, the value is no longer allowed, or the control is gone', function () {
    $instance = styledSnowInstall();

    app(ProductUpgrade::class)->upgrade($instance, snowVersion2($instance));

    $template = snowOverlayOf($instance);
    $speed = OverlayControl::where('overlay_template_id', $template->id)->where('key', 'speed')->sole();

    expect($speed->type)->toBe('text')
        ->and($speed->value)->toBe('100')
        ->and(upgradeValue($template, 'shape'))->toBe('round')
        ->and(upgradeValue($template, 'flake_size'))->toBe('100')
        ->and(OverlayControl::where('overlay_template_id', $template->id)->where('key', 'gradient_angle')->exists())->toBeFalse()
        ->and(upgradeValue($template, 'wind'))->toBe('5');
});

it('takes the new definition of a carried control', function () {
    $instance = styledSnowInstall();

    app(ProductUpgrade::class)->upgrade($instance, snowVersion2($instance));

    $size = OverlayControl::where('overlay_template_id', snowOverlayOf($instance)->id)->where('key', 'flake_size')->sole();
    expect((int) $size->config['max'])->toBe(300);
});

it('tells the confirm dialog what carries and what resets, and why, writing nothing', function () {
    $instance = styledSnowInstall();
    $v2 = snowVersion2($instance);
    $revisions = OverlayRevision::count();

    $plan = app(ProductUpgrade::class)->plan($instance, $v2);

    $reasons = collect($plan['overlays'][0]['reset'])->pluck('reason', 'label')->all();
    expect($plan['from'])->toBe(1)
        ->and($plan['to'])->toBe(2)
        ->and($plan['entry']['summary'])->toBe('Wind, and fewer shapes.')
        ->and($plan['overlays'][0]['edited'])->toBeFalse()
        ->and($plan['overlays'][0]['carried'])->toContain('Opacity', 'Amount of snow')
        ->and($reasons)->toBe([
            'Flake shape' => ProductUpgrade::REASON_NOT_ALLOWED,
            'Flake size' => ProductUpgrade::REASON_NOT_ALLOWED,
            'Fall speed' => ProductUpgrade::REASON_TYPE_CHANGED,
            'Gradient angle' => ProductUpgrade::REASON_REMOVED,
        ])
        ->and(OverlayRevision::count())->toBe($revisions)
        ->and($instance->fresh()->recipe->version)->toBe(1);
});

// ---------------------------------------------------------------------------
// History and the install
// ---------------------------------------------------------------------------

it('keeps a snapshot first and records the upgrade as Overlabels, unedited', function () {
    $instance = styledSnowInstall();
    $v2 = snowVersion2($instance);

    app(ProductUpgrade::class)->upgrade($instance, $v2);

    [$upgrade, $snapshot] = snowOverlayOf($instance)->revisions()->latest('id')->take(2)->get()->all();
    $v1Document = ProductVersion::where('slug', 'snow-overlay')->where('version', 1)->value('id');
    $v2Document = ProductVersion::where('slug', 'snow-overlay')->where('version', 2)->value('id');

    expect($snapshot->author)->toBe('snapshot')
        ->and($snapshot->note)->toBe('Before the upgrade to version 2')
        ->and($snapshot->product_version_id)->toBe($v1Document)
        ->and(collect($snapshot->controls)->firstWhere('key', 'speed')['value'])->toBe('150')
        ->and($upgrade->author)->toBe('upgrade')
        ->and($upgrade->note)->toBe('Overlabels update: version 2')
        ->and($upgrade->edited)->toBeFalse()
        ->and($upgrade->product_version_id)->toBe($v2Document);
});

it('points the install at the new version and leaves its ingredient answers alone', function () {
    $instance = styledSnowInstall();
    $instance->ingredients = ['greeting' => 'hello'];
    $instance->save();
    $v2 = snowVersion2($instance);

    app(ProductUpgrade::class)->upgrade($instance, $v2);

    expect($instance->fresh()->recipe_id)->toBe($v2->id)
        ->and($instance->fresh()->ingredients)->toBe(['greeting' => 'hello']);
});

it('goes back to version 1 by restoring the revision from before the upgrade', function () {
    $instance = styledSnowInstall();
    $v1 = $instance->recipe;
    app(ProductUpgrade::class)->upgrade($instance, snowVersion2($instance));
    $template = snowOverlayOf($instance);
    $before = OverlayRevision::where('overlay_template_id', $template->id)->where('author', 'snapshot')->sole();

    app(RevisionRestore::class)->restore($template, $before, null);

    $template->refresh();
    expect($instance->fresh()->recipe_id)->toBe($v1->id)
        ->and($template->html)->not->toContain('data-v2')
        ->and(upgradeValue($template, 'speed'))->toBe('150')
        ->and(upgradeValue($template, 'gradient_angle'))->toBe('90')
        ->and(OverlayControl::where('overlay_template_id', $template->id)->where('key', 'wind')->exists())->toBeFalse()
        ->and(ProductUpgrade::isEdited($template))->toBeFalse();
});

it('goes back even for an overlay that had no history before the upgrade', function () {
    $instance = styledSnowInstall();
    $v1 = $instance->recipe;
    $template = snowOverlayOf($instance);
    OverlayRevision::where('overlay_template_id', $template->id)->delete();
    app(ProductUpgrade::class)->upgrade($instance, snowVersion2($instance));
    $before = OverlayRevision::where('overlay_template_id', $template->id)->where('author', 'snapshot')->sole();

    app(RevisionRestore::class)->restore($template, $before, null);

    expect($before->product_version_id)->toBe(ProductVersion::where('slug', 'snow-overlay')->where('version', 1)->value('id'))
        ->and($instance->fresh()->recipe_id)->toBe($v1->id);
});

// ---------------------------------------------------------------------------
// An edited overlay: left alone, the new version installed next to it
// ---------------------------------------------------------------------------

/** The streamer edits the code: from now on the overlay is theirs. */
function upgradeEdit(OverlayTemplate $template): void
{
    $template->update(['css' => $template->css.' .mine { color: red; }']);
    app(OverlayRevisions::class)->flush();
}

/** Everything about an overlay an upgrade could touch, but the name. */
function upgradeFingerprint(OverlayTemplate $template): array
{
    $template->refresh();

    return [
        'slug' => $template->slug,
        'source' => $template->only(['head', 'html', 'css', 'tts_message', 'chat_message']),
        'controls' => OverlayControl::where('overlay_template_id', $template->id)->orderBy('key')->get(['key', 'type', 'value', 'config', 'label'])->toArray(),
    ];
}

it('leaves an edited overlay exactly as it is, and installs the new version next to it, clean', function () {
    $instance = styledSnowInstall();
    $old = snowOverlayOf($instance);
    upgradeEdit($old);
    $before = upgradeFingerprint($old);
    $name = $old->name;
    $v2 = snowVersion2($instance);

    app(ProductUpgrade::class)->upgrade($instance, $v2);

    $new = snowOverlayOf($instance);
    expect($new->id)->not->toBe($old->id)
        ->and(upgradeFingerprint($old))->toBe($before)
        ->and($old->fresh()->name)->toBe(ProductUpgrade::editedName($name, 1))
        ->and($new->html)->toContain('data-v2')
        ->and($new->name)->toBe($name)
        // Clean: the defaults, nothing of the streamer's carried over.
        ->and(upgradeValue($new, 'opacity'))->toBe('100')
        ->and(upgradeValue($new, 'flake_count'))->toBe('250')
        ->and(upgradeValue($new, 'wind'))->toBe('5')
        ->and($instance->fresh()->recipe_id)->toBe($v2->id)
        ->and(ProductUpgrade::isEdited($new))->toBeFalse()
        ->and($new->revisions()->pluck('author')->all())->toBe(['upgrade'])
        ->and(RecipeInstance::where('user_id', $instance->user_id)->count())->toBe(1)
        ->and(ProductInstall::where('recipe_instance_id', $instance->id)->sole()->static_overlay_ids)->toBe([$old->id, $new->id]);
});

it('says so in the plan, with both names', function () {
    $instance = styledSnowInstall();
    $old = snowOverlayOf($instance);
    upgradeEdit($old);

    $overlay = app(ProductUpgrade::class)->plan($instance, snowVersion2($instance))['overlays'][0];

    expect($overlay['edited'])->toBeTrue()
        ->and($overlay['kept_as'])->toBe(ProductUpgrade::editedName($old->name, 1))
        ->and($overlay['new_name'])->toBe($old->name)
        ->and($overlay['carried'])->toBe([])
        ->and($overlay['reset'])->toBe([]);
});

it('never takes the edited overlay on uninstall', function () {
    $instance = styledSnowInstall();
    $old = snowOverlayOf($instance);
    upgradeEdit($old);
    app(ProductUpgrade::class)->upgrade($instance, snowVersion2($instance));
    $new = snowOverlayOf($instance);

    app(RecipeInstaller::class)->uninstall($instance->fresh());

    expect(OverlayTemplate::find($old->id))->not->toBeNull()
        ->and(OverlayTemplate::find($new->id))->toBeNull();
});

it('keeps an edited alert firing on its event, and leaves the new one unassigned', function () {
    $user = upgradeUser();
    $instance = upgradeInstall('ko-fi-alerts', 'ko_fi_alerts', $user);
    $old = OverlayTemplate::findOrFail($instance->primitive_map['overlays']['tip_alert']);
    upgradeEdit($old);

    app(ProductUpgrade::class)->upgrade($instance, upgradeNextVersion($instance));

    $new = OverlayTemplate::findOrFail($instance->fresh()->primitive_map['overlays']['tip_alert']);
    $mapping = ExternalEventTemplateMapping::where('user_id', $user->id)->where('service', 'kofi')->where('event_type', 'donation')->sole();

    expect($new->id)->not->toBe($old->id)
        ->and($new->html)->toContain('data-v2')
        ->and($mapping->overlay_template_id)->toBe($old->id)
        ->and(ExternalEventTemplateMapping::where('overlay_template_id', $new->id)->exists())->toBeFalse()
        // Out of the ledger, so an uninstall takes neither the alert nor what fires it.
        ->and($instance->fresh()->primitive_map['alert_triggers']['external'] ?? [])->toBe([]);

    app(RecipeInstaller::class)->uninstall($instance->fresh());

    expect(OverlayTemplate::find($old->id))->not->toBeNull()
        ->and($mapping->fresh())->not->toBeNull();
});

it('installs an overlay a version adds', function () {
    $instance = styledSnowInstall();
    $v2 = snowVersion2($instance);
    $manifest = $v2->manifest;
    $manifest['installs']['overlays'][] = ['ref' => 'extra', 'file' => 'snow.md'];
    $v2->update(['manifest' => $manifest]);
    $row = ProductVersion::where('slug', 'snow-overlay')->where('version', 2)->sole();
    ProductVersion::create([...$row->only(['recipe_id', 'slug', 'version', 'file', 'document', 'source_hash']), 'overlay_ref' => 'extra']);

    $plan = app(ProductUpgrade::class)->plan($instance, $v2);
    app(ProductUpgrade::class)->upgrade($instance, $v2);

    $map = $instance->fresh()->primitive_map['overlays'];
    expect(collect($plan['overlays'])->firstWhere('ref', 'extra')['added'])->toBeTrue()
        ->and(array_keys($map))->toBe(['snow', 'extra'])
        ->and(OverlayTemplate::find($map['extra'])->html)->toContain('data-v2')
        ->and(upgradeValue(OverlayTemplate::find($map['snow']), 'opacity'))->toBe('50');
});

// ---------------------------------------------------------------------------
// Several overlays: decided per overlay, and "Back to version N"
// ---------------------------------------------------------------------------

/**
 * A product with two overlays, both the snow document (refs `snow` and
 * `second`), at version 40 so it collides with nothing a sync writes.
 */
function twoOverlayInstall(bool $styled = true): RecipeInstance
{
    $catalog = app(RecipeCatalog::class);
    $manifest = $catalog->find('snow-overlay');
    $manifest['version'] = 40;
    $manifest['changelog'] = [['version' => 40, 'date' => '2026-01-01', 'summary' => 'Two overlays.']];
    $manifest['installs']['overlays'] = [['ref' => 'snow', 'file' => 'snow.md'], ['ref' => 'second', 'file' => 'snow.md']];

    $recipe = Recipe::create([
        'slug' => 'snow-overlay',
        'version' => 40,
        'name' => $manifest['name'],
        'description' => $manifest['description'],
        'author_name' => $manifest['author']['name'],
        'requires_integrations' => [],
        'manifest' => $manifest,
        'is_first_party' => true,
    ]);
    $document = file_get_contents(RecipeInstaller::directoryFor('snow-overlay').DIRECTORY_SEPARATOR.'snow.md');
    foreach (['snow', 'second'] as $ref) {
        ProductVersion::create(['recipe_id' => $recipe->id, 'slug' => 'snow-overlay', 'version' => 40, 'overlay_ref' => $ref, 'file' => 'snow.md', 'document' => $document, 'source_hash' => hash('sha256', $document)]);
    }

    $instance = app(RecipeInstaller::class)->install($recipe, upgradeUser(), 'snow_overlay');
    foreach ($styled ? $instance->primitive_map['overlays'] : [] as $id) {
        upgradeSet(OverlayTemplate::find($id), 'opacity', '60');
    }

    return $instance;
}

function overlayOfRef(RecipeInstance $instance, string $ref): OverlayTemplate
{
    return OverlayTemplate::findOrFail($instance->fresh()->primitive_map['overlays'][$ref]);
}

it('decides per overlay: the unedited one in place, the edited one next to it', function () {
    $instance = twoOverlayInstall();
    $snow = overlayOfRef($instance, 'snow');
    $second = overlayOfRef($instance, 'second');
    upgradeEdit($second);

    app(ProductUpgrade::class)->upgrade($instance, upgradeNextVersion($instance));

    expect(overlayOfRef($instance, 'snow')->id)->toBe($snow->id)
        ->and(overlayOfRef($instance, 'snow')->html)->toContain('data-v2')
        ->and(upgradeValue($snow, 'opacity'))->toBe('60')
        ->and(overlayOfRef($instance, 'second')->id)->not->toBe($second->id)
        ->and($second->fresh()->html)->not->toContain('data-v2')
        ->and($second->fresh()->name)->toBe(ProductUpgrade::editedName($second->name, 40))
        ->and($instance->fresh()->recipe->version)->toBe(41)
        // The edited path leaves no state of the new overlay to go back to.
        ->and(app(ProductUpgrade::class)->backPlan($instance->fresh()))->toBeNull();
});

it('goes back to version N, every overlay together, and points the install back', function () {
    $instance = twoOverlayInstall();
    $v40 = $instance->recipe;
    app(ProductUpgrade::class)->upgrade($instance, upgradeNextVersion($instance));
    $instance->refresh();

    expect(app(ProductUpgrade::class)->backPlan($instance)['to'])->toBe(40);

    app(ProductUpgrade::class)->back($instance);

    expect($instance->fresh()->recipe_id)->toBe($v40->id)
        ->and(overlayOfRef($instance, 'snow')->html)->not->toContain('data-v2')
        ->and(overlayOfRef($instance, 'second')->html)->not->toContain('data-v2')
        ->and(upgradeValue(overlayOfRef($instance, 'second'), 'opacity'))->toBe('60')
        ->and(app(ProductUpgrade::class)->backPlan($instance->fresh()))->toBeNull();
});

it('keeps a snapshot to go back to even when nothing changed since the install', function () {
    // Identical to the install revision, which is exactly the state worth
    // going back to: the snapshot must not be skipped as a duplicate.
    $instance = upgradeInstall('snow-overlay', 'snow_overlay');
    app(ProductUpgrade::class)->upgrade($instance, snowVersion2($instance));

    expect(snowOverlayOf($instance)->revisions()->where('author', 'snapshot')->where('note', ProductUpgrade::snapshotNote(2))->exists())->toBeTrue();
});

it('offers Back for a two-overlay product nobody restyled', function () {
    $instance = twoOverlayInstall(styled: false);
    app(ProductUpgrade::class)->upgrade($instance, upgradeNextVersion($instance));

    expect(app(ProductUpgrade::class)->backPlan($instance->fresh())['to'] ?? null)->toBe(40);
});

it('offers no Back for a one-overlay product: its history is the way back', function () {
    $instance = styledSnowInstall();
    app(ProductUpgrade::class)->upgrade($instance, snowVersion2($instance));

    expect(app(ProductUpgrade::class)->backPlan($instance->fresh()))->toBeNull();
});

it('goes back from the product page', function () {
    $instance = twoOverlayInstall();
    $v40 = $instance->recipe;
    app(ProductUpgrade::class)->upgrade($instance, upgradeNextVersion($instance));

    $this->actingAs($instance->user)
        ->get(route('products.manage', 'snow-overlay'))
        ->assertInertia(fn ($page) => $page->where('back.to', 40));

    $this->actingAs($instance->user)
        ->post(route('products.back', 'snow-overlay'))
        ->assertRedirect(route('products.manage', 'snow-overlay'))
        ->assertSessionHas('success', fn (string $message) => str_ends_with($message, ' is back to version 40.'));

    expect($instance->fresh()->recipe_id)->toBe($v40->id);
});

// ---------------------------------------------------------------------------
// What it refuses
// ---------------------------------------------------------------------------

it('does not count Designer values as an edit', function () {
    $instance = styledSnowInstall();
    app(OverlayRevisions::class)->flush();

    expect(ProductUpgrade::isEdited(snowOverlayOf($instance)))->toBeFalse();
});

it('refuses another product, or a version that is not newer', function () {
    $instance = styledSnowInstall();
    $other = upgradeInstall('chat-tower', 'chat_tower');

    expect(fn () => app(ProductUpgrade::class)->upgrade($instance, $instance->recipe))->toThrow(RuntimeException::class)
        ->and(fn () => app(ProductUpgrade::class)->upgrade($instance, $other->recipe))->toThrow(RuntimeException::class);
});

// ---------------------------------------------------------------------------
// What it never touches
// ---------------------------------------------------------------------------

it('leaves Lists, integration settings and live data alone', function () {
    $user = upgradeUser();
    $instance = upgradeInstall('chat-tower', 'chat_tower', $user);
    $template = OverlayTemplate::findOrFail($instance->primitive_map['overlays'][array_key_first($instance->primitive_map['overlays'])]);

    $integration = ExternalIntegration::where('user_id', $user->id)->where('service', 'tower')->sole();
    $integration->settings = [...($integration->settings ?? []), 'cooldown_seconds' => 9];
    $integration->save();
    $list = OptionSet::where('user_id', $user->id)->sole();
    $listBefore = $list->only(['slug', 'options']);
    OverlayControl::where('user_id', $user->id)->where('source', 'tower')->update(['value' => '7']);
    $live = OverlayControl::where('user_id', $user->id)->where('source', 'tower')->pluck('value', 'key')->all();

    app(ProductUpgrade::class)->upgrade($instance, upgradeNextVersion($instance));

    expect($template->fresh()->html)->toContain('data-v2')
        ->and($integration->fresh()->settings['cooldown_seconds'])->toBe(9)
        ->and($list->fresh()->only(['slug', 'options']))->toBe($listBefore)
        ->and(OverlayControl::where('user_id', $user->id)->where('source', 'tower')->pluck('value', 'key')->all())->toBe($live);
});

it('keeps a counter of its own with its value, and never deletes one the new version dropped', function () {
    $template = OverlayTemplate::factory()->create(['owner_id' => upgradeUser()->id]);
    $hits = OverlayControl::factory()->create(['overlay_template_id' => $template->id, 'user_id' => $template->owner_id, 'key' => 'hits', 'label' => 'Hits', 'type' => 'counter', 'value' => '42', 'source' => null, 'source_managed' => false]);
    $old = OverlayControl::factory()->create(['overlay_template_id' => $template->id, 'user_id' => $template->owner_id, 'key' => 'old', 'label' => 'Old', 'type' => 'counter', 'value' => '9', 'source' => null, 'source_managed' => false]);

    $diff = collect(ProductUpgrade::controlDiff(
        ['hits' => $hits, 'old' => $old],
        [['key' => 'hits', 'label' => 'Hits', 'type' => 'counter', 'value' => '0', 'config' => ['max' => 10]]],
    ))->keyBy('label');

    expect($diff['Hits']['action'])->toBe('carry')
        ->and($diff['Old']['action'])->toBe('keep_live_unused')
        ->and($diff['Old']['reason'])->toBeNull();
});

it('never carries an expression: that is the recipe\'s logic, not a setting', function () {
    $template = OverlayTemplate::factory()->create(['owner_id' => upgradeUser()->id]);
    $sum = OverlayControl::factory()->create(['overlay_template_id' => $template->id, 'user_id' => $template->owner_id, 'key' => 'sum', 'type' => 'expression', 'value' => 'c:a + 1', 'source' => null, 'source_managed' => false]);

    $diff = ProductUpgrade::controlDiff(['sum' => $sum], [['key' => 'sum', 'label' => 'Sum', 'type' => 'expression', 'value' => 'c:a + 2']]);

    expect($diff[0]['action'])->toBe('default')
        ->and($diff[0]['reason'])->toBeNull();
});

it('leaves the alert trigger mappings pointing at the same alert', function () {
    $user = upgradeUser();
    $instance = upgradeInstall('ko-fi-alerts', 'ko_fi_alerts', $user);
    $alertId = (int) $instance->primitive_map['overlays']['tip_alert'];
    $mappings = ExternalEventTemplateMapping::where('user_id', $user->id)->pluck('overlay_template_id')->all();
    $twitchMappings = EventTemplateMapping::where('user_id', $user->id)->count();

    app(ProductUpgrade::class)->upgrade($instance, upgradeNextVersion($instance));

    expect($mappings)->toContain($alertId)
        ->and(ExternalEventTemplateMapping::where('user_id', $user->id)->pluck('overlay_template_id')->all())->toBe($mappings)
        ->and(EventTemplateMapping::where('user_id', $user->id)->count())->toBe($twitchMappings)
        ->and(OverlayTemplate::find($alertId)->html)->toContain('data-v2');
});

// ---------------------------------------------------------------------------
// The page
// ---------------------------------------------------------------------------

it('offers the update on the product page, with the plan', function () {
    $instance = styledSnowInstall();
    snowVersion2($instance);

    $this->actingAs($instance->user)
        ->get(route('products.manage', 'snow-overlay'))
        ->assertInertia(fn ($page) => $page
            ->where('product.version', 2)
            ->where('product.installed_version', 1)
            ->where('upgrade.to', 2)
            ->where('upgrade.overlays.0.edited', false));
});

it('offers nothing when the install is on the newest version', function () {
    $instance = styledSnowInstall();

    $this->actingAs($instance->user)
        ->get(route('products.manage', 'snow-overlay'))
        ->assertInertia(fn ($page) => $page->where('upgrade', null));
});

it('updates from the product page and tells open overlays to reload', function () {
    Event::fake([TemplateUpdated::class]);
    $instance = styledSnowInstall();
    $v2 = snowVersion2($instance);

    $this->actingAs($instance->user)
        ->post(route('products.upgrade', 'snow-overlay'))
        ->assertRedirect(route('products.manage', 'snow-overlay'))
        ->assertSessionHas('success', fn (string $message) => str_ends_with($message, ' is updated to version 2.'));

    expect($instance->fresh()->recipe_id)->toBe($v2->id);
    Event::assertDispatched(TemplateUpdated::class);
});

it('says why when the page cannot update, and the page itself still works', function () {
    $instance = styledSnowInstall();
    // A version whose documents were never stored.
    snowVersion2($instance);
    ProductVersion::where('slug', 'snow-overlay')->where('version', 2)->delete();

    $this->actingAs($instance->user)
        ->get(route('products.manage', 'snow-overlay'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('upgrade', null));

    $this->actingAs($instance->user)
        ->post(route('products.upgrade', 'snow-overlay'))
        ->assertRedirect(route('products.manage', 'snow-overlay'))
        ->assertSessionHasErrors('upgrade');

    expect($instance->fresh()->recipe->version)->toBe(1);
});
