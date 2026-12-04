<?php

use App\Jobs\AnnounceProductVersion;
use App\Models\AdminAuditLog;
use App\Models\OverlayAccessLog;
use App\Models\OverlayAccessToken;
use App\Models\OverlayTemplate;
use App\Models\ProductInstall;
use App\Models\Recipe;
use App\Models\RecipeInstance;
use App\Models\Update;
use App\Models\User;
use App\Notifications\NotificationKinds;
use App\Notifications\NotificationRouting;
use App\Services\Recipes\RecipeCatalog;
use App\Support\ProductDesigner;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Str;

uses(DatabaseTransactions::class);

/**
 * The senders (Part N, N6): a new product version told to the streamers who
 * have it installed and use it, announcements from the admin, and /updates
 * posts as News. Every one follows the recipient's own grid.
 */
const SENDERS_PRODUCT = 'test-gizmo';

function sendersRecipe(int $version, array $changelog): Recipe
{
    return Recipe::create([
        'slug' => SENDERS_PRODUCT,
        'version' => $version,
        'name' => 'Test Gizmo',
        'description' => 'A product for tests.',
        'author_name' => 'Overlabels',
        'changelog' => $changelog,
        'manifest' => ['slug' => SENDERS_PRODUCT],
        'is_first_party' => true,
    ]);
}

/**
 * An account with the product installed, its own static overlay, and a real
 * link (or the Designer's preview link) that loaded it $loadedDaysAgo days ago.
 */
function sendersInstall(?int $loadedDaysAgo, array $options = []): User
{
    $user = User::factory()->create();
    $recipe = Recipe::where('slug', SENDERS_PRODUCT)->orderBy('version')->firstOrFail();
    $overlay = OverlayTemplate::factory()->create(['owner_id' => $user->id, 'type' => 'static']);
    $instance = RecipeInstance::create(['recipe_id' => $recipe->id, 'user_id' => $user->id, 'instance_slug' => 'gizmo_'.$user->id]);

    ProductInstall::create([
        'user_id' => $user->id,
        'product_slug' => $options['product'] ?? SENDERS_PRODUCT,
        'recipe_instance_id' => ($options['uninstalled'] ?? false) ? null : $instance->id,
        'static_overlay_ids' => ($options['alerts_only'] ?? false) ? [] : [$overlay->id],
        'installed_at' => now()->subDays(120),
    ]);

    if ($loadedDaysAgo !== null) {
        $token = OverlayAccessToken::create([
            'user_id' => $user->id,
            'name' => 'OBS',
            'token_hash' => hash('sha256', Str::random(40)),
            'token_prefix' => Str::lower(Str::random(8)),
            'is_active' => true,
            'metadata' => ($options['preview'] ?? false) ? ['purpose' => ProductDesigner::TOKEN_PURPOSE] : null,
        ]);
        OverlayAccessLog::create(['token_id' => $token->id, 'template_slug' => $overlay->slug, 'accessed_at' => now()->subDays($loadedDaysAgo)]);
    }

    return $user;
}

function productUpdates(User $user)
{
    return $user->notifications()->where('kind', NotificationKinds::PRODUCT_UPDATE)->get();
}

it('tells installed and active streamers about a new version, and nobody else', function () {
    sendersRecipe(1, [['version' => 1, 'date' => now()->subDays(30)->toDateString(), 'summary' => 'Initial release.']]);

    $active = sendersInstall(2);
    $alertsOnly = sendersInstall(5, ['alerts_only' => true]);
    $uninstalled = sendersInstall(2, ['uninstalled' => true]);
    $previewOnly = sendersInstall(2, ['preview' => true]);
    $idle = sendersInstall(100);
    $beforeLastVersion = sendersInstall(40);
    $neverLoaded = sendersInstall(null);

    $v2 = sendersRecipe(2, [
        ['version' => 2, 'date' => now()->toDateString(), 'summary' => 'The gizmo now spins.'],
        ['version' => 1, 'date' => now()->subDays(30)->toDateString(), 'summary' => 'Initial release.'],
    ]);
    (new AnnounceProductVersion($v2->id))->handle();

    expect(productUpdates($active))->toHaveCount(1)
        ->and(productUpdates($alertsOnly))->toHaveCount(1);
    foreach ([$uninstalled, $previewOnly, $idle, $beforeLastVersion, $neverLoaded] as $left) {
        expect(productUpdates($left))->toHaveCount(0);
    }

    $row = productUpdates($active)->first();
    expect($row->data['title'])->toBe('Test Gizmo just got updated')
        ->and($row->data['body'])->toBe('The gizmo now spins.')
        ->and($row->data['link'])->toBe('/products/'.SENDERS_PRODUCT)
        ->and($row->data['tone'])->toBe('updated')
        ->and($row->data['details'])->toBe(['product' => 'Test Gizmo', 'version' => 2]);
});

