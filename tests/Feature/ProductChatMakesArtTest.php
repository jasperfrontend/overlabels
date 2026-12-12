<?php

use App\Models\OverlayAccessToken;
use App\Models\OverlayControl;
use App\Models\OverlayTemplate;
use App\Models\RecipeInstance;
use App\Models\User;
use App\Services\ChatArt\ChatArtGate;
use App\Services\ChatArt\ChatArtProduct;
use App\Services\Recipes\RecipeCatalog;
use App\Services\Recipes\RecipeInstaller;
use App\Services\Recipes\RecipeManifestValidator;
use App\Services\TwitchApiService;
use App\Support\OverlayMarkdown;
use Illuminate\Foundation\Testing\DatabaseTransactions;

uses(DatabaseTransactions::class);

/**
 * Chat Makes Art as a product: the recipe ships one overlay that draws the
 * canvas and reads its look controls, and installing it hands the overlay's
 * render payload the round under `chat_art`.
 */
function chatArtProductUser(): User
{
    return User::factory()->create([
        'twitch_id' => (string) fake()->unique()->randomNumber(9),
        'twitch_data' => ['login' => 'arttester'.fake()->unique()->randomNumber(5)],
        'bot_enabled' => true,
        'access_token' => 'fake-twitch-token',
    ]);
}

function installChatArtProduct(User $user): RecipeInstance
{
    $catalog = app(RecipeCatalog::class);
    $recipe = $catalog->sync($catalog->find(ChatArtProduct::SLUG));
    $instance = app(RecipeInstaller::class)->install($recipe, $user, RecipeInstance::instanceSlugFrom(ChatArtProduct::SLUG));
    ChatArtProduct::installed($user);

    return $instance;
}

beforeEach(function () {
    $this->mock(TwitchApiService::class, function ($mock) {
        $mock->shouldReceive('getExtendedUserData')->andReturn([]);
        $mock->shouldReceive('enrichEventWithUserAvatars')->andReturnUsing(fn ($t, $e) => $e);
    });
    $this->app->instance(ChatArtGate::class, new class extends ChatArtGate
    {
        public function isOpen(User $streamer): bool
        {
            return true;
        }
    });
});

it('ships a manifest the catalogue accepts', function () {
    $manifest = json_decode(file_get_contents(base_path('resources/recipes/chat-makes-art/manifest.json')), true);

    expect(app(RecipeManifestValidator::class)->validate($manifest, base_path('resources/recipes/chat-makes-art')))->toBe(['valid' => true, 'errors' => []])
        ->and(app(RecipeCatalog::class)->find(ChatArtProduct::SLUG))->not->toBeNull();
});

it('ships an overlay that draws the canvas and reads its eight look controls', function () {
    $doc = OverlayMarkdown::parse(file_get_contents(base_path('resources/recipes/chat-makes-art/art.md')));

    expect($doc['html'])->toContain('[[[chat_art]]]')
        ->and(array_column($doc['controls'], 'key'))->toBe(['blend', 'direction', 'speed', 'order', 'exit', 'show_name', 'text_color', 'accent_color']);

    foreach (array_column($doc['controls'], 'key') as $key) {
        expect($doc['css'])->toContain("[[[c:{$key}]]]");
    }
});

it('installs the overlay, its controls and the settings row', function () {
    $user = chatArtProductUser();
    installChatArtProduct($user);

    expect(OverlayTemplate::where('owner_id', $user->id)->where('html', 'like', '%[[[chat_art]]]%')->exists())->toBeTrue()
        ->and(OverlayControl::where('user_id', $user->id)->where('key', 'blend')->value('value'))->toBe('difference')
        ->and(ChatArtProduct::installedFor($user))->toBeTrue();
});

it('hands the installed overlay the round in its render payload', function () {
    $user = chatArtProductUser();
    installChatArtProduct($user);
    $template = OverlayTemplate::where('owner_id', $user->id)->where('html', 'like', '%[[[chat_art]]]%')->firstOrFail();
    $plain = bin2hex(random_bytes(32));
    OverlayAccessToken::create([
        'user_id' => $user->id,
        'name' => 'OBS',
        'token_hash' => hash('sha256', $plain),
        'token_prefix' => substr($plain, 0, 8),
        'is_active' => true,
    ]);

    $json = $this->postJson('/api/overlay/render', ['slug' => $template->slug, 'token' => $plain])->assertOk()->json();

    expect($json['chat_art'])->toHaveKeys(['server_now', 'state', 'seed', 'palette', 'shapes', 'rules'])
        ->and($json['chat_art']['state'])->toBe('collecting')
        ->and($json['chat_art']['rules']['command'])->toBe('shape');
});
