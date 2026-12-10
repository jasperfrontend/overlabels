<?php

use App\Models\BotCommand;
use App\Models\ListAppender;
use App\Models\OptionSet;
use App\Models\OverlayControl;
use App\Models\OverlayTemplate;
use App\Models\Recipe;
use App\Models\RecipeInstance;
use App\Models\User;
use App\Services\Recipes\RecipeCatalog;
use App\Services\Recipes\RecipeInstaller;
use App\Services\TwitchApiService;
use App\Support\OverlayMarkdown;
use App\Support\WiringCatalog;
use App\Support\WiringFacts;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Inertia\Testing\AssertableInertia as Assert;

uses(DatabaseTransactions::class);

/**
 * Follower Bowling is the second product and the first to install a List
 * and a chat command. Its overlay carries twenty expression controls and no
 * on/off toggle; the lane list and the !bowl appender are what the deep
 * dive told a streamer to make by hand.
 */
function bowlingUser(array $attrs = []): User
{
    return User::factory()->create(array_merge([
        'twitch_id' => (string) fake()->unique()->randomNumber(9),
        'twitch_data' => ['login' => 'bowlingtester'.fake()->unique()->randomNumber(5)],
    ], $attrs));
}

function bowlingRecipe(): Recipe
{
    $catalog = app(RecipeCatalog::class);

    return $catalog->sync($catalog->find('follower-bowling'));
}

it('is listed with its hero image', function () {
    $this->get('/products')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('products.5.slug', 'follower-bowling')
            ->where('products.5.hero', '/products/follower-bowling-hero.jpg')
            ->where('products.0.hero', '/products/chat-checkin-hero.jpg')
        );

    expect(is_file(public_path('products/follower-bowling-hero.jpg')))->toBeTrue()
        ->and(file_get_contents(public_path('products/follower-bowling-hero.jpg')))->not->toContain('c2pa');
});

it('installs the list and the command it will create', function () {
    // Was a page-payload assertion against fields the install/manage page no
    // longer carries (they fed a marketing block that moved to the pitch
    // page's own manifest-driven copy) - the manifest is the fact itself.
    $manifest = app(RecipeCatalog::class)->find('follower-bowling');

    expect($manifest['installs']['lists'][0]['slug'] ?? null)->toBe('lane')
        ->and($manifest['installs']['list_appenders'][0]['command'] ?? null)->toBe('!bowl')
        ->and($manifest['installs'])->not->toHaveKey('bot_aliases')
        ->and($manifest['installs']['overlays'] ?? [])->toHaveCount(1);
});

it('installs the lane overlay with its 26 controls, the lane list and the !bowl appender', function () {
    $user = bowlingUser();

    $instance = app(RecipeInstaller::class)->install(bowlingRecipe(), $user, 'follower_bowling');

    $template = OverlayTemplate::find($instance->primitive_map['overlays']['lane']);
    expect($template)->not->toBeNull()
        ->and($template->html)->toContain('[[[foreach:c:list:lane as p]]]')
        ->and($template->html)->not->toContain('DO NOT DELETE');
    expect(OverlayControl::where('overlay_template_id', $template->id)->count())->toBe(26)
        ->and(OverlayControl::where('overlay_template_id', $template->id)->where('type', 'expression')->count())->toBe(20)
        ->and(OverlayControl::where('overlay_template_id', $template->id)->where('type', 'color')->count())->toBe(6);

    $list = OptionSet::find($instance->primitive_map['lists']['lane']);
    expect($list)->not->toBeNull()
        ->and($list->user_id)->toBe($user->id)
        ->and($list->slug)->toBe('lane')
        ->and($list->recipe_instance_id)->toBe($instance->id)
        ->and($list->items)->toBe([]);

    $appender = ListAppender::find($instance->primitive_map['list_appenders']['bowl']);
    expect($appender)->not->toBeNull()
        ->and($appender->command)->toBe('bowl')
        ->and($appender->target_list_id)->toBe($list->id)
        ->and($appender->value_template)->toBe('[[[bot:from_user]]]')
        ->and($appender->dedup_policy)->toBe('once_in_list')
        ->and($appender->enabled)->toBeTrue();
});

it('refuses to install over an existing list with the slug lane', function () {
    $user = bowlingUser();
    OptionSet::create([
        'user_id' => $user->id, 'slug' => 'lane', 'label' => 'Mine', 'items' => [], 'next_item_id' => 1,
        'min_items' => 0, 'max_items' => null, 'user_editable' => true,
    ]);

    expect(fn () => app(RecipeInstaller::class)->install(bowlingRecipe(), $user, 'follower_bowling'))
        ->toThrow(RuntimeException::class, "slug 'lane'");

    expect(RecipeInstance::where('user_id', $user->id)->count())->toBe(0)
        ->and(OverlayTemplate::where('owner_id', $user->id)->count())->toBe(0);
});

it('refuses to install over an existing !bowl command before creating anything', function () {
    $user = bowlingUser();
    BotCommand::create(['user_id' => $user->id, 'command' => 'bowl', 'reply' => 'strike', 'enabled' => true]);

    expect(fn () => app(RecipeInstaller::class)->install(bowlingRecipe(), $user, 'follower_bowling'))
        ->toThrow(RuntimeException::class, '!bowl');

    expect(RecipeInstance::where('user_id', $user->id)->count())->toBe(0)
        ->and(OptionSet::where('user_id', $user->id)->count())->toBe(0);
});

