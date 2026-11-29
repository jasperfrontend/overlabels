## OL-2611-052 - feat(ducks): Duck'n Quack, a chat game refereed by the server

**Shipped:** 2026-11-29
**Commit:** `git log --grep=OL-2611-052` is the changelog commit only. The feature is the range
`78864877^..HEAD` of that push: fourteen `feat(ducks)` commits, M1 to the bubble stacking, built one
milestone per commit and pushed together. Surface below lists every path in that range.

### Surface
- `app/Console/Commands/DucksJoin.php`
- `app/Console/Commands/DucksPop.php`
- `app/Console/Commands/DucksQuack.php`
- `app/Events/DuckPondUpdated.php`
- `app/Http/Controllers/Api/Internal/BotDuckController.php`
- `app/Http/Controllers/OverlayBroadcastingAuthController.php`
- `app/Http/Controllers/OverlayTemplateController.php`
- `app/Http/Controllers/ProductController.php`
- `app/Http/Controllers/Settings/DuckSettingsController.php`
- `app/Http/Controllers/Settings/IntegrationController.php`
- `app/Http/Controllers/TwitchEventSubController.php`
- `app/Jobs/EvaluateDuckPond.php`
- `app/Models/BotBuiltin.php` - `INSTALL_ONLY` duck/pop/quack, `installFor` / `uninstallFor`
- `app/Models/Duck.php`
- `app/Models/DuckPond.php`
- `app/Services/Bot/BotChatAdminService.php`
- `app/Services/Ducks/DuckMotion.php`
- `app/Services/Ducks/DuckPhysics.php`
- `app/Services/Ducks/DuckPondGate.php`
- `app/Services/Ducks/DuckProduct.php`
- `app/Services/Ducks/DuckService.php` - new file, the only writer of ducks and ponds
- `app/Services/Ducks/DuckSupport.php`
- `app/Services/Floods/FloodGate.php`
- `app/Services/TwitchApiService.php`
- `app/Services/TwitchScopeService.php` - `PRODUCT_SCOPES` (ducks => channel:read:vips), `scopesFor()`
- `app/Support/ProductDesigner.php` - `sample_ducks` added to `EXTRAS`
- `database/migrations/2026_11_28_130000_create_ducks_table.php` - new file, `ducks` and `duck_ponds`
- `public/fonts/pixel-code/OFL.txt`
- `public/fonts/pixel-code/PixelCode-Bold.woff2`
- `public/fonts/pixel-code/PixelCode.woff2`
- `public/llms.txt`
- `public/products/duckn-quack-hero.jpg`
- `resources/help/pages/duckn-quack.md`
- `resources/help/pages/index.md`
- `resources/js/components/OverlayRenderer.vue` - `[[[duck_pond]]]` mount, `duck.updated` listener, sample ducks in sample mode
- `resources/js/ducks/duckBalls.test.ts`
- `resources/js/ducks/duckBalls.ts`
- `resources/js/ducks/duckMotion.fixtures.json`
- `resources/js/ducks/duckMotion.test.ts`
- `resources/js/ducks/duckMotion.ts`
- `resources/js/ducks/duckPond.test.ts`
- `resources/js/ducks/duckPond.ts`
- `resources/js/ducks/duckPondState.ts`
- `resources/js/ducks/duckPondTag.ts`
- `resources/js/ducks/duckSample.test.ts`
- `resources/js/ducks/duckSample.ts`
- `resources/js/ducks/duckSprites.ts`
- `resources/js/pages/products/design.vue` - `sample_ducks` extra: Play button and 2-30 slider
- `resources/js/pages/settings/integrations/ducks.vue`
- `resources/recipes/duckn-quack/manifest.json`
- `resources/recipes/duckn-quack/pond.md`
- `resources/recipes/recipe-manifest.schema.json` - `sample_ducks` in the extras enum
- `routes/api.php`
- `routes/settings.php`
- `routes/web.php`
- `tests/Feature/BotDuckTest.php`
- `tests/Feature/DuckFakesTest.php`
- `tests/Feature/DuckPondTest.php`
- `tests/Feature/DuckRoundTest.php`
- `tests/Feature/DuckSupportTest.php`
- `tests/Feature/ProductBowlingTest.php`
- `tests/Feature/ProductCategoryTest.php`
- `tests/Feature/ProductDucknQuackTest.php`
- `tests/Feature/ProductInstallTest.php`
- `tests/Feature/ProductScopesTest.php`
- `tests/Feature/ProductSlugRenameTest.php`
- `tests/Feature/ProductTwitchChatTest.php`
- `tests/Unit/DuckMotionTest.php`
- `tests/Unit/DuckPhysicsTest.php`
- `docs/changelog/changelog-2026-11.md` - the prose entry

