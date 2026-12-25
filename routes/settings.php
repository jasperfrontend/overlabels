<?php

use App\Http\Controllers\Settings\AccountController;
use App\Http\Controllers\Settings\BillingPortalController;
use App\Http\Controllers\Settings\BMACIntegrationController;
use App\Http\Controllers\Settings\BotAliasesController;
use App\Http\Controllers\Settings\BotBuiltinsController;
use App\Http\Controllers\Settings\BotCommandsController;
use App\Http\Controllers\Settings\BotSettingsController;
use App\Http\Controllers\Settings\ChatArtSettingsController;
use App\Http\Controllers\Settings\CheckinIntegrationController;
use App\Http\Controllers\Settings\ControlUsageController;
use App\Http\Controllers\Settings\DuckSettingsController;
use App\Http\Controllers\Settings\FourthwallIntegrationController;
use App\Http\Controllers\Settings\GpsIntegrationController;
use App\Http\Controllers\Settings\IntegrationController;
use App\Http\Controllers\Settings\KofiIntegrationController;
use App\Http\Controllers\Settings\LivingTitleController;
use App\Http\Controllers\Settings\NotificationSettingsController;
use App\Http\Controllers\Settings\OverloadReportSettingsController;
use App\Http\Controllers\Settings\PlinkoSettingsController;
use App\Http\Controllers\Settings\StreamLabsIntegrationController;
use App\Http\Controllers\Settings\ThroneIntegrationController;
use App\Http\Controllers\Settings\TowerIntegrationController;
use App\Http\Controllers\Settings\UsageController;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\Rule;

// Old appearance URL kept as a permanent redirect so existing bookmarks
// and in-app deep links still land somewhere useful after the rename.
Route::redirect('/settings/appearance', '/settings/account', 301);
Route::redirect('/settings', '/settings/account', 301);