it('surfaces the refusal on the product page instead of a 500', function () {
    $user = bowlingUser();
    ListAppender::create([
        'user_id' => $user->id,
        'target_list_id' => OptionSet::create([
            'user_id' => $user->id, 'slug' => 'other', 'items' => [], 'next_item_id' => 1,
            'min_items' => 0, 'max_items' => null, 'user_editable' => true,
        ])->id,
        'command' => 'bowl',
        'value_template' => '[[[bot:from_user]]]',
    ]);

    $this->actingAs($user)
        ->post('/products/follower-bowling/install')
        ->assertRedirect('/products/follower-bowling/install')
        ->assertSessionHasErrors('install');

    expect(RecipeInstance::where('user_id', $user->id)->count())->toBe(0);
});

it('reports the list and command wires and leaves the integration wire out', function () {
    $user = bowlingUser(['bot_enabled' => true]);
    $instance = app(RecipeInstaller::class)->install(bowlingRecipe(), $user, 'follower_bowling');

    $states = WiringFacts::productSubject($instance)['states'];
    expect($states['product.integration'])->toBe(WiringCatalog::NOT_APPLICABLE)
        ->and($states['product.list'])->toBe(WiringCatalog::SATISFIED)
        ->and($states['product.command'])->toBe(WiringCatalog::SATISFIED);

    ListAppender::find($instance->primitive_map['list_appenders']['bowl'])->update(['enabled' => false]);
    expect(WiringFacts::productSubject($instance->fresh())['states']['product.command'])->toBe(WiringCatalog::MISSING);

    OptionSet::find($instance->primitive_map['lists']['lane'])->delete();
    expect(WiringFacts::productSubject($instance->fresh())['states']['product.list'])->toBe(WiringCatalog::MISSING);
});

it('pads the rack with stand-in pins for the followers a channel does not have', function () {
    $doc = OverlayMarkdown::parse(file_get_contents(base_path('resources/recipes/follower-bowling/lane.md')));

    // One stand-in per slot, rendered when THAT slot has no real follower
    // and carrying that slot's fall flag, so the physics and the strike
    // logic see ten pins whatever the follower count. The gate reads the
    // slot, not `channel_followers.count`: count is the raw Twitch total
    // while the loop renders at most the followers foreach cap, so a count
    // gate left a channel above its cap with a short rack.
    foreach (range(0, 9) as $slot) {
        $standIn = "[[[if:channel_followers.{$slot}.user_id]]][[[else]]]<div class=\"pin pin-filler\" style=\"--fall: var(--pin{$slot})\">";
        expect($doc['html'])->toContain($standIn);
    }
    expect($doc['html'])->not->toContain('channel_followers.count <=')
        ->and(substr_count($doc['html'], 'pin pin-filler'))->toBe(10)
        ->and(substr_count($doc['html'], 'https://images.overlabels.com/overlays/twitch-avatar.png'))->toBe(10)
        ->and($doc['css'])->toContain('.pin-filler img');
});

it('tells a small channel how many pins are real, and says nothing when Twitch cannot be asked', function () {
    $user = bowlingUser(['access_token' => 'streamer-token', 'preferences' => ['foreach_caps' => ['followers' => 10]]]);
    $instance = installProduct($user, 'follower-bowling');

    $this->mock(TwitchApiService::class)
        ->shouldReceive('getCachedFollowersTotal')->with('streamer-token', (string) $user->twitch_id)->andReturn(1, 25, null);

    expect(WiringFacts::productSubject($instance)['context'])
        ->toContain('Your rack has 1 of 10 pins from real followers; the rest are stand-ins until more followers arrive');
    expect(collect(WiringFacts::productSubject($instance)['context'])->filter(fn ($line) => str_contains($line, 'pins')))->toBeEmpty();
    expect(collect(WiringFacts::productSubject($instance)['context'])->filter(fn ($line) => str_contains($line, 'pins')))->toBeEmpty();
});

it('counts the real pins the lane renders, which is the followers cap when the channel is above it', function () {
    // The lane renders min(total, cap) real pins, so a channel with 25
    // followers and a cap of 5 shows 5 real pins and 5 stand-ins, and the
    // page must say 5, not 25 and not nothing.
    $user = bowlingUser(['access_token' => 'streamer-token', 'preferences' => ['foreach_caps' => ['followers' => 5]]]);
    $instance = installProduct($user, 'follower-bowling');

    $this->mock(TwitchApiService::class)
        ->shouldReceive('getCachedFollowersTotal')->with('streamer-token', (string) $user->twitch_id)->andReturn(25, 7, 3);

    expect(WiringFacts::productSubject($instance)['context'])
        ->toContain('Your rack has 5 of 10 pins from real followers; the rest are stand-ins because your followers cap is 5');
    expect(WiringFacts::productSubject($instance)['context'])
        ->toContain('Your rack has 5 of 10 pins from real followers; the rest are stand-ins because your followers cap is 5');
    expect(WiringFacts::productSubject($instance)['context'])
        ->toContain('Your rack has 3 of 10 pins from real followers; the rest are stand-ins until more followers arrive');
});

it('keeps the checkin product free of list and command wires', function () {
    $user = bowlingUser();
    $catalog = app(RecipeCatalog::class);
    $instance = app(RecipeInstaller::class)->install($catalog->sync($catalog->find('chat-checkin')), $user, 'chat_checkin');

    $states = WiringFacts::productSubject($instance)['states'];
    expect($states['product.list'])->toBe(WiringCatalog::NOT_APPLICABLE)
        ->and($states['product.command'])->toBe(WiringCatalog::NOT_APPLICABLE);
});
