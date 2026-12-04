<?php

use App\Models\OverlayControl;
use App\Models\OverlayRevision;
use App\Models\OverlayTemplate;
use App\Models\User;
use App\Services\Revisions\OverlayRevisions;
use App\Services\Revisions\RevisionRestore;
use Illuminate\Foundation\Testing\DatabaseTransactions;

uses(DatabaseTransactions::class);

/**
 * Restore, WordPress style: everything the streamer made to the overlay at
 * that moment comes back (code, their values, the control list), live data is
 * never touched, a snapshot is written first and the restore is a revision of
 * its own. See docs/private/product-versioning.md, section 8.
 */
function restoreUser(): User
{
    return User::factory()->create([
        'twitch_id' => (string) fake()->unique()->randomNumber(9),
        'twitch_data' => ['login' => 'restorer'.fake()->unique()->randomNumber(5)],
    ]);
}

function restoreControl(OverlayTemplate $template, array $attributes): OverlayControl
{
    return OverlayControl::factory()->create([
        'overlay_template_id' => $template->id,
        'user_id' => $template->owner_id,
        'source' => null,
        'source_managed' => false,
        'config' => null,
        ...$attributes,
    ]);
}

/**
 * Version A: html A, a text control `greeting` = hello, a `mood` knob, and a
 * `hits` counter. Recorded as one revision, which is returned.
 *
 * @return array{0: OverlayTemplate, 1: OverlayRevision}
 */
function overlayAtVersionA(): array
{
    $template = OverlayTemplate::factory()->create([
        'owner_id' => restoreUser()->id,
        'type' => 'static',
        'html' => '<p class="a">[[[c:greeting]]]</p>',
        'css' => '.a { color: red; }',
        'metadata' => null,
    ]);
    restoreControl($template, ['key' => 'greeting', 'label' => 'Greeting', 'type' => 'text', 'value' => 'hello']);
    restoreControl($template, ['key' => 'mood', 'label' => 'Mood', 'type' => 'text', 'value' => 'calm']);
    restoreControl($template, ['key' => 'hits', 'label' => 'Hits', 'type' => 'counter', 'value' => '3']);
    app(OverlayRevisions::class)->flush();

    return [$template, $template->revisions()->latest('id')->sole()];
}

function controlValue(OverlayTemplate $template, string $key): ?string
{
    return OverlayControl::where('overlay_template_id', $template->id)->where('key', $key)->value('value');
}

/** Version B, as the streamer would make it: new code, mood gone, a new control, other values. */
function changeToVersionB(OverlayTemplate $template): void
{
    $template->update(['html' => '<p class="b">broken</p>', 'css' => '.b {']);
    OverlayControl::where('overlay_template_id', $template->id)->where('key', 'mood')->first()->delete();
    restoreControl($template, ['key' => 'extra', 'label' => 'Extra', 'type' => 'text', 'value' => 'new']);
    OverlayControl::where('overlay_template_id', $template->id)->where('key', 'greeting')->first()->update(['value' => 'goodbye']);
    app(OverlayRevisions::class)->flush();
}

it('brings back the code, the values and the control list', function () {
    [$template, $versionA] = overlayAtVersionA();
    changeToVersionB($template);

    $this->actingAs($template->owner)
        ->post(route('templates.revisions.restore', [$template, $versionA]), ['compiled_css' => '.compiled{}'])
        ->assertRedirect(route('templates.edit', $template));

    $template->refresh();
    $keys = OverlayControl::where('overlay_template_id', $template->id)->orderBy('key')->pluck('key')->all();

    expect($template->html)->toBe('<p class="a">[[[c:greeting]]]</p>')
        ->and($template->css)->toBe('.a { color: red; }')
        ->and($template->compiled_css)->toBe('.compiled{}')
        ->and($template->template_tags)->toContain('c:greeting')
        ->and($keys)->toBe(['greeting', 'hits', 'mood'])
        ->and(controlValue($template, 'greeting'))->toBe('hello')
        ->and(controlValue($template, 'mood'))->toBe('calm');
});

it('never touches a live value: a counter keeps its count, and one added since is not deleted', function () {
    [$template, $versionA] = overlayAtVersionA();
    OverlayControl::where('overlay_template_id', $template->id)->where('key', 'hits')->first()->update(['value' => '42']);
    restoreControl($template, ['key' => 'later', 'label' => 'Later', 'type' => 'counter', 'value' => '7']);
    app(OverlayRevisions::class)->flush();

    app(RevisionRestore::class)->restore($template, $versionA, null);

    expect(controlValue($template, 'hits'))->toBe('42')
        ->and(controlValue($template, 'later'))->toBe('7');
});

it('brings a deleted counter back at its starting value, never an old count', function () {
    [$template, $versionA] = overlayAtVersionA();
    OverlayControl::where('overlay_template_id', $template->id)->where('key', 'hits')->first()->delete();
    app(OverlayRevisions::class)->flush();

    app(RevisionRestore::class)->restore($template, $versionA, null);

    expect(controlValue($template, 'hits'))->toBe('0');
});

