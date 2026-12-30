<?php

use App\Http\Controllers\Admin\AdminFunnelController;
use App\Models\ProductInstall;
use App\Models\RecipeInstance;
use App\Models\SignupJourney;
use App\Models\User;
use App\Services\Recipes\RecipeCatalog;
use App\Services\Recipes\RecipeInstaller;
use App\Services\UserDeletionService;
use App\Support\SignupJourneys;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

uses(DatabaseTransactions::class);

/*
 * Does a new account get from the dashboard to a product on stream? The
 * products listing, a product page and an install each stamp the first time
 * they happen, and the welcome links say which of them carried someone to
 * the listing. The admin funnel page reads it back.
 */

function funnelUser(array $attributes = []): User
{
    return User::factory()->create([
        'twitch_id' => (string) fake()->unique()->randomNumber(9),
        'twitch_data' => ['login' => 'funnel'.fake()->unique()->randomNumber(5)],
        ...$attributes,
    ]);
}

function funnelStep(User $user, string $key): mixed
{
    return $user->fresh()->preference('welcome_funnel.'.$key);
}

it('stamps the listing and the banner when the banner carries someone there', function () {
    $this->freezeTime();
    $user = funnelUser();

    $this->actingAs($user)->get('/products?from=welcome-banner')->assertOk();

    expect(funnelStep($user, 'listing_at'))->toBe(now()->timestamp)
        ->and(funnelStep($user, 'listing_from'))->toBe('welcome-banner')
        ->and(funnelStep($user, 'banner_at'))->toBe(now()->timestamp)
        ->and(funnelStep($user, 'dialog_at'))->toBeNull();
});

it('keeps the first visit and its source, and still stamps a later banner click', function () {
    $this->freezeTime();
    $user = funnelUser();
    $first = now()->timestamp;

    $this->actingAs($user)->get('/products');
    $this->travel(5)->minutes();
    $this->actingAs($user->fresh())->get('/products?from=welcome-banner');

    expect(funnelStep($user, 'listing_at'))->toBe($first)
        ->and(funnelStep($user, 'listing_from'))->toBe('direct')
        ->and(funnelStep($user, 'banner_at'))->toBe(now()->timestamp);
});

it('reads an unknown source as direct and stamps no welcome link', function () {
    $user = funnelUser();

    $this->actingAs($user)->get('/products?from=somewhere-else');

    expect(funnelStep($user, 'listing_from'))->toBe('direct')
        ->and(funnelStep($user, 'banner_at'))->toBeNull()
        ->and(funnelStep($user, 'dialog_at'))->toBeNull();
});

it('stamps the dialog button', function () {
    $user = funnelUser();

    $this->actingAs($user)->get('/products?from=welcome-dialog');

    expect(funnelStep($user, 'listing_from'))->toBe('welcome-dialog')
        ->and(funnelStep($user, 'dialog_at'))->not->toBeNull();
});

it('stamps the first product page opened, and only the first', function () {
    $user = funnelUser();

    $this->actingAs($user)->get('/products/chat-checkin')->assertOk();
    $this->actingAs($user->fresh())->get('/products/chat-tower')->assertOk();

    expect(funnelStep($user, 'product_slug'))->toBe('chat-checkin')
        ->and(funnelStep($user, 'product_at'))->not->toBeNull();
});

it('stamps the install, and keeps it through an uninstall', function () {
    $user = funnelUser();

    $this->actingAs($user)->post('/products/chat-checkin/install');
    RecipeInstance::where('user_id', $user->id)->delete();

    expect(funnelStep($user, 'installed_slug'))->toBe('chat-checkin')
        ->and(funnelStep($user, 'installed_at'))->not->toBeNull();
});

it('stamps nothing for a visitor or for an admin looking through an account', function () {
    $this->get('/products?from=welcome-banner')->assertOk();

    $admin = funnelUser(['role' => 'admin']);
    $user = funnelUser();

    $this->actingAs($admin)
        ->withSession(['impersonating_user_id' => $user->id, 'real_admin_id' => $admin->id])
        ->get('/products?from=welcome-banner')
        ->assertOk();

    expect($user->fresh()->preference('welcome_funnel'))->toBeNull()
        ->and($admin->fresh()->preference('welcome_funnel'))->toBeNull();
});

it('hides the funnel page from anyone but an admin', function () {
    $this->actingAs(funnelUser())->get('/admin/funnel')->assertNotFound();
});

