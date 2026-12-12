<?php

use App\Models\ExternalIntegration;
use App\Models\StreamState;
use App\Models\User;
use App\Services\ChatArt\ChatArtGate;
use App\Services\ChatArt\ChatArtService;
use Illuminate\Foundation\Testing\DatabaseTransactions;

uses(DatabaseTransactions::class);

/**
 * The gate itself, which every other chat art test fakes: chat can play only
 * while the stream is confidently live or Test mode is on, AND an OBS copy of
 * the overlay is on its Reverb channel. The Reverb question is stubbed here;
 * the rule around it is what is pinned.
 */
function chatArtGateWith(bool $onScreen): ChatArtGate
{
    return new class($onScreen) extends ChatArtGate
    {
        public function __construct(private bool $occupied) {}

        public function onScreen(User $streamer): bool
        {
            return $this->occupied;
        }
    };
}

beforeEach(function () {
    $this->user = User::factory()->create(['twitch_id' => (string) fake()->unique()->randomNumber(9)]);
    $this->integration = ExternalIntegration::create([
        'user_id' => $this->user->id,
        'service' => ChatArtService::SERVICE,
        'enabled' => true,
        'test_mode' => false,
        'settings' => ChatArtService::DEFAULTS,
    ]);
});

it('is closed while the stream is offline and Test mode is off, even with the overlay in OBS', function () {
    expect(chatArtGateWith(true)->isOpen($this->user))->toBeFalse();
});

it('opens with Test mode while offline, but only with the overlay in OBS', function () {
    $this->integration->update(['test_mode' => true]);

    expect(chatArtGateWith(true)->isOpen($this->user))->toBeTrue()
        ->and(chatArtGateWith(false)->isOpen($this->user))->toBeFalse();
});

it('opens while confidently live, but only with the overlay in OBS', function () {
    StreamState::forUser($this->user)->update(['state' => 'live', 'confidence' => 1.0]);

    expect(chatArtGateWith(true)->isOpen($this->user))->toBeTrue()
        ->and(chatArtGateWith(false)->isOpen($this->user))->toBeFalse();
});

it('stays closed while the stream is only starting', function () {
    StreamState::forUser($this->user)->update(['state' => 'starting', 'confidence' => 0.25]);

    expect(chatArtGateWith(true)->isOpen($this->user))->toBeFalse();
});
