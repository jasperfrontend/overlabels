<?php

use App\Models\ExternalIntegration;
use App\Models\User;
use App\Services\GpsLivenessService;
use App\Services\MapSlugService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

uses(DatabaseTransactions::class);

/**
 * The public live map publishes position, speed and bearing only. Accuracy and
 * altitude are in every stored ping, nothing on the public map reads them, and
 * /help/your-data promises they are not published.
 */
it('publishes position, speed and bearing but never accuracy or altitude', function () {
    $user = User::factory()->create(['twitch_id' => (string) fake()->unique()->randomNumber(9)]);
    ExternalIntegration::factory()->create([
        'user_id' => $user->id,
        'service' => 'gps',
        'enabled' => true,
        'credentials' => Crypt::encryptString(json_encode(['token' => 'gps-test'])),
        'settings' => ['map_sharing_enabled' => true],
    ]);
    DB::table('external_events')->insert([
        'user_id' => $user->id,
        'service' => 'gps',
        'event_type' => 'location_update',
        'message_id' => 'gps-public-'.fake()->uuid(),
        'raw_payload' => json_encode(['lat' => 52.37, 'lon' => 4.9, 'spd' => 3.2, 'bearing' => 90, 'acc' => 4.5, 'alt' => 12.5]),
        'created_at' => now(),
    ]);

    $liveness = Mockery::mock(GpsLivenessService::class);
    $liveness->shouldReceive('isBroadcasting')->andReturnTrue();
    app()->instance(GpsLivenessService::class, $liveness);

    $slug = app(MapSlugService::class)->encode($user->twitch_id);

    $position = $this->getJson("/api/map/{$slug}/position")->assertOk()->json('position');

    expect($position)->toHaveKeys(['lat', 'lng', 'speed', 'bearing', 'timestamp'])
        ->and($position)->not->toHaveKey('accuracy')
        ->and($position)->not->toHaveKey('altitude');
});
