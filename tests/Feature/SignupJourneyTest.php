<?php

use App\Models\OverlayTemplate;
use App\Models\SignupJourney;
use App\Models\SignupJourneyEvent;
use App\Models\User;
use App\Services\Alerts\AlertsOverlay;
use App\Services\UserDeletionService;
use App\Support\SignupJourneys;
use App\Support\WelcomeFunnel;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

// Void-user tracking (App\Support\SignupJourneys): what a new account does
// before its first install, kept apart from the idle sweep so it is counted
// the moment it goes quiet and survives the account being erased.

function journeyUser(array $attributes = []): User
{
    return User::factory()->create(array_merge([
        'twitch_id' => (string) fake()->unique()->randomNumber(9),
    ], $attributes));
}

function beacon(array $events, int $activeMs = 0): array
{
    return ['events' => json_encode($events), 'active_ms' => $activeMs];
}

it('follows a new account and tells its browser to report', function () {
    $user = journeyUser();

    $this->actingAs($user)->get('/dashboard')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('journey', true));

    $journey = SignupJourney::where('user_id', $user->id)->sole();
    expect($journey->signed_up_at->timestamp)->toBe($user->created_at->timestamp);
});

it('leaves older accounts, admins, duck designers and impersonated visits alone', function () {
    $old = journeyUser(['created_at' => now()->subHours(SignupJourneys::WINDOW_HOURS + 1)]);
    $admin = journeyUser(['role' => 'admin']);
    $viewer = journeyUser(['role' => User::ROLE_DUCK_DESIGNER]);

    $this->actingAs($old)->get('/dashboard')->assertInertia(fn ($page) => $page->where('journey', false));
    $this->actingAs($admin)->get('/dashboard')->assertInertia(fn ($page) => $page->where('journey', false));

    expect(SignupJourneys::forUser($viewer))->toBeNull();

    $target = journeyUser();
    $this->actingAs($target)->withSession(['impersonating_user_id' => $target->id])->get('/dashboard')
        ->assertInertia(fn ($page) => $page->where('journey', false));

    expect(SignupJourney::count())->toBe(0);
});

it('stores a beacon and works out when the tab was left', function () {
    $user = journeyUser();

    $this->actingAs($user)->post('/journey', beacon([
        ['kind' => 'view', 'route' => 'dashboard.index', 'ago_ms' => 9000],
        ['kind' => 'click', 'route' => 'dashboard.index', 'target' => 'Browse products', 'href' => '/products', 'ago_ms' => 4000],
        ['kind' => 'scroll', 'route' => 'dashboard.index', 'value' => 64, 'ago_ms' => 1000],
        ['kind' => 'leave', 'route' => 'dashboard.index', 'ago_ms' => 0],
    ], 8500))->assertNoContent();

    $journey = SignupJourney::where('user_id', $user->id)->sole();

    expect($journey->event_count)->toBe(4)
        ->and($journey->active_ms)->toBe(8500)
        ->and($journey->first_seen_at)->not->toBeNull()
        ->and($journey->left_at)->not->toBeNull()
        ->and(SignupJourneyEvent::pluck('kind')->all())->toBe(['view', 'click', 'scroll', 'leave'])
        ->and(SignupJourneyEvent::where('kind', 'click')->sole()->only(['target', 'href']))
        ->toBe(['target' => 'Browse products', 'href' => '/products']);

    // Coming back clears it.
    $this->actingAs($user)->post('/journey', beacon([['kind' => 'visible', 'ago_ms' => 0]]))->assertNoContent();

    expect($journey->fresh()->left_at)->toBeNull();
});

it('places events by their age, not by the viewer\'s clock', function () {
    $user = journeyUser();

    $this->travelTo(now()->startOfMinute());
    $this->actingAs($user)->post('/journey', beacon([['kind' => 'view', 'ago_ms' => 30000]]));

    expect(SignupJourneyEvent::sole()->at->timestamp)->toBe(now()->subSeconds(30)->timestamp);
});

