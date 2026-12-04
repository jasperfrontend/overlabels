<?php

use App\Models\OverlayControl;
use App\Models\OverlayRevision;
use App\Models\OverlayTemplate;
use App\Models\RecipeInstance;
use App\Models\User;
use App\Services\Recipes\RecipeCatalog;
use App\Services\Recipes\RecipeInstaller;
use App\Services\Revisions\OverlayRevisions;
use App\Services\UserDeletionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;

uses(DatabaseTransactions::class);

/**
 * Every overlay keeps a history (overlay_revisions). The models report what a
 * unit of work touched; one revision per overlay is recorded at its end. Who
 * wrote it decides `edited`: a product install is not the streamer's edit, a
 * code save is. A value change is never a revision, and a live value (a
 * counter, a timer, anything a service feeds) is never stored in one.
 * See docs/private/product-versioning.md, sections 4.2, 4.3 and 8a.
 */
function revisionUser(): User
{
    return User::factory()->create([
        'twitch_id' => (string) fake()->unique()->randomNumber(9),
        'twitch_data' => ['login' => 'revtester'.fake()->unique()->randomNumber(5)],
    ]);
}

/** A plain static overlay with one text control, its first revision already recorded. */
function revisionOverlay(User $user): OverlayTemplate
{
    $template = OverlayTemplate::factory()->create(['owner_id' => $user->id, 'type' => 'static', 'html' => '<p>[[[c:greeting]]]</p>', 'css' => '']);
    OverlayControl::factory()->create([
        'overlay_template_id' => $template->id,
        'user_id' => $user->id,
        'key' => 'greeting',
        'label' => 'Greeting',
        'type' => 'text',
        'value' => 'hello',
        'source' => null,
        'source_managed' => false,
    ]);
    app(OverlayRevisions::class)->flush();

    return $template;
}

it('gives every overlay of every product one install revision, not edited, based on its version', function () {
    $catalog = app(RecipeCatalog::class);
    $installer = app(RecipeInstaller::class);

    foreach ($catalog->all() as $slug => $manifest) {
        if (($manifest['installs']['overlays'] ?? []) === []) {
            continue;
        }

        $user = revisionUser();
        $recipe = $catalog->sync($manifest);
        $instance = $installer->install($recipe, $user, RecipeInstance::instanceSlugFrom($slug));
        app(OverlayRevisions::class)->flush();

        foreach ($instance->primitive_map['overlays'] as $ref => $templateId) {
            $revisions = OverlayRevision::where('overlay_template_id', $templateId)->get();

            expect($revisions)->toHaveCount(1, "{$slug} / {$ref}")
                ->and($revisions[0]->author)->toBe('install')
                ->and($revisions[0]->edited)->toBeFalse()
                ->and($revisions[0]->productVersion?->overlay_ref)->toBe($ref, "{$slug} / {$ref} has no base version");
        }
    }
});

/**
 * The page does more than the installer (Duck'n Quack's settings row, the
 * funnel, the setup steps). None of it may leave a streamer revision behind,
 * or every fresh install would read as edited and never upgrade in place.
 */
it('leaves every product installed through its page unedited', function () {
    foreach (app(RecipeCatalog::class)->listed() as $slug => $manifest) {
        if (($manifest['installs']['overlays'] ?? []) === []) {
            continue;
        }

        $user = revisionUser();
        $this->actingAs($user)->post("/products/{$slug}/install")->assertRedirect();

        $instance = RecipeInstance::where('user_id', $user->id)->first();
        expect($instance)->not->toBeNull("{$slug} did not install through its page");

        foreach ($instance->primitive_map['overlays'] as $ref => $templateId) {
            expect(OverlayTemplate::find($templateId)->revisions()->latest('id')->first())
                ->author->toBe('install', "{$slug} / {$ref}")
                ->edited->toBeFalse();
        }
    }
});

it('records one streamer revision for a code save, marked edited', function () {
    $user = revisionUser();
    $template = revisionOverlay($user);

    $this->actingAs($user)
        ->put(route('templates.update', $template), ['html' => '<p>changed [[[c:greeting]]]</p>'])
        ->assertSessionHasNoErrors();

    $latest = $template->revisions()->latest('id')->first();
    expect($template->revisions()->count())->toBe(2)
        ->and($latest->author)->toBe('streamer')
        ->and($latest->edited)->toBeTrue()
        ->and($latest->html)->toBe('<p>changed [[[c:greeting]]]</p>');
});

