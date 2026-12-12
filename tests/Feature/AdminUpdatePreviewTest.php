<?php

use App\Models\Update;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Queue;

uses(DatabaseTransactions::class);

// The admin form's Preview: the form parked in the cache, drawn by the public
// post page, never written to `updates` and never notifying anyone.

function previewAdmin(): User
{
    return User::factory()->create(['twitch_id' => (string) fake()->unique()->randomNumber(9), 'role' => 'admin']);
}

function previewForm(array $overrides = []): array
{
    return array_merge([
        'title' => 'Christmas Roundup preview',
        'slug' => 'christmas-roundup-preview',
        'tags' => ['highlights', 'roundup'],
        'excerpt' => 'A short excerpt.',
        'body' => "---\nroute: products.index\nlabel: Browse products\n---\n\n## Hello\n\nThe body.",
        'compiled_css' => '.text-cyan-400{color:cyan}',
        'published_at' => '2026-12-24T18:00:00Z',
    ], $overrides);
}

test('a preview renders the public post page from the form without saving a post or notifying anyone', function () {
    Queue::fake();
    $admin = previewAdmin();
    $before = Update::count();

    $stored = $this->actingAs($admin)->postJson(route('admin.updates.preview.store'), previewForm())
        ->assertOk()
        ->json();

    expect($stored['key'])->toMatch('/^[A-Za-z0-9]{40}$/')
        ->and($stored['url'])->toBe(route('admin.updates.preview', $stored['key']));

    $response = $this->actingAs($admin)->get($stored['url'])->assertOk();
    $props = $response->viewData('page')['props'];

    expect($response->viewData('page')['component'])->toBe('updates/show')
        ->and($props['preview'])->toBeTrue()
        ->and($props['update']['title'])->toBe('Christmas Roundup preview')
        ->and($props['update']['tags'])->toBe(['highlights', 'roundup'])
        ->and($props['update']['compiled_css'])->toBe('.text-cyan-400{color:cyan}')
        // The CTA frontmatter is stripped, as on the public page.
        ->and($props['update']['body'])->not->toContain('route: products.index')
        ->and($props['update']['body'])->toContain('## Hello')
        ->and(Update::count())->toBe($before);

    $response->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    Queue::assertNothingPushed();
});

test('sending the key back updates the same preview link', function () {
    $admin = previewAdmin();

    $first = $this->actingAs($admin)->postJson(route('admin.updates.preview.store'), previewForm())->json();
    $second = $this->actingAs($admin)->postJson(route('admin.updates.preview.store'), previewForm([
        'key' => $first['key'],
        'title' => 'Second draft',
    ]))->json();

    expect($second['key'])->toBe($first['key']);

    $title = $this->actingAs($admin)->get($second['url'])->viewData('page')['props']['update']['title'];

    expect($title)->toBe('Second draft');
});

test('a half-filled form still previews', function () {
    $admin = previewAdmin();

    $url = $this->actingAs($admin)->postJson(route('admin.updates.preview.store'), [
        'body' => 'Only a body so far.',
    ])->assertOk()->json('url');

    $this->actingAs($admin)->get($url)->assertOk();
});

test('an unknown or expired preview key is a 404', function () {
    $this->actingAs(previewAdmin())
        ->get(route('admin.updates.preview', str_repeat('a', 40)))
        ->assertNotFound();
});

test('previews are admin-only, both creating and opening one', function () {
    $url = $this->actingAs(previewAdmin())->postJson(route('admin.updates.preview.store'), previewForm())->json('url');

    $streamer = User::factory()->create(['twitch_id' => (string) fake()->unique()->randomNumber(9)]);

    $this->actingAs($streamer)->postJson(route('admin.updates.preview.store'), previewForm())->assertNotFound();
    $this->actingAs($streamer)->get($url)->assertNotFound();

    auth()->logout();
    $this->get($url)->assertNotFound();
});