it('stores a label only when it is one of our own button texts', function (string $label, ?string $stored) {
    $this->actingAs(journeyUser(['name' => 'SomeStreamer']))
        ->post('/journey', beacon([['kind' => 'click', 'target' => $label]]))
        ->assertNoContent();

    expect(SignupJourneyEvent::sole()->target)->toBe($stored);
})->with([
    'our own button' => ['Add to OBS', 'Add to OBS'],
    'the overlay link with its token' => ['https://overlabels.net/overlay/some-slug/#0123456789abcdef01', null],
    'a viewer in the activity feed' => ['Donation SomeViewer donated 5 EUR', null],
    'an overlay name' => ['My secret project', null],
    'their own name' => ['SomeStreamer Settings', null],
]);

it('stores where a link goes without the names and numbers in its address', function (string $href, ?string $stored) {
    $this->actingAs(journeyUser())
        ->post('/journey', beacon([['kind' => 'click', 'href' => $href]]))
        ->assertNoContent();

    expect(SignupJourneyEvent::sole()->href)->toBe($stored);
})->with([
    'a page' => ['/settings/integrations', '/settings/integrations'],
    'one of our products' => ['/products/chat-tower/install', '/products/chat-tower/install'],
    'an overlay' => ['/templates/1312/edit', '/templates/{template}/edit'],
    'a list, named by its owner' => ['/dashboard/lists/my-secret-friends', '/dashboard/lists/{slug}'],
    'a public map, named after the account' => ['/map/somestreamer', '/map/{slug}'],
    'another site' => ['external:ko-fi.com', 'external:ko-fi.com'],
    'an address that is not ours' => ['/no/such/page/some-name', null],
    'no address at all' => ['some-name', null],
]);

it('blanks what was stored before the fixed list, and keeps the clicks', function () {
    $journey = SignupJourney::create(['signed_up_at' => now(), 'event_count' => 5]);
    $click = fn (?string $target, ?string $href) => SignupJourneyEvent::create([
        'signup_journey_id' => $journey->id, 'at' => now(), 'kind' => 'click', 'target' => $target, 'href' => $href,
    ])->id;
    $token = $click('https://overlabels.net/overlay/some-slug/#0123456789abcdef01', 'external:overlabels.net');
    $overlay = $click('My secret project', '/templates/1312/edit');
    $list = $click('Close', '/dashboard/lists/my-secret-friends');
    $ours = $click('Add to OBS', '/products/chat-tower');
    $page = $click('Integrations', '/settings/integrations');

    (require database_path('migrations/2026_12_27_120000_blank_private_labels_in_signup_journeys.php'))->up();

    $row = fn (int $id) => SignupJourneyEvent::findOrFail($id)->only(['target', 'href']);
    expect($row($token))->toBe(['target' => null, 'href' => 'external:overlabels.net'])
        ->and($row($overlay))->toBe(['target' => null, 'href' => '/templates/{id}/edit'])
        ->and($row($list))->toBe(['target' => 'Close', 'href' => null])
        ->and($row($ours))->toBe(['target' => 'Add to OBS', 'href' => '/products/chat-tower'])
        ->and($row($page))->toBe(['target' => 'Integrations', 'href' => '/settings/integrations']);
});

it('refuses unknown event kinds and stores nothing', function () {
    $user = journeyUser();

    $this->actingAs($user)->post('/journey', beacon([['kind' => 'mousemove']]))->assertSessionHasErrors();

    expect(SignupJourneyEvent::count())->toBe(0);
});

it('stops storing events at the ceiling', function () {
    $user = journeyUser();
    $journey = SignupJourneys::forUser($user);
    $journey->update(['event_count' => SignupJourneys::MAX_EVENTS - 1]);

    $this->actingAs($user)->post('/journey', beacon([['kind' => 'view'], ['kind' => 'click', 'target' => 'x']]))->assertNoContent();

    expect(SignupJourneyEvent::count())->toBe(1)
        ->and($journey->fresh()->event_count)->toBe(SignupJourneys::MAX_EVENTS);
});