it('lists each signup with its steps and counts them', function () {
    $this->freezeTime();
    $admin = funnelUser(['role' => 'admin', 'created_at' => now()->subYear()]);

    $walker = funnelUser();
    $this->actingAs($walker)->get('/products?from=welcome-banner');
    $this->actingAs($walker->fresh())->get('/products/chat-checkin');
    $this->actingAs($walker->fresh())->post('/products/chat-checkin/install');

    // Installed before the funnel existed: no stamp, so the row is the answer.
    $early = funnelUser();
    $catalog = app(RecipeCatalog::class);
    app(RecipeInstaller::class)->install($catalog->sync($catalog->find('chat-checkin')), $early, RecipeInstance::instanceSlugFrom('chat-checkin'));

    $idle = funnelUser();

    $this->actingAs($admin)->get('/admin/funnel?days=30')
        ->assertOk()
        ->assertInertia(function (Assert $page) use ($admin, $walker, $early, $idle) {
            $page->component('admin/funnel/index')
                ->where('days', 30);

            // The test database may hold other recent accounts, so the
            // totals are checked against the rows rather than a number.
            $props = $page->toArray()['props'];
            $rows = collect($props['rows']['data'])->keyBy('id');

            expect($props['totals']['signed_up'])->toBe($props['rows']['total'] + $props['totals']['deleted'])
                ->and($props['rows']['last_page'])->toBe(1)
                ->and($props['totals']['installed'])->toBeGreaterThanOrEqual($rows->whereNotNull('installed_at')->count())
                ->and($rows->has($admin->id))->toBeFalse()
                ->and($rows[$walker->id]['banner_at'])->not->toBeNull()
                ->and($rows[$walker->id]['product_slug'])->toBe('chat-checkin')
                ->and($rows[$walker->id]['listing_from'])->toBe('welcome-banner')
                ->and($rows[$walker->id]['installed_slug'])->toBe('chat-checkin')
                ->and($rows[$early->id]['installed_at'])->not->toBeNull()
                ->and($rows[$idle->id]['listing_at'])->toBeNull()
                ->and($rows[$idle->id]['installed_at'])->toBeNull();
        });
});

it('pages the signup rows while the totals count the whole window', function () {
    $this->freezeTime();
    $admin = funnelUser(['role' => 'admin', 'created_at' => now()->subYear()]);
    $perPage = AdminFunnelController::ROWS_PER_PAGE;

    // Newest first, so the oldest of these lands on the second page.
    $oldest = funnelUser(['created_at' => now()->subDays(3)]);
    collect(range(1, $perPage))->each(fn () => funnelUser(['created_at' => now()->subDay()]));

    $first = $this->actingAs($admin)->get('/admin/funnel?days=30')->assertOk()->inertiaProps();
    $second = $this->actingAs($admin)->get('/admin/funnel?days=30&page=2')->assertOk()->inertiaProps();

    expect($first['rows']['data'])->toHaveCount($perPage)
        ->and($first['rows']['total'])->toBeGreaterThan($perPage)
        ->and($first['totals']['signed_up'])->toBe($first['rows']['total'] + $first['totals']['deleted'])
        ->and($second['totals']['signed_up'])->toBe($first['totals']['signed_up'])
        ->and(collect($second['rows']['data'])->pluck('id'))->toContain($oldest->id)
        ->and(collect($first['rows']['data'])->pluck('id'))->not->toContain($oldest->id)
        // The page links keep the window.
        ->and(collect($first['rows']['links'])->pluck('url')->filter()->implode(' '))->toContain('days=30');
});

it('stamps the install page only while that product is not installed', function () {
    $user = funnelUser();
    $this->actingAs($user)->post('/products/chat-checkin/install');
    $this->actingAs($user->fresh())->get('/products/chat-checkin/install')->assertOk();

    expect(funnelStep($user, 'install_page_at'))->toBeNull();

    $other = funnelUser();
    $this->actingAs($other)->get('/products/chat-tower/install')->assertOk();

    expect(funnelStep($other, 'install_page_slug'))->toBe('chat-tower')
        ->and(SignupJourney::where('user_id', $other->id)->sole()->install_page_at)->not->toBeNull();
});

/** The funnel props an admin sees, and what one path or total gained since. */
function funnelProps(): array
{
    $admin = funnelUser(['role' => 'admin', 'created_at' => now()->subYear()]);

    return test()->actingAs($admin)->get('/admin/funnel?days=30')->assertOk()->inertiaProps();
}

