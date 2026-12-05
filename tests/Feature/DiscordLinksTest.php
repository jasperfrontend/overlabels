<?php

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\File;
use Inertia\Testing\AssertableInertia as Assert;

uses(DatabaseTransactions::class);

/**
 * Every Discord link on the site points at our own /discord page, and only that
 * page links the invite (config services.discord.invite). A stray click in the
 * app menu or a footer then opens a page, not the Discord app's join flow.
 */
it('keeps the invite in one place', function () {
    expect(config('services.discord.invite'))->toStartWith('https://discord.gg/');
});

it('links the invite from the /discord page', function () {
    $this->get('/discord')
        ->assertOk()
        ->assertSee('href="'.config('services.discord.invite').'"', false);
});

it('links the /discord page from the homepage promise list', function () {
    $this->get('/')
        ->assertOk()
        ->assertSee('Got questions?')
        ->assertSee('href="'.route('discord').'"', false)
        ->assertDontSee('discord.gg/', false);
});

it('shares the /discord page with every app page', function () {
    $user = User::factory()->create([
        'twitch_id' => (string) fake()->unique()->randomNumber(9),
        'twitch_data' => ['login' => 'discordlinks'.fake()->unique()->randomNumber(5)],
    ]);

    $this->actingAs($user)
        ->get('/products')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('discordUrl', route('discord')));
});

it('writes a Discord invite nowhere but the config', function () {
    $offenders = collect([app_path(), resource_path(), base_path('routes')])
        ->flatMap(fn (string $dir) => File::allFiles($dir))
        ->filter(fn ($file) => preg_match('#discord\.(gg|com/invite)/#i', $file->getContents()) === 1)
        ->map(fn ($file) => $file->getRelativePathname())
        ->values()
        ->all();

    expect($offenders)->toBe([]);
});