it('ignores a beacon once the account has installed something', function () {
    $user = journeyUser();
    $this->actingAs($user);

    SignupJourneys::reached($user, 'installed', 'chat-tower');

    $this->post('/journey', beacon([['kind' => 'view']]))->assertNoContent();

    expect(SignupJourneyEvent::count())->toBe(0)
        ->and(SignupJourney::sole()->only(['product_slug']))->toBe(['product_slug' => 'chat-tower']);

    $this->get('/dashboard')->assertInertia(fn ($page) => $page->where('journey', false));
});

it('moves forward with the welcome funnel and never back', function () {
    $user = journeyUser();
    $request = request();
    $request->setUserResolver(fn () => $user);
    $request->setLaravelSession(app('session.store'));

    WelcomeFunnel::openedProduct($request, 'chat-plinko');
    WelcomeFunnel::reachedListing($request);

    expect(SignupJourney::sole()->only(['furthest_step', 'product_slug']))
        ->toBe(['furthest_step' => 'product', 'product_slug' => 'chat-plinko']);
});

it('outlives the account it followed, with nothing left that says whose it was', function () {
    $user = journeyUser();
    $this->actingAs($user)->post('/journey', beacon([['kind' => 'view', 'route' => 'dashboard.index']]));

    app(UserDeletionService::class)->eraseAccount($user);

    $journey = SignupJourney::sole();

    expect($journey->user_id)->toBeNull()
        ->and(SignupJourneyEvent::count())->toBe(1)
        ->and(SignupJourneys::status($journey))->toBe('void');
});

it('calls a journey void once it has gone quiet, without waiting for the sweep', function () {
    $user = journeyUser();
    $journey = SignupJourneys::forUser($user);
    $journey->update(['last_seen_at' => now()]);

    expect(SignupJourneys::status($journey))->toBe('active');

    $this->travel(SignupJourneys::QUIET_MINUTES + 1)->minutes();

    expect(SignupJourneys::status($journey->fresh()))->toBe('void');
});

it('does not call someone void who built an overlay', function (string $url, array $body) {
    $user = journeyUser();
    $this->actingAs($user)->post($url, $body)->assertSessionHasNoErrors()->assertRedirect();

    $this->travel(SignupJourneys::QUIET_MINUTES + 1)->minutes();
    expect(SignupJourneys::status(SignupJourney::sole()))->toBe('built');

    // The table's filter reads the SQL twin; both have to agree.
    $this->actingAs(journeyUser(['role' => 'admin']));
    $this->get(route('admin.void-users.index', ['status' => 'built']))
        ->assertInertia(fn ($page) => $page->where('summary.void', 0)->where('rows.data.0.status', 'built'));
    $this->get(route('admin.void-users.index'))->assertInertia(fn ($page) => $page->has('rows.data', 0));

    // It outlives the account, like the rest of the journey.
    app(UserDeletionService::class)->eraseAccount($user);
    expect(SignupJourneys::status(SignupJourney::sole()))->toBe('built');
})->with([
    'in the editor' => ['/templates', ['name' => 'Mine', 'html' => '<p>hi</p>', 'type' => 'static']],
    'from a .md file' => ['/templates/import', ['markdown' => "---\nname: Mine\ntype: static\n---\n\n### `head`\n\nEmpty.\n\n### `html`\n\nThe markup.\n\n```html\n<p>hi</p>\n```\n\n### `css`\n\nEmpty.\n"]],
]);