it('splits signups by the door they came in through', function () {
    $before = funnelProps();

    // Recorded at the login: on the way to an install page.
    $recorded = funnelUser();
    SignupJourneys::signedUp($recorded, '/products/chat-tower/install');

    // From before that was recorded, and installed without another step first.
    // A look at the products afterwards is not how they got there.
    $inferred = funnelUser();
    $this->actingAs($inferred)->post('/products/chat-checkin/install');
    $this->travel(5)->minutes();
    $this->actingAs($inferred->fresh())->get('/products');

    // The dashboard first, then an install.
    $walker = funnelUser();
    SignupJourneys::signedUp($walker, '/dashboard');
    $this->actingAs($walker)->get('/products?from=welcome-banner');
    $this->travel(1)->minutes();
    $this->actingAs($walker->fresh())->post('/products/chat-checkin/install');

    $after = funnelProps();
    $rows = collect($after['rows']['data'])->keyBy('id');
    $gained = fn (string $path, string $step) => $after['paths'][$path][$step] - $before['paths'][$path][$step];

    expect($rows[$recorded->id]['path'])->toBe('install')
        ->and($rows[$recorded->id]['came_for'])->toBe('chat-tower')
        ->and($rows[$inferred->id]['path'])->toBe('install')
        ->and($rows[$inferred->id]['came_for'])->toBe('chat-checkin')
        ->and($rows[$walker->id]['path'])->toBe('dashboard')
        ->and($gained('install', 'signed_up'))->toBe(2)
        ->and($gained('install', 'installed'))->toBe(1)
        ->and($gained('install', 'listing'))->toBe(0)
        ->and($gained('dashboard', 'listing'))->toBe(1)
        ->and($gained('dashboard', 'banner'))->toBe(1)
        ->and($gained('dashboard', 'installed'))->toBe(1);
});

it('does not let an install page opened after the first install say what someone came for', function () {
    // Installed one product, then looked at another a day later.
    $looker = funnelUser();
    $this->actingAs($looker)->post('/products/chat-checkin/install');
    $this->travel(1)->days();
    $this->actingAs($looker->fresh())->get('/products/chat-tower/install')->assertOk();

    // Opened one install page first, and installed another product after it.
    $switcher = funnelUser();
    $this->actingAs($switcher)->get('/products/chat-tower/install')->assertOk();
    $this->travel(5)->minutes();
    $this->actingAs($switcher->fresh())->post('/products/chat-checkin/install');

    $rows = collect(funnelProps()['rows']['data'])->keyBy('id');

    expect($rows[$looker->id]['path'])->toBe('install')
        ->and($rows[$looker->id]['came_for'])->toBe('chat-checkin')
        ->and($rows[$switcher->id]['path'])->toBe('install')
        ->and($rows[$switcher->id]['came_for'])->toBe('chat-tower');
});

it('does not guess a door for a signup from before the steps were recorded', function () {
    $this->travelTo('2026-11-01 12:00:00');
    $early = funnelUser(['created_at' => '2026-10-20 12:00:00']);
    $this->actingAs($early)->post('/products/chat-checkin/install');

    expect(collect(funnelProps()['rows']['data'])->firstWhere('id', $early->id)['path'])->toBe('unknown');
});

it('still counts a signup whose account was deleted, on the path it came in through', function () {
    $before = funnelProps();

    $gone = funnelUser();
    SignupJourneys::signedUp($gone, '/products/chat-tower/install');
    $this->actingAs($gone)->get('/products/chat-tower/install')->assertOk();
    app(UserDeletionService::class)->eraseAccount($gone->fresh());

    $after = funnelProps();

    expect($after['totals']['signed_up'] - $before['totals']['signed_up'])->toBe(1)
        ->and($after['totals']['deleted'] - $before['totals']['deleted'])->toBe(1)
        ->and($after['totals']['installed'])->toBe($before['totals']['installed'])
        ->and($after['paths']['install']['install_page'] - $before['paths']['install']['install_page'])->toBe(1)
        ->and(collect($after['came_for'])->firstWhere('slug', 'chat-tower')['count'])->toBeGreaterThanOrEqual(1)
        ->and(collect($after['rows']['data'])->pluck('id'))->not->toContain($gone->id);
});