it('records nothing for a save that changes no source', function () {
    $user = revisionUser();
    $template = revisionOverlay($user);

    $this->actingAs($user)
        ->put(route('templates.update', $template), ['name' => 'A new name', 'html' => $template->html])
        ->assertSessionHasNoErrors();

    expect($template->revisions()->count())->toBe(1);
});

it('records adding, redefining and removing a control', function () {
    $user = revisionUser();
    $template = revisionOverlay($user);
    $this->actingAs($user);

    $this->postJson("/templates/{$template->id}/controls", ['key' => 'accent', 'label' => 'Accent', 'type' => 'color', 'value' => '#ffffff'])
        ->assertCreated();
    expect($template->revisions()->count())->toBe(2)
        ->and(collect($template->revisions()->latest('id')->first()->controls)->pluck('key')->all())->toBe(['greeting', 'accent']);

    $accent = OverlayControl::where('overlay_template_id', $template->id)->where('key', 'accent')->sole();
    $this->putJson("/templates/{$template->id}/controls/{$accent->id}", ['label' => 'Accent colour'])->assertOk();
    expect($template->revisions()->count())->toBe(3);

    $this->deleteJson("/templates/{$template->id}/controls/{$accent->id}")->assertOk();
    expect($template->revisions()->count())->toBe(4)
        ->and($template->revisions()->latest('id')->first())->edited->toBeTrue();
});

it('records nothing when only a value changes', function () {
    $user = revisionUser();
    $template = revisionOverlay($user);
    $greeting = OverlayControl::where('overlay_template_id', $template->id)->sole();

    $this->actingAs($user)
        ->postJson("/templates/{$template->id}/controls/{$greeting->id}/value", ['value' => 'goodbye'])
        ->assertOk();

    expect($template->revisions()->count())->toBe(1);
});

it('records nothing when a timer starts and stops, and never stores a live value', function () {
    $user = revisionUser();
    $template = revisionOverlay($user);
    $this->actingAs($user);

    $this->postJson("/templates/{$template->id}/controls", ['key' => 'deaths', 'label' => 'Deaths', 'type' => 'counter', 'value' => '41'])
        ->assertCreated();
    $this->postJson("/templates/{$template->id}/controls", ['key' => 'uptime', 'label' => 'Uptime', 'type' => 'timer', 'config' => ['mode' => 'countup']])
        ->assertCreated();
    $count = $template->revisions()->count();

    $timer = OverlayControl::where('overlay_template_id', $template->id)->where('key', 'uptime')->sole();
    $timer->update(['config' => array_merge($timer->config ?? [], ['running' => true, 'started_at' => now()->toIso8601String()])]);
    app(OverlayRevisions::class)->flush();

    $controls = collect($template->revisions()->latest('id')->first()->controls)->keyBy('key');
    expect($template->revisions()->count())->toBe($count)
        ->and($controls['greeting'])->toHaveKey('value', 'hello')
        ->and($controls['deaths'])->not->toHaveKey('value')
        ->and($controls['uptime'])->not->toHaveKey('value');
});

it('goes with its overlay and with the account', function () {
    $user = revisionUser();
    $one = revisionOverlay($user);
    $two = revisionOverlay($user);

    $one->delete();
    expect(OverlayRevision::where('overlay_template_id', $one->id)->count())->toBe(0)
        ->and(OverlayRevision::where('overlay_template_id', $two->id)->count())->toBe(1);

    app(UserDeletionService::class)->eraseAccount($user->fresh());
    expect(OverlayRevision::where('overlay_template_id', $two->id)->count())->toBe(0);
});

it('records nothing for work that throws', function () {
    $user = revisionUser();
    $template = revisionOverlay($user);

    expect(fn () => app(OverlayRevisions::class)->as('upgrade', function () use ($template) {
        $template->update(['html' => '<p>half done</p>']);

        throw new RuntimeException('boom');
    }))->toThrow(RuntimeException::class);

    expect($template->revisions()->where('author', 'upgrade')->count())->toBe(0);
});

it('shows the revision count on the admin template page', function () {
    $user = revisionUser();
    $template = revisionOverlay($user);
    $admin = User::factory()->create(['role' => 'admin']);

    $this->actingAs($admin)
        ->get("/admin/templates/{$template->id}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('revisionsCount', 1));
});
