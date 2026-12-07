<?php

use App\Models\DashboardHighlight;
use App\Models\Update;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;

uses(DatabaseTransactions::class);

// /admin/updates and /admin/highlights through the shared admin table (AT9).

function updatesTableAdmin(): User
{
    return User::factory()->create(['twitch_id' => (string) fake()->unique()->randomNumber(9), 'role' => 'admin']);
}

function updatesTablePost(string $title, string $slug, string $publishedAt): Update
{
    return Update::create(['title' => $title, 'slug' => $slug, 'body' => 'Body text.', 'published_at' => $publishedAt]);
}

test('updates are searched by title or slug and sort by title, without sending the body', function () {
    $beta = updatesTablePost('Zq Beta release notes', 'zq-beta', '2026-03-01 10:00:00');
    $alpha = updatesTablePost('Zq Alpha release notes', 'zq-alpha', '2026-04-01 10:00:00');
    updatesTablePost('Something else', 'unrelated-post', '2026-05-01 10:00:00');

    $response = $this->actingAs(updatesTableAdmin())->get('/admin/updates?search=ZQ&sort=title&dir=asc');
    $rows = $response->viewData('page')['props']['rows']['data'];

    expect(collect($rows)->pluck('id')->all())->toBe([$alpha->id, $beta->id])
        ->and($rows[0])->not->toHaveKey('body')
        ->and(collect($this->actingAs(updatesTableAdmin())->get('/admin/updates?search=zq-beta')->viewData('page')['props']['rows']['data'])->pluck('id')->all())
        ->toBe([$beta->id]);
});

test('highlights come on one page, in dashboard order', function () {
    DashboardHighlight::query()->delete();
    foreach (range(1, 30) as $i) {
        DashboardHighlight::create([
            'body' => "Highlight {$i}",
            'link_url' => '/lists',
            'link_label' => 'Lists',
            'sort_order' => 1000 - $i,
            'enabled' => true,
        ]);
    }

    // A tie on sort_order: the dashboard shows the older one first, so this list does too.
    $tieFirst = DashboardHighlight::create(['body' => 'Tie A', 'link_url' => '/lists', 'link_label' => 'Lists', 'sort_order' => 5000, 'enabled' => true]);
    $tieSecond = DashboardHighlight::create(['body' => 'Tie B', 'link_url' => '/lists', 'link_label' => 'Lists', 'sort_order' => 5000, 'enabled' => true]);

    $rows = $this->actingAs(updatesTableAdmin())->get('/admin/highlights')->viewData('page')['props']['rows'];

    expect($rows['last_page'])->toBe(1)
        ->and($rows['data'])->toHaveCount(32)
        ->and($rows['data'][0]['body'])->toBe('Highlight 30')
        ->and($rows['data'][29]['body'])->toBe('Highlight 1')
        ->and([$rows['data'][30]['id'], $rows['data'][31]['id']])->toBe([$tieFirst->id, $tieSecond->id]);
});