it('pages the installs apart from the signups, and counts all of them', function () {
    $admin = funnelUser(['role' => 'admin', 'created_at' => now()->subYear()]);
    $user = funnelUser();
    $perPage = AdminFunnelController::INSTALLS_PER_PAGE;
    foreach (range(0, $perPage) as $i) {
        ProductInstall::create(['user_id' => $user->id, 'product_slug' => 'chat-checkin', 'static_overlay_ids' => [], 'installed_at' => now()->subMinutes($i), 'uninstalled_at' => now()]);
    }

    $first = $this->actingAs($admin)->get('/admin/funnel?days=30')->assertOk()->inertiaProps();
    $second = $this->actingAs($admin)->get('/admin/funnel?days=30&installs_page=2')->assertOk()->inertiaProps();

    expect($first['installs']['data'])->toHaveCount($perPage)
        ->and($first['installs']['total'])->toBe($first['install_totals']['installed'])
        ->and($second['installs']['current_page'])->toBe(2)
        ->and($second['rows']['current_page'])->toBe(1)
        ->and(collect($second['installs']['data'])->pluck('id')->intersect(collect($first['installs']['data'])->pluck('id')))->toBeEmpty();
});

it('records the first product picked in the dialog, once', function () {
    $this->freezeTime();
    $user = funnelUser();
    $first = now()->timestamp;

    $this->actingAs($user)->get('/products/chat-plinko/install?from=welcome-dialog')->assertOk();
    $this->travel(5)->minutes();
    $this->actingAs($user->fresh())->get('/products/chat-plinko/install?from=welcome-dialog')->assertOk();
    $this->actingAs($user->fresh())->get('/products/snow-overlay/install?from=welcome-dialog')->assertOk();

    $journey = SignupJourney::where('user_id', $user->id)->sole();

    expect(funnelStep($user, 'dialog_card_at'))->toBe($first)
        ->and(funnelStep($user, 'dialog_card_slug'))->toBe('chat-plinko')
        ->and(funnelStep($user, 'install_page_at'))->toBe($first)
        ->and(funnelStep($user, 'listing_at'))->toBeNull()
        ->and(funnelStep($user, 'dialog_at'))->toBeNull()
        ->and($journey->dialog_card_at->timestamp)->toBe($first)
        ->and($journey->dialog_card_slug)->toBe('chat-plinko');
});

it('records no pick for an install page reached any other way', function () {
    $user = funnelUser();
    $this->actingAs($user)->get('/products/chat-plinko/install')->assertOk();
    $this->actingAs($user->fresh())->get('/products/chat-plinko/install?from=somewhere-else')->assertOk();

    expect(funnelStep($user, 'install_page_at'))->not->toBeNull()
        ->and(funnelStep($user, 'dialog_card_at'))->toBeNull();
});

it('records going on to all products and closing the dialog, once each', function () {
    $this->freezeTime();
    $user = funnelUser();
    $first = now()->timestamp;

    foreach ([0, 5] as $minutes) {
        $this->travel($minutes)->minutes();
        $this->actingAs($user->fresh())->get('/products?from=welcome-dialog')->assertOk();
        $this->actingAs($user->fresh())->post(route('dashboard.welcome-dialog.dismiss'))->assertNoContent();
    }

    $journey = SignupJourney::where('user_id', $user->id)->sole();

    expect(funnelStep($user, 'dialog_at'))->toBe($first)
        ->and(funnelStep($user, 'dialog_dismissed_at'))->toBe($first)
        ->and($journey->dialog_all_at->timestamp)->toBe($first)
        ->and($journey->dialog_dismissed_at->timestamp)->toBe($first);
});

it('does not write an older copy over a click made while the dialog closed', function () {
    $user = funnelUser();
    $stale = $user->fresh();
    $this->actingAs($user)->get('/products?from=welcome-banner');

    $this->actingAs($stale)->post(route('dashboard.welcome-dialog.dismiss'))->assertNoContent();

    expect(funnelStep($user, 'banner_at'))->not->toBeNull()
        ->and(funnelStep($user, 'dialog_dismissed_at'))->not->toBeNull();
});

it('records no dismissal for a visitor or for an admin looking through an account', function () {
    $this->post(route('dashboard.welcome-dialog.dismiss'))->assertRedirect();

    $admin = funnelUser(['role' => 'admin']);
    $user = funnelUser();
    $this->actingAs($admin)
        ->withSession(['impersonating_user_id' => $user->id, 'real_admin_id' => $admin->id])
        ->post(route('dashboard.welcome-dialog.dismiss'))
        ->assertNoContent();

    expect($user->fresh()->preference('welcome_funnel'))->toBeNull()
        ->and($admin->fresh()->preference('welcome_funnel'))->toBeNull();
});

