<?php

use App\Models\ExternalIntegration;
use App\Models\OverlayAccessToken;
use App\Models\OverlayTemplate;
use App\Models\Recipe;
use App\Models\RecipeInstance;
use App\Models\StreamSession;
use App\Models\User;
use App\Support\DormantUsers;
use App\Support\ProductDesigner;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

uses(DatabaseTransactions::class);

function dormantUser(int $ageInDays = 200, array $attrs = []): User
{
    $user = User::factory()->create(['twitch_id' => (string) fake()->unique()->randomNumber(9)]);
    $user->forceFill([
        'role' => 'user',
        'bot_enabled' => false,
        'created_at' => now()->subDays($ageInDays),
        ...$attrs,
    ])->save();

    return $user;
}

function dormantToken(User $user, ?int $usedDaysAgo, bool $designer = false): void
{
    OverlayAccessToken::create([
        'user_id' => $user->id,
        'name' => 'OBS',
        'token_hash' => hash('sha256', Str::random(40)),
        'token_prefix' => Str::lower(Str::random(8)),
        'is_active' => true,
        'last_used_at' => $usedDaysAgo === null ? null : now()->subDays($usedDaysAgo),
        'metadata' => $designer ? ['purpose' => ProductDesigner::TOKEN_PURPOSE] : null,
    ]);
}

function dormantInstall(User $user, int $hoursAgo): void
{
    $recipe = Recipe::create([
        'slug' => 'r'.Str::lower(Str::random(10)),
        'version' => 1,
        'name' => 'Test',
        'description' => 'Test',
        'author_name' => 'Test',
        'manifest' => [],
    ]);
    $instance = RecipeInstance::create([
        'recipe_id' => $recipe->id,
        'user_id' => $user->id,
        'instance_slug' => 'i'.Str::lower(Str::random(10)),
        'label' => 'Test',
        'primitive_map' => [],
    ]);
    $instance->forceFill(['created_at' => now()->subHours($hoursAgo)])->save();
}

function dormantStatus(User $user): ?string
{
    return DormantUsers::query()->whereKey($user->id)->first()?->getAttribute('dormant_status');
}

test('an old account whose overlay links went quiet is dormant, whatever it has installed', function () {
    $quiet = dormantUser();
    dormantToken($quiet, 120);
    dormantInstall($quiet, 24 * 150);

    $never = dormantUser();
    dormantToken($never, null);

    expect(dormantStatus($quiet))->toBe('dormant')
        ->and(dormantStatus($never))->toBe('dormant');
});

test('one recent load on any overlay link keeps an account off the list', function () {
    $user = dormantUser();
    dormantToken($user, 200);
    dormantToken($user, 10);

    expect(dormantStatus($user))->toBeNull();
});

test('opening the designer is not a load', function () {
    $user = dormantUser();
    dormantToken($user, 1, designer: true);

    expect(dormantStatus($user))->toBe('dormant');
});

test('a young account is not dormant yet', function () {
    expect(dormantStatus(dormantUser(ageInDays: 80)))->toBeNull();
});

test('the bot, a Living Title and a live GPS feed count as use', function () {
    $bot = dormantUser(attrs: ['bot_enabled' => true]);
    $title = dormantUser(attrs: ['preferences' => ['living_title' => ['enabled' => true]]]);
    $gps = dormantUser();
    ExternalIntegration::factory()->create(['user_id' => $gps->id, 'service' => 'gps', 'last_received_at' => now()->subDays(5)]);
    $oldGps = dormantUser();
    ExternalIntegration::factory()->create(['user_id' => $oldGps->id, 'service' => 'gps', 'last_received_at' => now()->subDays(120)]);

    expect(dormantStatus($bot))->toBeNull()
        ->and(dormantStatus($title))->toBeNull()
        ->and(dormantStatus($gps))->toBeNull()
        ->and(dormantStatus($oldGps))->toBe('dormant');
});

test('a product installed over a day ago with no load ever is its own group', function () {
    $stuck = dormantUser(ageInDays: 10);
    dormantInstall($stuck, 48);
    dormantToken($stuck, null);

    $fresh = dormantUser(ageInDays: 10);
    dormantInstall($fresh, 2);

    $loaded = dormantUser(ageInDays: 10);
    dormantInstall($loaded, 48);
    dormantToken($loaded, 3);

    expect(dormantStatus($stuck))->toBe('never_loaded')
        ->and(dormantStatus($fresh))->toBeNull()
        ->and(dormantStatus($loaded))->toBeNull();
});

test('admins, system accounts, duck designers and banned accounts are never listed', function () {
    $banned = dormantUser();
    $banned->ban();

    expect(dormantStatus(dormantUser(attrs: ['role' => 'admin'])))->toBeNull()
        ->and(dormantStatus(dormantUser(attrs: ['role' => User::ROLE_DUCK_DESIGNER])))->toBeNull()
        ->and(dormantStatus(dormantUser(attrs: ['is_system_user' => true])))->toBeNull()
        ->and(dormantStatus($banned))->toBeNull();
});

test('the page opens on dormant accounts and filters to the never loaded ones', function () {
    $admin = dormantUser(attrs: ['role' => 'admin']);
    $dormant = dormantUser();
    StreamSession::create(['user_id' => $dormant->id, 'started_at' => now()->subDay()]);
    $stuck = dormantUser(ageInDays: 10);
    dormantInstall($stuck, 48);

    $this->actingAs($admin)->get('/admin/dormant-users?search='.$dormant->twitch_id)
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('rows.data', 1)
            ->where('rows.data.0.id', $dormant->id)
            ->where('rows.data.0.last_load_at', null)
            ->whereNot('rows.data.0.last_stream_at', null));

    $this->actingAs($admin)->get('/admin/dormant-users?search='.$stuck->twitch_id)
        ->assertInertia(fn (Assert $page) => $page->has('rows.data', 0));

    $this->actingAs($admin)->get('/admin/dormant-users?status=never_loaded&sort=last_load_at&search='.$stuck->twitch_id)
        ->assertInertia(fn (Assert $page) => $page
            ->has('rows.data', 1)
            ->where('rows.data.0.products_count', 1));

    $this->actingAs($dormant)->get('/admin/dormant-users')->assertNotFound();
});

test('the admin user page lists every template, not only the newest five', function () {
    $owner = dormantUser();
    OverlayTemplate::factory()->count(7)->create(['owner_id' => $owner->id]);
    dormantToken($owner, 3);

    $this->actingAs(dormantUser(attrs: ['role' => 'admin']))->get(route('admin.users.show', $owner->id))
        ->assertInertia(fn (Assert $page) => $page
            ->has('templates', 7)
            ->whereNot('accessTokens.0.last_used_at', null));
});