it('keeps following someone who built an overlay, until they install', function () {
    $user = journeyUser();
    $this->actingAs($user)->post('/templates', ['name' => 'Mine', 'html' => '<p>hi</p>', 'type' => 'static']);

    $this->get('/dashboard')->assertInertia(fn ($page) => $page->where('journey', true));

    SignupJourneys::reached($user, 'installed', 'chat-tower');
    expect(SignupJourneys::status(SignupJourney::sole()))->toBe('installed');
});

it('does not count an overlay an admin made while impersonating', function () {
    $user = journeyUser();
    SignupJourneys::forUser($user);

    $this->actingAs($user)->withSession(['impersonating_user_id' => $user->id])
        ->post('/templates', ['name' => 'Mine', 'html' => '<p>hi</p>', 'type' => 'static']);

    expect(OverlayTemplate::count())->toBe(1)
        ->and(SignupJourney::sole()->overlay_built_at)->toBeNull();
});

it('works out who already built an overlay before this was recorded', function () {
    $journey = fn (User $user) => SignupJourney::create(['user_id' => $user->id, 'signed_up_at' => $user->created_at]);
    $overlay = fn (User $user, array $attributes = []) => OverlayTemplate::factory()->create(['owner_id' => $user->id, ...$attributes]);

    $built = $journey($builder = journeyUser());
    $made = $overlay($builder);
    $copied = $journey($copier = journeyUser());
    $overlay($copier, ['fork_of_id' => $made->id]);
    $alertsOnly = $journey($alerts = journeyUser());
    app(AlertsOverlay::class)->ensure($alerts);
    $later = $journey($late = journeyUser(['created_at' => now()->subDays(10)]));
    $overlay($late);
    $nothing = $journey(journeyUser());

    $migration = require database_path('migrations/2026_12_27_130000_add_overlay_built_at_to_signup_journeys.php');
    $migration->down();
    $migration->up();

    expect($built->fresh()->overlay_built_at?->timestamp)->toBe($made->created_at->timestamp)
        ->and($copied->fresh()->overlay_built_at)->toBeNull()
        ->and($alertsOnly->fresh()->overlay_built_at)->toBeNull()
        ->and($later->fresh()->overlay_built_at)->toBeNull()
        ->and($nothing->fresh()->overlay_built_at)->toBeNull();
});

it('works out the entrance of earlier sign-ups from the first page they reported', function () {
    $journey = SignupJourney::create(['signed_up_at' => now()->subHour()]);
    $silent = SignupJourney::create(['signed_up_at' => now()->subHour()]);
    $view = fn (string $route, int $minutesAgo) => SignupJourneyEvent::create([
        'signup_journey_id' => $journey->id, 'at' => now()->startOfMinute()->subMinutes($minutesAgo), 'kind' => 'view', 'route' => $route,
    ]);
    $opened = $view('products.manage', 20);
    $view('dashboard.index', 30);
    $view('products.manage', 10);

    $migration = require database_path('migrations/2026_12_30_120000_add_entrance_to_signup_journeys.php');
    $migration->down();
    $migration->up();

    expect($journey->fresh()->entry_route)->toBe('dashboard.index')
        ->and($journey->fresh()->install_page_at->timestamp)->toBe($opened->at->timestamp)
        ->and($silent->fresh()->entry_route)->toBeNull();
});

it('prunes old events and old journeys', function () {
    $user = journeyUser();
    $journey = SignupJourneys::forUser($user);
    SignupJourneyEvent::create(['signup_journey_id' => $journey->id, 'at' => now()->subDays(SignupJourneys::KEEP_EVENTS_DAYS + 1), 'kind' => 'view']);
    SignupJourneyEvent::create(['signup_journey_id' => $journey->id, 'at' => now(), 'kind' => 'view']);
    $old = SignupJourney::create(['signed_up_at' => now()->subDays(SignupJourneys::KEEP_JOURNEY_DAYS + 1)]);

    SignupJourneys::prune();

    expect(SignupJourneyEvent::count())->toBe(1)
        ->and(SignupJourney::find($old->id))->toBeNull()
        ->and(SignupJourney::find($journey->id))->not->toBeNull();
});

