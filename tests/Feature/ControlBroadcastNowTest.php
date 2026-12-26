<?php

use App\Events\ControlValueUpdated;
use App\Models\OverlayControl;
use App\Models\OverlayTemplate;
use App\Models\User;
use Illuminate\Broadcasting\Broadcasters\Broadcaster;
use Illuminate\Broadcasting\BroadcastException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;

uses(DatabaseTransactions::class);

function handSetControl(): array
{
    $user = User::factory()->create();
    $template = OverlayTemplate::factory()->create(['owner_id' => $user->id]);
    $control = OverlayControl::factory()->create([
        'user_id' => $user->id,
        'overlay_template_id' => $template->id,
        'key' => 'greeting',
        'type' => 'text',
        'value' => 'hello',
        'source' => null,
        'source_managed' => false,
    ]);

    return [$user, $template, $control];
}

it('broadcasts a hand-made change without waiting for the queue', function () {
    [$user, $template, $control] = handSetControl();
    Event::fake([ControlValueUpdated::class]);

    $this->actingAs($user)
        ->postJson("/templates/{$template->id}/controls/{$control->id}/value", ['value' => 'bye'])
        ->assertOk();

    Event::assertDispatched(ControlValueUpdated::class, fn (ControlValueUpdated $e) => $e->shouldBroadcastNow());
});

it('queues every other change', function () {
    Queue::fake();

    ControlValueUpdated::dispatch('slug', 'greeting', 'text', 'bye', '123');

    Queue::assertCount(1);
});

it('keeps the save when the live connection is down', function () {
    [$user, $template, $control] = handSetControl();

    Broadcast::extend('down', fn () => new class extends Broadcaster
    {
        public function auth($request) {}

        public function validAuthenticationResponse($request, $result) {}

        public function broadcast(array $channels, $event, array $payload = [])
        {
            throw new BroadcastException('Reverb is down');
        }
    });
    config(['broadcasting.default' => 'down', 'broadcasting.connections.down' => ['driver' => 'down']]);

    $this->actingAs($user)
        ->postJson("/templates/{$template->id}/controls/{$control->id}/value", ['value' => 'bye'])
        ->assertOk();

    expect($control->fresh()->value)->toBe('bye');
});