it('tells each account once however many installs it has', function () {
    sendersRecipe(1, [['version' => 1, 'date' => now()->subDays(30)->toDateString(), 'summary' => 'Initial release.']]);
    $user = sendersInstall(2);
    ProductInstall::create([...ProductInstall::where('user_id', $user->id)->first()->only(['user_id', 'product_slug', 'recipe_instance_id', 'static_overlay_ids']), 'installed_at' => now()]);

    $v2 = sendersRecipe(2, [['version' => 2, 'date' => now()->toDateString(), 'summary' => 'Spins.']]);
    (new AnnounceProductVersion($v2->id))->handle();

    expect(productUpdates($user))->toHaveCount(1);
});

it('announces a version the deploy sync meets for the first time, and never again', function () {
    Artisan::call('recipes:sync');
    $shipped = Recipe::where('slug', 'twitch-chat-overlay')->orderByDesc('version')->firstOrFail();
    expect($shipped->version)->toBeGreaterThan(1);

    // As if this version had just been deployed: its row is not there yet.
    Recipe::whereKey($shipped->id)->delete();
    Bus::fake([AnnounceProductVersion::class]);

    Artisan::call('recipes:sync');
    Artisan::call('recipes:sync');

    $fresh = Recipe::where('slug', 'twitch-chat-overlay')->where('version', $shipped->version)->value('id');
    Bus::assertDispatchedTimes(AnnounceProductVersion::class, 1);
    Bus::assertDispatched(AnnounceProductVersion::class, fn (AnnounceProductVersion $job) => $job->recipeId === $fresh);
});

it('never announces from an install-time or backfill sync', function () {
    Bus::fake([AnnounceProductVersion::class]);
    $catalog = app(RecipeCatalog::class);
    $manifest = $catalog->find('twitch-chat-overlay');
    $manifest['version'] = 99;
    $manifest['changelog'] = [['version' => 99, 'date' => now()->toDateString(), 'summary' => 'A test version.'], ...$manifest['changelog']];

    $catalog->sync($manifest);
    $catalog->syncAll();

    Bus::assertNotDispatched(AnnounceProductVersion::class);
});

it('sends an announcement to everyone, following each account\'s grid, and audits it', function () {
    $admin = User::factory()->admin()->create();
    $wantsIt = User::factory()->create();
    $switchedOff = User::factory()->create();
    NotificationRouting::set($switchedOff, NotificationKinds::ANNOUNCEMENT, NotificationKinds::IN_APP, false);
    $switchedOff->save();

    $this->actingAs($admin)->post(route('admin.announcements.store'), [
        'title' => 'Scheduled maintenance tonight',
        'body' => 'Overlays keep running.',
        'link' => '/help',
        'tone' => 'neutral',
        'audience' => 'everyone',
    ])->assertSessionHasNoErrors()->assertRedirect(route('admin.announcements.index'));

    $row = $wantsIt->notifications()->where('kind', NotificationKinds::ANNOUNCEMENT)->firstOrFail();
    expect($row->data['title'])->toBe('Scheduled maintenance tonight')
        ->and($row->data['link'])->toBe('/help')
        ->and($switchedOff->notifications()->count())->toBe(0);

    $audit = AdminAuditLog::where('action', 'announcement.sent')->latest('id')->firstOrFail();
    expect($audit->admin_id)->toBe($admin->id)
        ->and($audit->metadata['title'])->toBe('Scheduled maintenance tonight')
        ->and($audit->metadata['audience'])->toBe('everyone')
        ->and($audit->metadata['recipients'])->toBe(User::where('is_system_user', false)->count());
});