it('shows admins what void users did last, and no one else', function () {
    $admin = journeyUser(['role' => 'admin']);
    $gone = SignupJourney::create(['signed_up_at' => now()->subHour(), 'first_seen_at' => now()->subHour(), 'last_seen_at' => now()->subHour(), 'event_count' => 2]);
    SignupJourneyEvent::create(['signup_journey_id' => $gone->id, 'at' => now()->subHour(), 'kind' => 'view', 'route' => 'dashboard.index']);
    SignupJourneyEvent::create(['signup_journey_id' => $gone->id, 'at' => now()->subMinutes(59), 'kind' => 'click', 'route' => 'dashboard.index', 'target' => 'Docs']);

    $this->actingAs($admin)->get(route('admin.void-users.index', ['include_deleted' => 1]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('admin/void-users/index')
            ->where('summary.void', 1)
            ->where('summary.void_by_step.dashboard', 1)
            ->where('summary.void_by_step.install_page', 0)
            ->where('summary.last_actions.0.label', 'Clicked "Docs" on dashboard.index')
            ->where('rows.data.0.id', $gone->id)
        );

    $this->actingAs($admin)->get(route('admin.void-users.show', $gone))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('admin/void-users/show')->has('events', 2));

    $this->actingAs(journeyUser(['created_at' => now()->subDays(5)]))
        ->get(route('admin.void-users.index'))
        ->assertNotFound();
});

it('leaves deleted accounts out of the void users list, and still counts them', function () {
    $admin = journeyUser(['role' => 'admin']);
    $here = SignupJourney::create(['user_id' => journeyUser()->id, 'signed_up_at' => now()->subHour()]);
    $gone = SignupJourney::create(['signed_up_at' => now()->subHours(2)]);

    $ids = fn (array $query = []) => collect($this->actingAs($admin)
        ->get(route('admin.void-users.index', $query))->assertOk()->inertiaProps('rows.data'))->pluck('id')->all();

    expect($ids())->toBe([$here->id])
        ->and($ids(['include_deleted' => 1]))->toBe([$here->id, $gone->id])
        ->and($this->get(route('admin.void-users.index'))->inertiaProps('summary.void'))->toBe(2);
});

it('prunes old deleted accounts and never one that still exists', function () {
    $admin = journeyUser(['role' => 'admin']);
    $here = SignupJourney::create(['user_id' => journeyUser()->id, 'signed_up_at' => now()->subDays(100)]);
    $old = SignupJourney::create(['signed_up_at' => now()->subDays(91)]);
    SignupJourneyEvent::create(['signup_journey_id' => $old->id, 'at' => now()->subDays(91), 'kind' => 'view']);
    $recent = SignupJourney::create(['signed_up_at' => now()->subDays(10)]);

    $this->actingAs($admin)->delete(route('admin.void-users.prune'), ['period' => '90'])->assertRedirect();

    expect(SignupJourney::orderBy('id')->pluck('id')->all())->toBe([$here->id, $recent->id])
        ->and(SignupJourneyEvent::count())->toBe(0);

    $this->actingAs($admin)->delete(route('admin.void-users.prune'), ['period' => 'all'])->assertRedirect();

    expect(SignupJourney::pluck('id')->all())->toBe([$here->id]);
});

it('refuses a prune without a known period, or by anyone but an admin', function () {
    SignupJourney::create(['signed_up_at' => now()->subDays(200)]);

    $this->actingAs(journeyUser(['role' => 'admin']))
        ->delete(route('admin.void-users.prune'), ['period' => 'soon'])
        ->assertSessionHasErrors('period');
    $this->actingAs(journeyUser())->delete(route('admin.void-users.prune'), ['period' => 'all'])->assertNotFound();

    expect(SignupJourney::count())->toBe(1);
});

