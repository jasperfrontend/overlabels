<?php

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;

uses(DatabaseTransactions::class);

/*
 * Every admin page that lists rows renders through the one admin table
 * (App\Support\AdminTable + components/admin/AdminTable.vue), so a page
 * cannot quietly go back to a hand-built table with no sort, filter or
 * search. A new admin list page belongs in this list.
 *
 * Deliberately not here: funnel and growth (charts), announcements, the
 * Twitch bot, lockdown and kits (not part of the rebuild, see
 * docs/private/archive/admin-lists-milestones.md).
 */
const ADMIN_TABLE_PAGES = [
    'admin.users.index' => 'admin/users/index',
    'admin.templates.index' => 'admin/templates/index',
    'admin.events.index' => 'admin/events/index',
    'admin.tokens.index' => 'admin/tokens/index',
    'admin.sessions.index' => 'admin/sessions/index',
    'admin.bans.index' => 'admin/bans/index',
    'admin.reports.index' => 'admin/reports/index',
    'admin.logs.index' => 'admin/logs/index',
    'admin.audit.index' => 'admin/audit/index',
    'admin.updates.index' => 'admin/updates/index',
    'admin.highlights.index' => 'admin/highlights/index',
    'admin.ducks.index' => 'admin/ducks/index',
    'admin.void-users.index' => 'admin/void-users/index',
    'admin.dormant-users.index' => 'admin/dormant-users/index',
    'admin.live.index' => 'admin/live/index',
];

test('every admin list page answers in the admin table shape', function (string $routeName, string $component) {
    $admin = User::factory()->create(['twitch_id' => (string) fake()->unique()->randomNumber(9), 'role' => 'admin']);

    $page = $this->actingAs($admin)->get(route($routeName))->assertOk()->viewData('page');

    expect($page['component'])->toBe($component)
        ->and($page['props'])->toHaveKeys(['rows', 'table'])
        ->and($page['props']['table'])->toHaveKeys(['url', 'columns', 'search', 'filters', 'toggles', 'ranges', 'state'])
        ->and($page['props']['table']['columns'])->not->toBeEmpty();
})->with(array_map(null, array_keys(ADMIN_TABLE_PAGES), array_values(ADMIN_TABLE_PAGES)));

test('every admin list page draws its rows with the AdminTable component', function (string $component) {
    $source = file_get_contents(resource_path("js/pages/{$component}.vue"));

    expect($source)->toContain("import AdminTable from '@/components/admin/AdminTable.vue'")
        ->and($source)->toContain('<AdminTable')
        ->and($source)->not->toContain('<table');
})->with(array_values(ADMIN_TABLE_PAGES));
