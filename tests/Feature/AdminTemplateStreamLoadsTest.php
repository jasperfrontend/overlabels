<?php

use App\Models\OverlayAccessLog;
use App\Models\OverlayAccessToken;
use App\Models\OverlayTemplate;
use App\Models\User;
use App\Support\ProductDesigner;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

uses(DatabaseTransactions::class);

function loadsUser(array $attrs = []): User
{
    return User::factory()->create(array_merge([
        'twitch_id' => (string) fake()->unique()->randomNumber(9),
    ], $attrs));
}

function loadsToken(User $user, bool $designer = false): OverlayAccessToken
{
    return OverlayAccessToken::create([
        'user_id' => $user->id,
        'name' => 'OBS',
        'token_hash' => hash('sha256', Str::random(40)),
        'token_prefix' => Str::lower(Str::random(8)),
        'is_active' => true,
        'metadata' => $designer ? ['purpose' => ProductDesigner::TOKEN_PURPOSE] : null,
    ]);
}

function logLoads(OverlayAccessToken $token, string $slug, int $times): void
{
    foreach (range(1, $times) as $_) {
        OverlayAccessLog::create(['token_id' => $token->id, 'template_slug' => $slug, 'accessed_at' => now()]);
    }
}

test('the admin templates list counts stream loads from overlay links, not the designer preview', function () {
    $owner = loadsUser();
    $used = OverlayTemplate::factory()->create(['owner_id' => $owner->id, 'is_public' => false, 'view_count' => 0]);
    $unused = OverlayTemplate::factory()->create(['owner_id' => $owner->id, 'is_public' => false, 'view_count' => 0]);

    logLoads(loadsToken($owner), $used->slug, 3);
    logLoads(loadsToken($owner, designer: true), $used->slug, 5);
    logLoads(loadsToken($owner, designer: true), $unused->slug, 2);

    $this->actingAs(loadsUser(['role' => 'admin']))
        ->get('/admin/templates?search='.$used->slug)
        ->assertInertia(fn (Assert $page) => $page
            ->where('rows.data.0.slug', $used->slug)
            ->where('rows.data.0.stream_loads', 3));

    $this->actingAs(loadsUser(['role' => 'admin']))
        ->get('/admin/templates?search='.$unused->slug)
        ->assertInertia(fn (Assert $page) => $page
            ->where('rows.data.0.slug', $unused->slug)
            ->where('rows.data.0.stream_loads', 0));
});

test('the admin template page shows the same stream loads and the last one', function () {
    $owner = loadsUser();
    $used = OverlayTemplate::factory()->create(['owner_id' => $owner->id, 'is_public' => false]);
    $unused = OverlayTemplate::factory()->create(['owner_id' => $owner->id, 'is_public' => false]);

    $this->travelTo(now()->startOfSecond()->subDay());
    logLoads(loadsToken($owner), $used->slug, 2);
    $this->travel(2)->hours();
    logLoads(loadsToken($owner), $used->slug, 1);
    $last = now()->toISOString();
    // A designer preview later on counts neither as a load nor as the last one.
    $this->travel(1)->hours();
    logLoads(loadsToken($owner, designer: true), $used->slug, 4);
    $this->travelBack();

    $admin = loadsUser(['role' => 'admin']);

    $this->actingAs($admin)->get('/admin/templates/'.$used->id)
        ->assertInertia(fn (Assert $page) => $page
            ->where('streamLoads', 3)
            ->where('lastStreamLoad', $last));

    $this->actingAs($admin)->get('/admin/templates/'.$unused->id)
        ->assertInertia(fn (Assert $page) => $page
            ->where('streamLoads', 0)
            ->where('lastStreamLoad', null));
});