Route::middleware('auth.redirect')->group(function () {
    Route::get('/settings/account', function () {
        return inertia('settings/Account');
    })->name('settings.account');

    Route::delete('/settings/account', [AccountController::class, 'destroy'])
        ->name('settings.account.destroy');

    Route::get('/settings/billing/portal', BillingPortalController::class)
        ->middleware('throttle:10,1')
        ->name('settings.billing.portal');

    Route::get('/settings/usage', [UsageController::class, 'index'])
        ->name('settings.usage');

    Route::get('/settings/controls', [ControlUsageController::class, 'index'])
        ->name('settings.controls');

    Route::get('/settings/chat', function (Request $request) {
        return inertia('settings/Chat', [
            'chatFilters' => $request->user()->chatFilters(),
            'chatRedact' => $request->user()->chatRedact(),
        ]);
    })->name('settings.chat');

    // Display filters for the chat overlay. These only decide what the overlay
    // draws - the overlay reads chat straight from Twitch, so nothing here
    // touches Twitch, the chatter, or anyone else's view of the channel.
    Route::patch('/settings/chat', function (Request $request) {
        // Redacted messages (`!hide <text>`, chatRedact.ts) ride along, but
        // optionally: the chat designer PATCHes this same route with the
        // filters only, and must not switch the feature off by omission.
        // A pasted `!hide` or ` Hide ` means hide, as on the Plinko page.
        if ($request->has('redact_command')) {
            $request->merge([
                'redact_command' => strtolower(trim(ltrim(trim((string) $request->input('redact_command')), '!'))),
            ]);
        }

        // One message must not do two things: Plinko hears the message as
        // typed, so a shared word would both drop a ball and redact the line.
        $plinkoWord = $request->has('redact_command') && PlinkoSettingsController::installedFor($request->user())
            ? $request->user()->plinkoCommand()
            : null;

        $validated = $request->validate([
            'hide_commands' => 'required|boolean',
            'hidden_logins' => 'nullable|string|max:10000',
            'redact_enabled' => 'sometimes|boolean',
            'redact_command' => ['sometimes', 'required', 'string', 'regex:'.User::CHAT_REDACT_COMMAND_PATTERN, Rule::notIn(array_filter([$plinkoWord]))],
        ], [
            'redact_command.required' => 'Type the word your chat will use.',
            'redact_command.regex' => 'Use one word: letters, numbers or _, up to 25 characters.',
            'redact_command.not_in' => 'That is your Plinko command. Pick a different word.',
        ]);

        // Accepted as free text (one login per line) rather than a structured
        // list, because the UI is a textarea and a streamer pasting a messy
        // list should not get a validation error thrown back at them.
        $logins = collect(preg_split('/[\r\n,]+/', $validated['hidden_logins'] ?? ''))
            ->map(fn (string $login) => strtolower(trim(ltrim($login, '@'))))
            ->filter(fn (string $login) => $login !== '' && preg_match('/^[a-z0-9_]{1,25}$/', $login) === 1)
            ->unique()
            ->take(User::MAX_HIDDEN_LOGINS)
            ->values()
            ->all();

        $user = $request->user();
        $user->setPreference('chat_filters.hide_commands', $validated['hide_commands']);
        $user->setPreference('chat_filters.hidden_logins', $logins);
        if (array_key_exists('redact_enabled', $validated)) {
            $user->setPreference('chat_redact.enabled', (bool) $validated['redact_enabled']);
        }
        if (array_key_exists('redact_command', $validated)) {
            $user->setPreference('chat_redact.command', $validated['redact_command']);
        }
        $user->save();

        // The chat designer writes these from a page whose preview frame must
        // not reload, so it asks for JSON rather than take the redirect back
        // into a full re-render. The normalised list goes back with it: the
        // filter above lowercases, dedupes and drops anything that is not a
        // Twitch login, so what was typed and what was saved can differ.
        if ($request->wantsJson()) {
            return response()->json(['chat_filters' => $user->chatFilters()]);
        }

        return back()->with('success', 'Chat display settings saved. Reload your overlay in OBS to apply them.');
    })->name('settings.chat.update');

    // Notifications (Part N, N5): the routing grid and the Discord webhook.
    Route::get('/settings/notifications', [NotificationSettingsController::class, 'show'])->name('settings.notifications');
    Route::patch('/settings/notifications', [NotificationSettingsController::class, 'update'])->name('settings.notifications.update');
    Route::put('/settings/notifications/discord', [NotificationSettingsController::class, 'saveDiscord'])->name('settings.notifications.discord');
    Route::delete('/settings/notifications/discord', [NotificationSettingsController::class, 'removeDiscord'])->name('settings.notifications.discord.destroy');
    Route::post('/settings/notifications/discord/test', [NotificationSettingsController::class, 'testDiscord'])
        ->middleware('throttle:6,1')->name('settings.notifications.discord.test');

    // Overlabels Overload Report (#345): when a busy stretch becomes a report.
    Route::get('/settings/overload-report', [OverloadReportSettingsController::class, 'show'])->name('settings.overload-report');
    Route::patch('/settings/overload-report', [OverloadReportSettingsController::class, 'update'])->name('settings.overload-report.update');

    // The living Twitch title: a tag template kept true on Twitch, plus the
    // one-shot category picker. Everything that writes to Twitch goes through
    // LivingTitleService, which is the only writer the platform has.
    Route::prefix('settings/title')->name('settings.title.')->group(function () {
        Route::get('/', [LivingTitleController::class, 'show'])->name('show');
        // Every route below ends in a Helix call; the three writes PATCH the
        // streamer's channel. The limiters are defined in AppServiceProvider.
        Route::patch('/', [LivingTitleController::class, 'update'])->middleware('throttle:twitch-write')->name('update');
        Route::post('/preview', [LivingTitleController::class, 'preview'])->middleware('throttle:twitch-read')->name('preview');
        Route::post('/resume', [LivingTitleController::class, 'resume'])->middleware('throttle:twitch-write')->name('resume');
        Route::get('/categories', [LivingTitleController::class, 'categories'])->middleware('throttle:twitch-read')->name('categories');
        Route::post('/category', [LivingTitleController::class, 'setCategory'])->middleware('throttle:twitch-write')->name('category');
    });

    Route::patch('/settings/locale', function (Request $request) {
        $request->validate(['locale' => 'required|string|max:10']);
        $request->user()->setPreference('locale', $request->input('locale'))->save();

        return back()->with('success', 'Formatting locale saved.');
    })->name('settings.locale');

    Route::patch('/settings/foreach-caps', function (Request $request) {
        $rules = [];
        foreach (array_keys(User::PREFERENCE_DEFAULTS['foreach_caps']) as $key) {
            $rules[$key] = 'required|integer|min:1|max:'.User::FOREACH_CAP_MAX;
        }
        $validated = $request->validate($rules);

        $user = $request->user();
        foreach ($validated as $key => $value) {
            $user->setPreference("foreach_caps.$key", (int) $value);
        }
        $user->save();

        // The chat designer writes the chat cap from a page whose preview
        // frame must not reload, so it asks for JSON rather than take the
        // redirect back into a full re-render.
        if ($request->wantsJson()) {
            return response()->json(['foreach_caps' => $user->foreachCaps()]);
        }

        return back()->with('success', 'Foreach loop limits saved.');
    })->name('settings.foreach-caps');

    // Remember that a one-off NudgeBar has been clicked away. Not a settings
    // screen - it lives here because it is a preference write and this is where
    // those are. Dismissing twice is a no-op, so the client never has to check
    // first.
    Route::post('/nudges/{key}/dismiss', function (Request $request, string $key) {
        $user = $request->user();
        $dismissed = collect($user->preference('dismissed_nudges', []))
            ->push($key)
            ->unique()
            // Negative take keeps the NEWEST keys, so hitting the ceiling drops
            // an ancient dismissal rather than silently discarding the one the
            // user just made.
            ->take(-User::MAX_DISMISSED_NUDGES)
            ->values()
            ->all();

        $user->setPreference('dismissed_nudges', $dismissed)->save();

        return back();
    })->where('key', '[a-z0-9-]{1,64}')->name('nudges.dismiss');

    // A product's settings are a page of the product, next to its Overview
    // and Design (ProductNavStrip). One literal route per product, because a
    // manifest's settings link names a route without parameters. The forms on
    // these pages still save to the settings/integrations addresses below.
    Route::get('/products/chat-checkin/settings', [CheckinIntegrationController::class, 'show'])->name('products.settings.chat-checkin');
    Route::get('/products/chat-makes-art/settings', [ChatArtSettingsController::class, 'show'])->name('products.settings.chat-makes-art');
    Route::get('/products/chat-plinko/settings', [PlinkoSettingsController::class, 'show'])->name('products.settings.chat-plinko');
    Route::get('/products/chat-tower/settings', [TowerIntegrationController::class, 'show'])->name('products.settings.chat-tower');
    Route::get('/products/duckn-quack/settings', [DuckSettingsController::class, 'show'])->name('products.settings.duckn-quack');

    // Integrations. Twitch Alerts and the chat bot are not external services,
    // but to the person using them they are integrations like any other -
    // connected or not - so they get a settings page of the same shape and sit
    // in the same list.
    Route::prefix('settings/integrations')->name('settings.integrations.')->group(function () {
        // Where the product settings pages lived until they moved under
        // /products. GET only: Route::redirect() answers every method and
        // would swallow the saves on the same addresses.
        foreach ([
            'checkin' => ['checkin', 'chat-checkin'],
            'plinko' => ['plinko', 'chat-plinko'],
            'ducks' => ['ducks', 'duckn-quack'],
            'chat-makes-art' => ['chat-art', 'chat-makes-art'],
            'tower' => ['tower', 'chat-tower'],
        ] as $old => [$name, $product]) {
            Route::get('/'.$old, fn (Request $request) => redirect()->route('products.settings.'.$product, $request->query(), 301))->name($name.'.show');
        }

        Route::get('/', [IntegrationController::class, 'index'])->name('index');
        Route::get('/twitch', [IntegrationController::class, 'showTwitch'])->name('twitch.show');
        Route::get('/kofi', [KofiIntegrationController::class, 'show'])->name('kofi.show');
        Route::post('/kofi', [KofiIntegrationController::class, 'save'])->name('kofi.save');
        Route::patch('/kofi/test-mode', [KofiIntegrationController::class, 'setTestMode'])->name('kofi.test-mode');
        Route::post('/kofi/seed-count', [KofiIntegrationController::class, 'seedDonationCount'])->name('kofi.seed-count');
        Route::delete('/kofi', [KofiIntegrationController::class, 'disconnect'])->name('kofi.disconnect');

        Route::get('/overlabels-mobile', [GpsIntegrationController::class, 'show'])->name('overlabels-mobile.show');
        Route::post('/overlabels-mobile', [GpsIntegrationController::class, 'save'])->name('overlabels-mobile.save');
        Route::post('/overlabels-mobile/regenerate-token', [GpsIntegrationController::class, 'regenerateToken'])->name('overlabels-mobile.regenerate-token');
        Route::delete('/overlabels-mobile', [GpsIntegrationController::class, 'disconnect'])->name('overlabels-mobile.disconnect');
        Route::post('/overlabels-mobile/reset-session', [GpsIntegrationController::class, 'resetSession'])->name('overlabels-mobile.reset-session');
        Route::post('/overlabels-mobile/reset-lifetime', [GpsIntegrationController::class, 'resetLifetime'])->name('overlabels-mobile.reset-lifetime');

        Route::post('/checkin', [CheckinIntegrationController::class, 'save'])->name('checkin.save');
        Route::delete('/checkin', [CheckinIntegrationController::class, 'disconnect'])->name('checkin.disconnect');

        // Chat Plinko's settings. Not a service integration: nothing
        // connects. 404 unless the product is installed.
        Route::post('/plinko', [PlinkoSettingsController::class, 'save'])->name('plinko.save');

        // Duck'n Quack's settings, the same arrangement as Plinko's: not a
        // registered integration (see DuckProduct), 404 unless installed.
        Route::post('/ducks', [DuckSettingsController::class, 'save'])->name('ducks.save');
        Route::patch('/ducks/test-mode', [DuckSettingsController::class, 'setTestMode'])->name('ducks.test-mode');
        Route::patch('/ducks/auto', [DuckSettingsController::class, 'setAuto'])->name('ducks.auto');
        Route::post('/ducks/commands', [DuckSettingsController::class, 'saveCommands'])->name('ducks.commands');

        // Chat Makes Art's settings, the Duck'n Quack arrangement: not a
        // registered integration (see ChatArtProduct), 404 unless installed.
        Route::post('/chat-makes-art/command', [ChatArtSettingsController::class, 'saveCommand'])->name('chat-art.command');
        Route::post('/chat-makes-art/rules', [ChatArtSettingsController::class, 'saveRules'])->name('chat-art.rules');
        Route::post('/chat-makes-art/palette-choice', [ChatArtSettingsController::class, 'savePaletteChoice'])->name('chat-art.palette-choice');
        Route::post('/chat-makes-art/palettes', [ChatArtSettingsController::class, 'storePalette'])->name('chat-art.palettes.store');
        Route::put('/chat-makes-art/palettes/{palette}', [ChatArtSettingsController::class, 'updatePalette'])->name('chat-art.palettes.update');
        Route::delete('/chat-makes-art/palettes/{palette}', [ChatArtSettingsController::class, 'destroyPalette'])->name('chat-art.palettes.destroy');
        Route::post('/chat-makes-art/formations', [ChatArtSettingsController::class, 'saveFormations'])->name('chat-art.formations');
        Route::patch('/chat-makes-art/test-mode', [ChatArtSettingsController::class, 'setTestMode'])->name('chat-art.test-mode');

        Route::post('/tower', [TowerIntegrationController::class, 'save'])->name('tower.save');
        Route::post('/tower/reset', [TowerIntegrationController::class, 'reset'])->name('tower.reset');
        Route::patch('/tower/test-mode', [TowerIntegrationController::class, 'setTestMode'])->name('tower.test-mode');
        Route::delete('/tower', [TowerIntegrationController::class, 'disconnect'])->name('tower.disconnect');

        Route::get('/streamlabs', [StreamLabsIntegrationController::class, 'show'])->name('streamlabs.show');
        Route::get('/streamlabs/redirect', [StreamLabsIntegrationController::class, 'redirect'])->name('streamlabs.redirect');
        Route::patch('/streamlabs/test-mode', [StreamLabsIntegrationController::class, 'setTestMode'])->name('streamlabs.test-mode');
        Route::post('/streamlabs/seed-count', [StreamLabsIntegrationController::class, 'seedDonationCount'])->name('streamlabs.seed-count');
        Route::delete('/streamlabs', [StreamLabsIntegrationController::class, 'disconnect'])->name('streamlabs.disconnect');

        Route::get('/fourthwall', [FourthwallIntegrationController::class, 'show'])->name('fourthwall.show');
        Route::get('/fourthwall/redirect', [FourthwallIntegrationController::class, 'redirect'])->name('fourthwall.redirect');
        Route::patch('/fourthwall/test-mode', [FourthwallIntegrationController::class, 'setTestMode'])->name('fourthwall.test-mode');
        Route::post('/fourthwall/seed-count', [FourthwallIntegrationController::class, 'seedDonationCount'])->name('fourthwall.seed-count');
        Route::delete('/fourthwall', [FourthwallIntegrationController::class, 'disconnect'])->name('fourthwall.disconnect');

        Route::get('/bmac', [BMACIntegrationController::class, 'show'])->name('bmac.show');
        Route::post('/bmac', [BMACIntegrationController::class, 'save'])->name('bmac.save');
        Route::patch('/bmac/test-mode', [BMACIntegrationController::class, 'setTestMode'])->name('bmac.test-mode');
        Route::post('/bmac/seed-count', [BMACIntegrationController::class, 'seedDonationCount'])->name('bmac.seed-count');
        Route::delete('/bmac', [BMACIntegrationController::class, 'disconnect'])->name('bmac.disconnect');

        Route::get('/throne', [ThroneIntegrationController::class, 'show'])->name('throne.show');
        Route::post('/throne', [ThroneIntegrationController::class, 'connect'])->name('throne.connect');
        Route::patch('/throne/test-mode', [ThroneIntegrationController::class, 'setTestMode'])->name('throne.test-mode');
        Route::post('/throne/seed-count', [ThroneIntegrationController::class, 'seedDonationCount'])->name('throne.seed-count');
        Route::delete('/throne', [ThroneIntegrationController::class, 'disconnect'])->name('throne.disconnect');

        Route::get('/bot', [BotSettingsController::class, 'show'])->name('bot.show');
        Route::patch('/bot', [BotSettingsController::class, 'setEnabled'])->name('bot.enabled');
    });

    // Bot Commands: user-authored chat commands templated against controls + Helix.
    Route::prefix('settings/bot/commands')->name('settings.bot.commands.')->group(function () {
        Route::get('/', [BotCommandsController::class, 'index'])->name('index');
        Route::get('/create', [BotCommandsController::class, 'create'])->name('create');
        Route::post('/', [BotCommandsController::class, 'store'])->name('store');
        Route::post('/preview', [BotCommandsController::class, 'preview'])->name('preview');
        Route::get('/{botCommand}/edit', [BotCommandsController::class, 'edit'])->name('edit');
        Route::patch('/{botCommand}', [BotCommandsController::class, 'update'])->name('update');
        Route::delete('/{botCommand}', [BotCommandsController::class, 'destroy'])->name('destroy');
    });

    // Built-in bot commands: the per-channel registry of which platform verbs are
    // on and at what tier. A product's or the platform's own commands are frozen.
    Route::prefix('settings/bot/builtins')->name('settings.bot.builtins.')->group(function () {
        Route::get('/', [BotBuiltinsController::class, 'index'])->name('index');
        Route::patch('/{botBuiltin}', [BotBuiltinsController::class, 'update'])->name('update');
    });

    // Bot Aliases: mod-only command rewrites that expand to another bot command before dispatch.
    Route::prefix('settings/bot/aliases')->name('settings.bot.aliases.')->group(function () {
        Route::get('/', [BotAliasesController::class, 'index'])->name('index');
        Route::get('/create', [BotAliasesController::class, 'create'])->name('create');
        Route::post('/', [BotAliasesController::class, 'store'])->name('store');
        Route::get('/{botAlias}/edit', [BotAliasesController::class, 'edit'])->name('edit');
        Route::patch('/{botAlias}', [BotAliasesController::class, 'update'])->name('update');
        Route::delete('/{botAlias}', [BotAliasesController::class, 'destroy'])->name('destroy');
    });
});
