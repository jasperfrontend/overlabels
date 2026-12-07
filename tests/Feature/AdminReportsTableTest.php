<?php

use App\Models\OverlayReport;
use App\Models\OverlayTemplate;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;

uses(DatabaseTransactions::class);

// /admin/reports through the shared admin table (AT7). AdminReportTest keeps the page's behaviour.

function reportsTableUser(array $attrs = []): User
{
    return User::factory()->create(array_merge([
        'twitch_id' => (string) fake()->unique()->randomNumber(9),
    ], $attrs));
}

function reportsTableTemplate(string $name): OverlayTemplate
{
    return OverlayTemplate::factory()->create([
        'owner_id' => reportsTableUser()->id,
        'type' => 'static',
        'is_public' => true,
        'name' => $name,
        'slug' => 'ovl-'.fake()->unique()->lexify('????????'),
    ]);
}

function reportsTableIds($response): array
{
    return collect($response->viewData('page')['props']['rows']['data'])->pluck('id')->all();
}

test('the search is case-insensitive and finds a report by its signed-in reporter', function () {
    $template = reportsTableTemplate('Quiet overlay');
    $byReason = OverlayReport::factory()->about($template)->create(['reason' => 'Uses STOLEN Artwork from someone']);
    $reporter = reportsTableUser(['name' => 'AlbertIngmar']);
    $byReporter = OverlayReport::factory()->about($template)->create(['reporter_user_id' => $reporter->id, 'reporter_email' => null]);
    $admin = reportsTableUser(['role' => 'admin']);

    expect(reportsTableIds($this->actingAs($admin)->get('/admin/reports?search=stolen artwork')))->toBe([$byReason->id])
        ->and(reportsTableIds($this->actingAs($admin)->get('/admin/reports?search=albertingmar')))->toBe([$byReporter->id]);
});

test('reports sort by when they were reviewed, and All shows open and read together', function () {
    $template = reportsTableTemplate('Zz sort overlay');
    $early = OverlayReport::factory()->about($template)->read()->create(['reviewed_at' => now()->subDays(3)]);
    $late = OverlayReport::factory()->about($template)->read()->create(['reviewed_at' => now()->subDay()]);
    $open = OverlayReport::factory()->about($template)->create();
    $admin = reportsTableUser(['role' => 'admin']);

    expect(reportsTableIds($this->actingAs($admin)->get('/admin/reports?search=zz sort overlay&status=read&sort=reviewed_at&dir=desc')))->toBe([$late->id, $early->id])
        ->and(reportsTableIds($this->actingAs($admin)->get('/admin/reports?search=zz sort overlay&status=all')))->toHaveCount(3)
        ->and(reportsTableIds($this->actingAs($admin)->get('/admin/reports?search=zz sort overlay')))->toBe([$open->id]);
});