it('keeps a running timer running', function () {
    [$template] = overlayAtVersionA();
    $timer = restoreControl($template, ['key' => 'uptime', 'label' => 'Uptime', 'type' => 'timer', 'config' => ['mode' => 'countup']]);
    app(OverlayRevisions::class)->flush();
    $withTimer = $template->revisions()->latest('id')->first();

    $startedAt = now()->subMinutes(5)->toIso8601String();
    $timer->update(['config' => ['mode' => 'countup', 'running' => true, 'started_at' => $startedAt, 'offset_seconds' => 0]]);
    $template->update(['html' => '<p>later</p>']);
    app(OverlayRevisions::class)->flush();

    app(RevisionRestore::class)->restore($template, $withTimer, null);

    expect($timer->fresh()->config)->toMatchArray(['mode' => 'countup', 'running' => true, 'started_at' => $startedAt]);
});

it('writes a snapshot first when values changed since the latest revision, and the restore as its own revision', function () {
    [$template, $versionA] = overlayAtVersionA();
    changeToVersionB($template);
    OverlayControl::where('overlay_template_id', $template->id)->where('key', 'extra')->first()->update(['value' => 'tweaked']);
    app(OverlayRevisions::class)->flush();

    app(RevisionRestore::class)->restore($template, $versionA, null);

    $authors = $template->revisions()->orderBy('id')->pluck('author')->all();
    $snapshot = $template->revisions()->where('author', 'snapshot')->sole();

    expect($authors)->toBe(['streamer', 'streamer', 'snapshot', 'restore'])
        ->and(collect($snapshot->controls)->firstWhere('key', 'extra')['value'])->toBe('tweaked');
});

it('skips the snapshot when nothing changed since the latest revision', function () {
    [$template, $versionA] = overlayAtVersionA();
    changeToVersionB($template);

    app(RevisionRestore::class)->restore($template, $versionA, null);

    expect($template->revisions()->orderBy('id')->pluck('author')->all())->toBe(['streamer', 'streamer', 'restore']);
});

it('undoes a restore by restoring the revision before it', function () {
    [$template, $versionA] = overlayAtVersionA();
    changeToVersionB($template);
    $versionB = $template->revisions()->latest('id')->first();

    app(RevisionRestore::class)->restore($template, $versionA, null);
    app(RevisionRestore::class)->restore($template, $versionB, null);

    $template->refresh();
    expect($template->html)->toBe('<p class="b">broken</p>')
        ->and(OverlayControl::where('overlay_template_id', $template->id)->orderBy('key')->pluck('key')->all())->toBe(['extra', 'greeting', 'hits'])
        ->and(controlValue($template, 'greeting'))->toBe('goodbye');
});

it('takes the edited flag of the revision it restores', function () {
    [$template] = overlayAtVersionA();
    $clean = OverlayRevision::create([
        ...collect($template->revisions()->latest('id')->first()->getAttributes())->except(['id', 'created_at'])->all(),
        'author' => 'install',
        'edited' => false,
        'controls' => $template->revisions()->latest('id')->first()->controls,
    ]);
    changeToVersionB($template);

    $restored = app(RevisionRestore::class)->restore($template, $clean, null);

    expect($restored->author)->toBe('restore')
        ->and($restored->edited)->toBeFalse();
});

it('brings back a Builder overlay\'s layout with its code', function () {
    [$template] = overlayAtVersionA();
    $template->update(['metadata' => ['builder' => ['blocks' => [['id' => 'one']]]]]);
    app(OverlayRevisions::class)->flush();
    $withLayout = $template->revisions()->latest('id')->first();

    $template->update(['metadata' => ['builder' => ['blocks' => []]], 'html' => '<p>moved</p>']);
    app(OverlayRevisions::class)->flush();

    app(RevisionRestore::class)->restore($template, $withLayout, null);

    expect($template->fresh()->metadata)->toBe(['builder' => ['blocks' => [['id' => 'one']]]]);
});

it('lists the history newest first and marks the state the overlay is in now', function () {
    [$template, $versionA] = overlayAtVersionA();
    changeToVersionB($template);

    $response = $this->actingAs($template->owner)->getJson(route('templates.revisions.index', $template))->assertOk();

    expect($response->json('revisions.*.author'))->toBe(['streamer', 'streamer'])
        ->and($response->json('revisions.0.is_current'))->toBeTrue()
        ->and($response->json('revisions.1.is_current'))->toBeFalse()
        ->and($response->json('revisions.1.id'))->toBe($versionA->id)
        ->and($response->json('revisions.1.controls_count'))->toBe(3);

    $this->actingAs($template->owner)->getJson(route('templates.revisions.show', [$template, $versionA]))
        ->assertOk()
        ->assertJsonPath('html', '<p class="a">[[[c:greeting]]]</p>');
});

it('is the owner\'s alone, and a revision only restores onto its own overlay', function () {
    [$template, $versionA] = overlayAtVersionA();
    [$other] = overlayAtVersionA();

    $this->actingAs(restoreUser())->getJson(route('templates.revisions.index', $template))->assertForbidden();
    $this->actingAs(restoreUser())->post(route('templates.revisions.restore', [$template, $versionA]))->assertForbidden();
    $this->actingAs($other->owner)->post(route('templates.revisions.restore', [$other, $versionA]))->assertNotFound();
});
