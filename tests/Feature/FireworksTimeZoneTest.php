<?php

use App\Events\ControlValueUpdated;
use App\Models\OverlayControl;
use App\Models\OverlayTemplate;
use App\Models\User;
use App\Services\FireworksTimeZone;
use App\Services\Recipes\RecipeInstaller;
use App\Support\OverlayMarkdown;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Event;

uses(DatabaseTransactions::class);

/**
 * "Midnight in" on the Fireworks Overlay ends when the streamer said it would.
 * Ending it early would put someone's New Year countdown an hour off, so both
 * sides of every end are pinned here.
 */
function fireworksPlace(string $place, string $stay, string $since): OverlayControl
{
    $template = OverlayTemplate::factory()->create([
        'owner_id' => User::factory()->create(['twitch_id' => (string) fake()->unique()->randomNumber(9)])->id,
        'type' => 'static',
    ]);
    $row = fn (string $key, string $value) => OverlayControl::create([
        'overlay_template_id' => $template->id,
        'user_id' => $template->owner_id,
        'key' => $key,
        'label' => $key,
        'type' => 'text',
        'value' => $value,
        'sort_order' => 0,
    ]);

    $control = $row('time_zone', $place);
    $other = $row('time_zone_for', $stay);
    OverlayControl::whereIn('id', [$control->id, $other->id])->update(['updated_at' => CarbonImmutable::parse($since)]);

    return $control->refresh();
}

it('keeps the place through New Year\'s Day and ends it as January 2nd begins there', function () {
    $madrid = fireworksPlace('Europe/Madrid', 'new_year', '2026-12-31 12:00:00');
    $service = app(FireworksTimeZone::class);

    foreach (['2026-12-31 22:59:00', '2026-12-31 23:30:00', '2027-01-01 22:59:59'] as $during) {
        $this->travelTo(CarbonImmutable::parse($during));
        $service->endExpired();
        expect($madrid->refresh()->value)->toBe('Europe/Madrid');
    }

    $this->travelTo(CarbonImmutable::parse('2027-01-01 23:00:00'));
    $service->endExpired();
    expect($madrid->refresh()->value)->toBe('local');
});

it('works out the end of every stay', function (string $place, string $stay, string $since, ?string $end) {
    expect(FireworksTimeZone::endsAt($place, $stay, CarbonImmutable::parse($since))?->utc()->toDateTimeString())->toBe($end);
})->with([
    'new year, picked in the summer' => ['Europe/Madrid', 'new_year', '2026-07-01 10:00:00', '2027-01-01 23:00:00'],
    'new year, picked on January 1st there' => ['Europe/Madrid', 'new_year', '2026-12-31 23:30:00', '2027-01-01 23:00:00'],
    'new year, picked just after it was over' => ['Europe/Madrid', 'new_year', '2027-01-01 23:00:00', '2028-01-01 23:00:00'],
    'new year, west of UTC' => ['America/Los_Angeles', 'new_year', '2026-12-30 10:00:00', '2027-01-02 08:00:00'],
    'three days' => ['Europe/Madrid', '3_days', '2026-12-30 10:00:00', '2027-01-02 10:00:00'],
    'a week' => ['Europe/Madrid', '1_week', '2026-12-30 10:00:00', '2027-01-06 10:00:00'],
    'two weeks' => ['Europe/Madrid', '2_weeks', '2026-12-30 10:00:00', '2027-01-13 10:00:00'],
    'a month' => ['Europe/Madrid', '1_month', '2026-12-30 10:00:00', '2027-01-29 10:00:00'],
    'until changed' => ['Europe/Madrid', 'always', '2026-12-30 10:00:00', null],
    'a stay it does not know' => ['Europe/Madrid', 'later', '2026-12-30 10:00:00', null],
]);

it('counts from the last change to either setting', function () {
    $place = fireworksPlace('Europe/Madrid', '1_week', '2026-12-01 10:00:00');
    OverlayControl::where('overlay_template_id', $place->overlay_template_id)->where('key', 'time_zone_for')
        ->update(['updated_at' => CarbonImmutable::parse('2026-12-28 10:00:00')]);

    $this->travelTo(CarbonImmutable::parse('2026-12-31 22:00:00'));
    app(FireworksTimeZone::class)->endExpired();
    expect($place->refresh()->value)->toBe('Europe/Madrid');

    $this->travelTo(CarbonImmutable::parse('2027-01-04 10:00:01'));
    app(FireworksTimeZone::class)->endExpired();
    expect($place->refresh()->value)->toBe('local');
});

it('tells the overlay once, and leaves everything without an end alone', function () {
    Event::fake([ControlValueUpdated::class]);
    $over = fireworksPlace('Europe/Madrid', '3_days', '2026-12-01 10:00:00');
    $always = fireworksPlace('Asia/Tokyo', 'always', '2026-12-01 10:00:00');
    // Version 4 had no "For how long?".
    $version4 = fireworksPlace('Asia/Tokyo', '3_days', '2026-12-01 10:00:00');
    OverlayControl::where('overlay_template_id', $version4->overlay_template_id)->where('key', 'time_zone_for')->delete();

    $this->travelTo(CarbonImmutable::parse('2026-12-20 10:00:00'));
    app(FireworksTimeZone::class)->endExpired();
    app(FireworksTimeZone::class)->endExpired();

    expect($always->refresh()->value)->toBe('Asia/Tokyo')
        ->and($version4->refresh()->value)->toBe('Asia/Tokyo');
    Event::assertDispatchedTimes(ControlValueUpdated::class, 1);
    Event::assertDispatched(ControlValueUpdated::class, fn ($e) => $e->overlaySlug === $over->template->slug
        && $e->key === 'time_zone'
        && $e->value === 'local'
        && $e->broadcasterId === $over->template->owner->twitch_id);
});

it('knows every stay the overlay offers', function () {
    $document = OverlayMarkdown::parse(file_get_contents(RecipeInstaller::directoryFor('fireworks-overlay').DIRECTORY_SEPARATOR.'fireworks.md'));
    $control = collect($document['controls'])->firstWhere('key', FireworksTimeZone::STAY_KEY);

    expect($control['value'])->toBe('new_year')
        ->and(collect($control['config']['choices'])->pluck('value')->all())
        ->toEqualCanonicalizing(['new_year', ...array_keys(FireworksTimeZone::DAYS), 'always']);
});

it('is on the schedule every hour', function () {
    $event = collect(app(Schedule::class)->events())->first(fn ($e) => $e->description === 'fireworks:end-time-zones');

    expect($event)->not->toBeNull()
        ->and($event->expression)->toBe('0 * * * *');
});
