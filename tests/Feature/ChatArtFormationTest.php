<?php

use App\Models\BotChatOutbox;
use App\Models\ChatArtRound;
use App\Models\ExternalIntegration;
use App\Models\User;
use App\Services\BotModeratedChannels;
use App\Services\ChatArt\ChatArtCatalogue;
use App\Services\ChatArt\ChatArtFormations;
use App\Services\ChatArt\ChatArtGate;
use App\Services\ChatArt\ChatArtProduct;
use App\Services\ChatArt\ChatArtService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Random\Engine\Mt19937;
use Random\Randomizer;

uses(RefreshDatabase::class);

/**
 * MS5: rare rolls with their odds, then a shuffle bag of the enabled common
 * formations, and the formation's name in chat when the bot can say it.
 */
function commonIds(): array
{
    return array_column(array_filter(ChatArtCatalogue::formations(), fn ($f) => $f['rarity'] === 'common'), 'id');
}

function rareFormations(): array
{
    return array_values(array_filter(ChatArtCatalogue::formations(), fn ($f) => $f['rarity'] === 'rare'));
}

function seededInt(int $seed): Closure
{
    $random = new Randomizer(new Mt19937($seed));

    return fn (int $min, int $max) => $random->getInt($min, $max);
}

test('every enabled common formation comes once before any repeats, and a new bag never repeats the last one', function () {
    $settings = ['formations_enabled' => commonIds()];
    $int = seededInt(7);
    $bag = null;
    $picked = [];
    foreach (range(1, count(commonIds()) * 6) as $_) {
        [$id, $bag] = ChatArtFormations::pick($settings, $bag, $int);
        $picked[] = $id;
    }

    foreach (array_chunk($picked, count(commonIds())) as $round) {
        expect($round)->toEqualCanonicalizing(commonIds());
    }
    for ($i = 1; $i < count($picked); $i++) {
        expect($picked[$i])->not->toBe($picked[$i - 1]);
    }
});

test('a rare roll that hits wins and leaves the bag alone', function () {
    $rare = rareFormations()[0];
    // Every roll lands on 1: the first rare formation hits.
    [$id, $bag] = ChatArtFormations::pick([], ['bloom', 'vortex'], fn (int $min, int $max) => $min);

    expect($id)->toBe($rare['id'])->and($bag)->toBe(['bloom', 'vortex']);
});

test('rare formations come up at their odds', function () {
    $int = seededInt(2026);
    $bag = null;
    $counts = [];
    $rounds = 120_000;
    foreach (range(1, $rounds) as $_) {
        [$id, $bag] = ChatArtFormations::pick([], $bag, $int);
        $counts[$id] = ($counts[$id] ?? 0) + 1;
    }

    // Rolled in catalogue order, the first hit wins: a later rare only gets
    // the rounds the earlier ones missed.
    $missed = 1.0;
    foreach (rareFormations() as $rare) {
        $expected = $rounds * $missed / $rare['odds'];
        expect(abs(($counts[$rare['id']] ?? 0) - $expected))->toBeLessThan($expected * 0.1, "{$rare['id']} came up {$counts[$rare['id']]} times, expected about {$expected}");
        $missed *= 1 - 1 / $rare['odds'];
    }
});

test('a switched-off formation is never picked, also when it was already in the bag', function () {
    $settings = ['formations_enabled' => ['bloom', 'vortex']];
    $bag = ['sunflower', 'kaleidoscope', 'bloom'];
    $int = seededInt(3);
    foreach (range(1, 40) as $_) {
        [$id, $bag] = ChatArtFormations::pick($settings, $bag, $int);
        expect(['bloom', 'vortex'])->toContain($id);
    }
});

test('a switched-off rare formation is never rolled', function () {
    [$id] = ChatArtFormations::pick(['formations_enabled' => ['bloom']], null, fn (int $min, int $max) => $min);

    expect($id)->toBe('bloom');
});