it('keeps someone who picks in the dialog in the dashboard group, all the way to the install', function () {
    $before = funnelProps();

    // With the entrance recorded at the login, and without.
    $recorded = funnelUser();
    SignupJourneys::signedUp($recorded, '/dashboard');
    $older = funnelUser();

    foreach ([$recorded, $older] as $user) {
        $this->actingAs($user->fresh())->get('/dashboard')->assertInertia(fn (Assert $page) => $page->where('showWelcomeDialog', true));
        $this->actingAs($user->fresh())->get('/products/chat-plinko/install?from=welcome-dialog');
        $this->actingAs($user->fresh())->post('/products/chat-plinko/install');
    }

    // The dialog opened again a month later moves its time past the install page.
    $older->fresh()->setPreference('welcome_shown_at', now()->addDays(31)->timestamp)->save();

    $after = funnelProps();
    $rows = collect($after['rows']['data'])->keyBy('id');
    $gained = fn (string $path, string $step) => $after['paths'][$path][$step] - $before['paths'][$path][$step];
    $picked = fn (array $props) => collect($props['dialog_cards'])->firstWhere('slug', 'chat-plinko')['count'] ?? 0;

    expect($rows[$recorded->id]['path'])->toBe('dashboard')
        ->and($rows[$older->id]['path'])->toBe('dashboard')
        ->and($gained('install', 'signed_up'))->toBe(0)
        ->and($gained('dashboard', 'dialog_card'))->toBe(2)
        ->and($gained('dashboard', 'install_page'))->toBe(2)
        ->and($gained('dashboard', 'installed'))->toBe(2)
        ->and($gained('dashboard', 'listing'))->toBe(0)
        ->and($gained('dashboard', 'dialog'))->toBe(0)
        ->and($picked($after) - $picked($before))->toBe(2);
});

it('still counts what a deleted account did with the dialog', function () {
    $before = funnelProps();

    $picked = funnelUser();
    SignupJourneys::signedUp($picked, '/dashboard');
    $this->actingAs($picked)->get('/products/chat-plinko/install?from=welcome-dialog');

    $looked = funnelUser();
    SignupJourneys::signedUp($looked, '/dashboard');
    $this->actingAs($looked)->get('/products?from=welcome-dialog');

    $closed = funnelUser();
    SignupJourneys::signedUp($closed, '/dashboard');
    $this->actingAs($closed)->post(route('dashboard.welcome-dialog.dismiss'));

    foreach ([$picked, $looked, $closed] as $user) {
        app(UserDeletionService::class)->eraseAccount($user->fresh());
    }

    $after = funnelProps();
    $gained = fn (string $step) => $after['paths']['dashboard'][$step] - $before['paths']['dashboard'][$step];

    expect($after['totals']['deleted'] - $before['totals']['deleted'])->toBe(3)
        ->and($gained('dialog_card'))->toBe(1)
        ->and($gained('dialog'))->toBe(1)
        ->and($gained('dialog_dismissed'))->toBe(1);
});

it('shows signups from before and since the picker apart', function () {
    $release = Carbon::parse(AdminFunnelController::PICKER_SINCE);
    $this->travelTo($release->copy()->addDays(10));

    $before = funnelUser(['created_at' => $release->copy()->subSecond()]);
    $since = funnelUser(['created_at' => $release]);
    $tooEarly = funnelUser(['created_at' => Carbon::parse(AdminFunnelController::BEFORE_PICKER_FROM)->subSecond()]);
    $admin = funnelUser(['role' => 'admin', 'created_at' => now()->subYear()]);

    $props = fn (string $query) => $this->actingAs($admin)->get('/admin/funnel?'.$query)->assertOk()->inertiaProps();
    $ids = fn (array $props) => collect($props['rows']['data'])->pluck('id')->intersect([$before->id, $since->id, $tooEarly->id])->values()->all();

    expect($ids($props('picker=before')))->toBe([$before->id])
        ->and($ids($props('picker=since')))->toBe([$since->id])
        ->and($props('picker=nonsense')['picker'])->toBeNull()
        ->and($props('days=30')['picker_since'])->toBe(AdminFunnelController::PICKER_SINCE)
        ->and($ids($props('days=30')))->toBe([$since->id, $before->id, $tooEarly->id]);
});