it('sends a product announcement only to the streamers using that product', function () {
    sendersRecipe(1, [['version' => 1, 'date' => now()->subDays(30)->toDateString(), 'summary' => 'Initial release.']]);
    $active = sendersInstall(10, ['product' => 'chat-tower']);
    $idle = sendersInstall(100, ['product' => 'chat-tower']);
    $otherProduct = sendersInstall(1);
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)->post(route('admin.announcements.store'), [
        'title' => 'Tower news', 'tone' => 'success', 'audience' => 'product', 'product' => 'chat-tower',
    ])->assertSessionHasNoErrors();

    $announcements = fn (User $user) => $user->notifications()->where('kind', NotificationKinds::ANNOUNCEMENT)->count();
    expect($announcements($active))->toBe(1)
        ->and($announcements($idle))->toBe(0)
        ->and($announcements($otherProduct))->toBe(0)
        ->and(AdminAuditLog::where('action', 'announcement.sent')->latest('id')->value('metadata'))
        ->toMatchArray(['audience' => 'product', 'product' => 'chat-tower', 'tone' => 'success']);

    // Only products on disk can be picked.
    $this->actingAs($admin)->post(route('admin.announcements.store'), [
        'title' => 'Gizmo news', 'tone' => 'success', 'audience' => 'product', 'product' => SENDERS_PRODUCT,
    ])->assertSessionHasErrors('product');
});

it('refuses red, an off-site link and a missing product', function (array $fields, string $error) {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)->post(route('admin.announcements.store'), [
        'title' => 'Hello', 'tone' => 'neutral', 'audience' => 'everyone', ...$fields,
    ])->assertSessionHasErrors($error);

    expect(AdminAuditLog::where('action', 'announcement.sent')->where('admin_id', $admin->id)->exists())->toBeFalse();
})->with([
    'red' => [['tone' => 'removal'], 'tone'],
    'off site' => [['link' => '//evil.example/'], 'link'],
    'no product' => [['audience' => 'product'], 'product'],
]);

it('keeps announcements to admins', function () {
    $this->actingAs(User::factory()->create())->post(route('admin.announcements.store'), [
        'title' => 'Hello', 'tone' => 'neutral', 'audience' => 'everyone',
    ])->assertNotFound();
});

it('notifies users of an /updates post only when asked, as News', function () {
    $admin = User::factory()->admin()->create();
    $reader = User::factory()->create();
    $post = fn (array $extra) => $this->actingAs($admin)->post(route('admin.updates.store'), [
        'title' => 'Snow is back '.Str::random(4),
        'excerpt' => 'Flakes **everywhere**.',
        'body' => 'The body.',
        ...$extra,
    ]);

    $post([])->assertSessionHasNoErrors();
    expect($reader->notifications()->count())->toBe(0);

    $post(['notify_users' => true])->assertSessionHasNoErrors();
    $update = Update::latest('id')->firstOrFail();
    $row = $reader->notifications()->where('kind', NotificationKinds::NEWS)->firstOrFail();
    expect($row->data['tone'])->toBe('news')
        ->and($row->data['body'])->toBe('Flakes everywhere.')
        ->and($row->data['link'])->toBe('/updates/'.$update->slug)
        ->and($row->data['details'])->toBe(['update_id' => $update->id])
        ->and(AdminAuditLog::where('action', 'update.created')->where('target_id', $update->id)->value('metadata')['notified'])->toBeGreaterThan(0);

    // A post dated in the future cannot be opened yet, so it cannot notify.
    $post(['notify_users' => true, 'published_at' => now()->addDay()->toIso8601String()])->assertSessionHasErrors('notify_users');
});