it('does not say someone never left the dashboard who went from the dialog to an install page', function () {
    // The list compares with the database's own clock, which travel() does not move.
    $this->travel(-(SignupJourneys::QUIET_MINUTES + 1))->minutes();
    $admin = journeyUser(['role' => 'admin']);
    $user = journeyUser();
    $this->actingAs($user)->get('/products/chat-plinko/install?from=welcome-dialog')->assertOk();
    $journey = SignupJourney::where('user_id', $user->id)->sole();
    $this->travelBack();

    $list = fn (string $furthest) => $this->actingAs($admin)->get(route('admin.void-users.index', ['furthest' => $furthest]))->assertOk();

    $steps = $list('install_page')->inertiaProps('summary.void_by_step');
    expect($steps)->toBe(['dashboard' => 0, 'listing' => 0, 'product' => 0, 'install_page' => 1])
        ->and($list('install_page')->inertiaProps('rows.data.0'))->toMatchArray(['id' => $journey->id, 'furthest' => 'install_page', 'product_slug' => 'chat-plinko'])
        ->and($list('dashboard')->inertiaProps('rows.data'))->toBe([]);

    $this->actingAs($admin)->get(route('admin.void-users.show', $journey))
        ->assertInertia(fn ($page) => $page->where('journey.furthest', 'install_page')->where('journey.product_slug', 'chat-plinko'));
});

it('names only a product whose install page was opened beside that step', function () {
    // The list compares with the database's own clock, which travel() does not move.
    $this->travel(-(SignupJourneys::QUIET_MINUTES + 1))->minutes();
    $admin = journeyUser(['role' => 'admin']);
    $visit = function (string ...$paths) {
        $user = journeyUser();
        foreach ($paths as $path) {
            $this->actingAs($user)->get($path)->assertOk();
        }

        return SignupJourney::where('user_id', $user->id)->sole();
    };

    $picked = $visit('/products/chat-plinko/install?from=welcome-dialog', '/products/chat-tower');
    $unknown = $visit('/products/chat-tower', '/products/chat-plinko/install');
    $installed = $visit('/products/chat-plinko/install?from=welcome-dialog', '/products/chat-tower/install');
    SignupJourneys::reached($installed->user, 'installed', 'chat-tower');
    $this->travelBack();

    foreach ([[$picked, 'void', 'chat-plinko'], [$unknown, 'void', null], [$installed, 'installed', 'chat-tower']] as [$journey, $status, $slug]) {
        $rows = $this->actingAs($admin)->get(route('admin.void-users.index', ['status' => $status]))->assertOk()->inertiaProps('rows.data');
        expect(collect($rows)->firstWhere('id', $journey->id))->toMatchArray(['furthest' => 'install_page', 'product_slug' => $slug]);

        $this->get(route('admin.void-users.show', $journey))
            ->assertInertia(fn ($page) => $page->where('journey.furthest', 'install_page')->where('journey.product_slug', $slug));
    }
});

it('finds the clicks on the dialog button from before the product cards', function () {
    $clicked = SignupJourney::create(['signed_up_at' => now()->subDays(3)]);
    $other = SignupJourney::create(['signed_up_at' => now()->subDays(3)]);
    foreach ([[$clicked, 60, 'Go check out the products'], [$clicked, 30, 'Go check out the products'], [$other, 60, 'Docs']] as [$journey, $minutes, $target]) {
        SignupJourneyEvent::create(['signup_journey_id' => $journey->id, 'at' => now()->startOfMinute()->subMinutes($minutes), 'kind' => 'click', 'route' => 'dashboard.index', 'target' => $target]);
    }

    $migration = require database_path('migrations/2026_12_31_120000_add_dialog_choice_to_signup_journeys.php');
    $migration->down();
    $migration->up();

    expect($clicked->fresh()->dialog_all_at->timestamp)->toBe(now()->startOfMinute()->subMinutes(60)->timestamp)
        ->and($other->fresh()->dialog_all_at)->toBeNull();
});
