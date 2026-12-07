<?php

use App\Models\OverlayTemplate;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;

uses(DatabaseTransactions::class);

// /admin/templates through the shared admin table (AT2).

function templatesTableUser(array $attrs = []): User
{
    return User::factory()->create(array_merge([
        'twitch_id' => (string) fake()->unique()->randomNumber(9),
    ], $attrs));
}

function templatesTableRows($response): array
{
    return $response->viewData('page')['props']['rows']['data'];
}

test('the search finds a template by its owner, in any case', function () {
    $owner = templatesTableUser(['name' => 'AlbertIngmar']);
    OverlayTemplate::factory()->create(['owner_id' => $owner->id, 'name' => 'Albert overlay']);
    OverlayTemplate::factory()->create(['owner_id' => templatesTableUser()->id, 'name' => 'Someone else']);

    $rows = templatesTableRows($this->actingAs(templatesTableUser(['role' => 'admin']))->get('/admin/templates?search=albertingmar'));

    expect($rows)->toHaveCount(1)
        ->and($rows[0]['name'])->toBe('Albert overlay')
        ->and($rows[0]['owner_name'])->toBe('AlbertIngmar');
});

test('the search finds a template by its slug', function () {
    $template = OverlayTemplate::factory()->create(['owner_id' => templatesTableUser()->id, 'slug' => 'Zz-Unusual-Slug']);

    $rows = templatesTableRows($this->actingAs(templatesTableUser(['role' => 'admin']))->get('/admin/templates?search=zz-unusual'));

    expect(collect($rows)->pluck('id')->all())->toBe([$template->id]);
});

test('visibility filters public and private', function () {
    $owner = templatesTableUser(['name' => 'vis-owner-'.fake()->unique()->lexify('????')]);
    OverlayTemplate::factory()->create(['owner_id' => $owner->id, 'name' => 'the public one', 'is_public' => true]);
    OverlayTemplate::factory()->create(['owner_id' => $owner->id, 'name' => 'the private one', 'is_public' => false]);
    $admin = templatesTableUser(['role' => 'admin']);

    $public = templatesTableRows($this->actingAs($admin)->get("/admin/templates?search={$owner->name}&is_public=1"));
    $private = templatesTableRows($this->actingAs($admin)->get("/admin/templates?search={$owner->name}&is_public=0"));

    expect(collect($public)->pluck('name')->all())->toBe(['the public one'])
        ->and(collect($private)->pluck('name')->all())->toBe(['the private one']);
});

test('stream loads cannot be sorted on, the request falls back to newest first', function () {
    $owner = templatesTableUser(['name' => 'sl-owner-'.fake()->unique()->lexify('????')]);
    OverlayTemplate::factory()->create(['owner_id' => $owner->id, 'name' => 'older', 'created_at' => now()->subDays(2)]);
    OverlayTemplate::factory()->create(['owner_id' => $owner->id, 'name' => 'newer', 'created_at' => now()->subDay()]);

    $response = $this->actingAs(templatesTableUser(['role' => 'admin']))
        ->get("/admin/templates?search={$owner->name}&sort=stream_loads&dir=asc");

    expect(collect(templatesTableRows($response))->pluck('name')->all())->toBe(['newer', 'older'])
        ->and($response->viewData('page')['props']['table']['state']['sort'])->toBeNull();
});