### Claims
- **C1** [code] `DuckMotion::at()` (PHP) and `duckAt()` (`duckMotion.ts`) compute a duck's position from spawn time, start x, speed, direction and `leavesAt` alone; nothing on the client moves a duck by any other means.
- **C2** [test] `DuckMotionTest` and `duckMotion.test.ts` both run the shared fixture `resources/js/ducks/duckMotion.fixtures.json`.
- **C3** [code] `DuckService` is the only class that writes `ducks` and `duck_ponds` rows; `BotDuckController`, `DuckSettingsController`, `BotChatAdminService` (the `duck:*` verbs), `DuckSupport` and the three `ducks:*` commands all call it.
- **C4** [code] `DuckPondUpdated` is `ShouldBroadcastNow` on `alerts.<twitch_id>` and carries a delta (`ducks`, `pop`, `round`, `removed`), never the full pond; the full pond rides the render payload as `duck_pond`.
- **C5** [code] A round only starts while `DuckPondGate::isOpen()`: test mode or confidently live, and a pond joined on the presence channel `duck-pond.<twitch_id>` (checked through Reverb's channel info `occupied`).
- **C6** [code] `EvaluateDuckPond` is dispatched on the streamer's lane (`ProcessTwitchEvent::queueFor`), after commit (`afterCommit()`), delayed to `ceil()` of the next moment, re-dispatched when the stored check is within `WAKE_SLACK` of now, and `schedule()` dispatches nothing on the sync queue.
- **C7** [code] duck, pop and quack are `BotBuiltin::INSTALL_ONLY`, not `DEFAULTS`: they enter the command map only for an account that installed Duck'n Quack, and `installFor()` skips a name the account already uses.
- **C8** [code] Follows, subs, resubs, gifts and raids refill pops through `DuckSupport::note()`, called last in `TwitchEventSubController::processStoredEvent()` and in `FloodGate::apply()`, each in its own try/catch.
- **C9** [code] `channel:read:vips` is requested only of accounts installing Duck'n Quack (`TwitchScopeService::PRODUCT_SCOPES`, `scopesFor()`), never added to `User::REQUIRED_SCOPES`.
- **C10** [code] Fake ducks are capped at `DuckService::MAX_FAKES` (10) in play, auto-spawn ticks at least `AUTO_INTERVAL_MIN` (10) seconds apart, and fake logins carry the `fake:` prefix, which no Twitch login can contain.
- **C11** [test] `ProductDucknQuackTest` asserts the pond overlay's eight controls, that installing creates the integration row and the three builtins, that uninstalling removes them, and that the manifest and pond never say bullet, kill, dead, dies, weapon or shoot.
- **C12** [code] The designer's sample ducks (`duckSample.ts`) are made up in the preview frame and only in sample mode: `handleDuckSample` returns unless `props.sample` and the message came from `window.parent`.
- **C13** [test] `duckBalls.test.ts` asserts the pond's `ball` choices equal the keys of `BALLS`, and `duckPond.test.ts` pins `stackBubbles()` (no lift without overlap, sticky lanes, drop back down, at most four lanes).
- **C14** [unverified] Rounds, pops, quacks, confetti, fakes, the season ball, stacked bubbles and twitch-cli follow/sub/raid events through the local webhook were each seen working in Firefox on overlabels.test.
- **C15** [unverified] No real Twitch chat has gone through the bot, and no fresh account has installed it and played a round in OBS.

### Risk
- The bot's duck handlers live in the bot repo (local commit `2a934ff`, not pushed). Until the bot deploys, an installed account gets `!duck`, `!pop` and `!quack` in its command map and the current bot drops them silently, so the game cannot be played from chat yet. The product is `listed: true`.
- `DuckPondGate::pondOnScreen()` asks Reverb on every evaluation; an unreachable Reverb reads as no pond on screen and rounds stop starting.