test('at least one common formation stays on', function () {
    $rareIds = array_column(rareFormations(), 'id');

    expect(fn () => ChatArtFormations::withEnabled([], $rareIds))->toThrow(ValidationException::class)
        ->and(ChatArtFormations::withEnabled([], ['bloom', 'nope', ...$rareIds])['formations_enabled'])->toBe(['bloom', ...$rareIds])
        // A stored list that lost every common formation falls back to all of them.
        ->and(array_column(ChatArtFormations::enabled(['formations_enabled' => $rareIds]), 'id'))->toContain('bloom');
});

test('the chat lines, common and rare', function () {
    expect(ChatArtFormations::announcement(['id' => 'vortex', 'name' => 'Vortex', 'rarity' => 'common']))->toBe('Chat made the Vortex.')
        ->and(ChatArtFormations::announcement(['id' => 'heart', 'name' => 'Heart', 'rarity' => 'rare', 'odds' => 60]))
        ->toBe("Chat just found the Heart! That's a 1 in 60 chance, well done!");
});

describe('in chat', function () {
    beforeEach(function () {
        $this->user = User::factory()->create(['twitch_id' => '737373', 'bot_enabled' => true, 'twitch_data' => ['login' => 'formationer']]);
        $this->app->instance(ChatArtGate::class, new class extends ChatArtGate
        {
            public function isOpen(User $streamer): bool
            {
                return true;
            }
        });
        $this->mods = new class extends BotModeratedChannels
        {
            public ?bool $answer = true;

            public function moderates(string $broadcasterId): ?bool
            {
                return $this->answer;
            }
        };
        $this->app->instance(BotModeratedChannels::class, $this->mods);
        ChatArtProduct::installed($this->user);
        // One common formation, no rares: the line is known in advance.
        ExternalIntegration::where('user_id', $this->user->id)->where('service', 'chat_art')->first()
            ->update(['settings' => ['command' => 'shape', 'formations_enabled' => ['vortex']]]);
        $this->art = app(ChatArtService::class);
        Carbon::setTestNow(Carbon::createFromTimestamp(1_800_000_000));
    });

    afterEach(fn () => Carbon::setTestNow());

    /** One shape, the idle timer runs out, then the hold: when the name shows. */
    function revealToHold(ChatArtService $art, User $user): void
    {
        $art->addShape($user, 'viewer', '5 1');
        Carbon::setTestNow(Carbon::now()->addSeconds(31));
        $art->evaluate($user);
        Carbon::setTestNow(Carbon::now()->addMilliseconds((int) (ChatArtCatalogue::holdSeconds() * 1000) + 10));
        $art->evaluate($user);
    }

    test('the name goes to chat as it shows on the overlay, not before', function () {
        $this->art->addShape($this->user, 'viewer', '5 1');
        Carbon::setTestNow(Carbon::now()->addSeconds(31));
        $this->art->evaluate($this->user);

        expect(ChatArtRound::where('user_id', $this->user->id)->first()->formation)->toBe('vortex')
            ->and(BotChatOutbox::count())->toBe(0);

        Carbon::setTestNow(Carbon::now()->addMilliseconds((int) (ChatArtCatalogue::holdSeconds() * 1000) + 10));
        $this->art->evaluate($this->user);

        expect(BotChatOutbox::where('user_id', $this->user->id)->pluck('message')->all())->toBe(['Chat made the Vortex.']);
    });

    test('nothing goes to chat when the setting is off, the bot is off, or the bot is not a moderator', function (string $case) {
        match ($case) {
            'setting off' => $this->art->saveSettings($this->user, ['announce' => false]),
            'bot off' => $this->user->update(['bot_enabled' => false]),
            'not a moderator' => $this->mods->answer = false,
            'unknown mod status' => $this->mods->answer = null,
        };

        revealToHold($this->art, $this->user);

        expect(ChatArtRound::where('user_id', $this->user->id)->first()->formation)->toBe('vortex')
            ->and(BotChatOutbox::count())->toBe(0);
    })->with(['setting off', 'bot off', 'not a moderator', 'unknown mod status']);

    test('switching formations off applies from the next reveal', function () {
        $this->art->saveFormations($this->user, ['bloom']);
        revealToHold($this->art, $this->user);

        expect(ChatArtRound::where('user_id', $this->user->id)->first()->formation)->toBe('bloom');
    });
});
