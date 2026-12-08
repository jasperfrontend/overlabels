## OL-2612-013 - feat(extension): the whole duck inside the Twitch panel, and ducks.cards/<n>

**Shipped:** 2026-12-08
**Commit:** range `16c3a324..` the commit carrying `Changelog: OL-2612-013` (`git log --grep=OL-2612-013`). Eleven commits, audit them as one diff: `git diff 16c3a324 <that commit>`. Only the last commit carries the trailer; the ten before it were committed one per milestone first (`docs/private/duck-extension-panel-milestones.md`, XP0 to XP9, not in the repo).

### Surface
- `app/Http/Controllers/Api/ExtensionController.php` - panel state reshaped (`viewer`, `saved`, `picks`, `closet` with `pattern`, `left_today`, `default_color`; no `designer_url` / `card_url`), plus `storeDesign`, `destroyDesign`, `activate`, `checkNumber`, `pick`, `hold`
- `app/Http/Controllers/Api/Internal/BotDuckController.php` - `!myduck` and `!showduck` reply wording
- `app/Http/Controllers/Ducks/DuckDesignController.php` - save, delete and activate now call `DuckDesigns`
- `app/Http/Controllers/Ducks/MintedDuckController.php` - the designer link points at `app.url` when served on the card host
- `app/Http/Middleware/RestrictDuckCardsHost.php` - new; 404s every route on ducks.cards except `ducks.cards.show`
- `app/Services/Ducks/DuckDesigns.php` - new; the saved-duck rules shared by /ducks and the panel
- `app/Services/Ducks/Extension/ExtensionMints.php` - announcement call no longer passes the Bits
- `app/Services/Ducks/Extension/ExtensionViewers.php` - new; finds or makes the account behind a panel JWT
- `app/Services/Ducks/Extension/MintAnnouncement.php` - "just claimed Duck #N." wording, `$bits` dropped
- `app/Services/Ducks/MintedDucks.php` - `CARDS_HOST`, `cardUrl()` behind `app.ducks_cards_links`
- `bootstrap/app.php` - `RestrictDuckCardsHost` prepended to the web and api groups
- `config/app.php` - `ducks_cards_links` (`DUCKS_CARDS_LINKS`, default false)
- `config/deploy.yml` - `ducks.cards` added to the web role's proxy hosts
- `extension/fonts/*.woff2` (six files) - Unbounded 700, Silkscreen 400, Inter Tight 600, Latin and Latin Extended
- `extension/public/licenses/OFL-*.txt` (three files) - the fonts' OFL licences, copied into the zip
- `extension/panel.css` - the panel's styles: tabs, design bench, saved list, owned grid, card, own screen, preview drawer, `@font-face`
- `resources/js/ducks/card/cardArt.ts` - `CardFace.verb` used for "<verb> <date>" and "<verb> BY"
- `resources/js/ducks/card/mintedCard.ts` - now only the card page's entry, calling `mountCard`
- `resources/js/ducks/card/mountCard.ts` - new; the card renderer, `mountCard(canvas, data, options)` returning a cleanup
- `resources/js/ducks/duckDesignEditing.ts` (+ `.test.ts`) - new; editing helpers moved out of `Designer.vue`
- `resources/js/pages/ducks/Designer.vue` - imports those helpers instead of declaring them
- `resources/js/extension/panel.ts` - mounts the Vue panel
- `resources/js/extension/DucksPanel.vue`, `DesignTab.vue`, `SavedTab.vue`, `OwnedTab.vue`, `CardView.vue`, `DuckCard.vue`, `OwnScreen.vue`, `PreviewScreen.vue` - new; the panel's screens
- `resources/js/extension/panelStore.ts` (+ `panelStore.dom.test.ts`) - new; state, Twitch helper and backend calls
- `resources/js/extension/panelView.ts` (+ `panelView.test.ts`) - types and pure helpers (`parseDuckNumber`, `savedTitle`, `savedWhen`)
- `resources/js/pages/Privacy.vue` - panel account paragraph, `ducks.cards/<number>`, last updated December 8, 2026
- `routes/api.php` - six panel routes
- `routes/web.php` - `ducks.cards.show` on `Route::domain(MintedDucks::CARDS_HOST)`
- `tests/Feature/ExtensionPanelViewerTest.php`, `ExtensionPanelDesignsTest.php`, `ExtensionPanelOwnTest.php` - new
- `tests/Feature/MintedDuckCardTest.php`, `DuckSheenTest.php`, `ExtensionMintTest.php` - chat wording, short host, link switch
- `vite.extension.config.mts` - `publicDir: 'public'`

### Claims
- **C1** [code] `ExtensionViewers::find()` never creates a `User`; `ExtensionViewers::forWrite()` returns the existing account for the JWT's Twitch id or creates one.
- **C2** [test] `ExtensionPanelViewerTest` "makes no account when a viewer only looks" asserts a `GET /api/extension/v1/state` creates no user.
- **C3** [test] `ExtensionPanelViewerTest` "refuses a banned account and never revives a deleted one" asserts both refusals.
- **C4** [code] `DuckDesigns::MAX_SAVED` is 10 and `DuckDesignController::MAX_SAVED` equals it.
- **C5** [test] `ExtensionPanelDesignsTest` "holds the panel to the same rules as the website: a valid design, ten at most" asserts the cap through the panel route.
- **C6** [code] Every panel write in `ExtensionController` (`storeDesign`, `destroyDesign`, `activate`, `pick`, `hold`) answers with the same payload `state()` returns.
- **C7** [code] A panel write without a shared identity answers 403 with `error` `identity`.
- **C8** [test] `ExtensionPanelOwnTest` "owns a duck entirely inside the panel: save, pick, hold, and the Bits receipt" ends with the duck minted at the held number.
- **C9** [test] `ExtensionPanelOwnTest` "sends the panel no website address any more" asserts the state JSON contains neither `overlabels` nor `card_url`.
- **C10** [code] The state's `closet` entries carry `pattern` from `DuckSheens::CATALOGUE`, added in `ExtensionController`; `DuckSheens::closetList()` is not in the diff.
- **C11** [code] `ownNow()` in `panelStore.ts` posts `/pick` only when the typed number differs from `picks.number`, and returns without calling `useBits` when the pick comes back with a different number.
- **C12** [test] `panelStore.dom.test.ts` asserts the three `ownNow` paths: pick then hold then Bits; stop when the last pick drew a number; no second pick for the picked number.
- **C13** [code] `mountCard()` returns a function that cancels the animation frame, disconnects its `ResizeObserver` and calls `WEBGL_lose_context.loseContext()`.
- **C14** [code] `mountCard()` defaults `verb` to `MINTED`; `DuckCard.vue` passes `verb: 'OWNED'`; `mintedCard.ts` passes none.
- **C15** [code] `MintedDucks::cardUrl()` returns `https://ducks.cards/<n>` when `config('app.ducks_cards_links')` is true and `route('ducks.minted.show', $n)` otherwise.
- **C16** [code] `config('app.ducks_cards_links')` defaults to false and `config/deploy.yml` does not set `DUCKS_CARDS_LINKS`.
- **C17** [test] `MintedDuckCardTest` "serves the card on ducks.cards/<n> and nothing else on that host" asserts the card answers 200 and `/@quietfox`, `/`, `/ducks`, `/login`, `/api/extension/v1/state` and `/ducks/minted/<n>` answer 404 on that host.
- **C18** [code] `MintAnnouncement::line()` returns "<name> just claimed Duck #<n>. <card url>".
- **C19** [code] `BotDuckController::showDuckReply()` returns "Duck #<n> is owned by <name>. <card url>" for a card that exists.
- **C20** [code] `BotDuckController::myDuckReply()` returns "@<name> you don't own a duck yet." when the chatter has no minted swimming duck, naming no URL.
- **C21** [unverified] The built `extension/dist` contains the string `overlabels.com` only in the API address `https://overlabels.com/api/extension/v1`.
- **C22** [unverified] The Cloudflare zone `ducks.cards` has one proxied A record for the apex pointing at the web role's server, created 2026-12-08, with SSL Full, Always Use HTTPS on and no dynamic redirect rule.

### Unchanged
- `DuckSheens::closetList()`, whose exact shape `DuckSheenTest` pins for /ducks, is not in the diff; C10's `pattern` is added only to the panel's copy.
- `PendingMints` and `DuckNumbers`, which the new panel routes call for picking, holding and checking, are not in the diff; the panel uses the same rules as `DuckMintController`.
- `/ducks/minted/<n>` and its view `ducks/minted.blade.php`, still titled "minted by", are not in the diff beyond the controller's designer link.
- The site card's wording: `mintedCard.ts` passes no `verb`, so the site card keeps "MINTED".
- `RestrictOverlayHost`, the pattern `RestrictDuckCardsHost` copies, is not in the diff.

### Risk
- Until `DUCKS_CARDS_LINKS` is set on prod, the bot keeps posting `overlabels.com/ducks/minted/<n>` links; ducks.cards answers but nothing links to it.
- The kamal-proxy certificate for ducks.cards is issued on first request after deploy; if the Let's Encrypt HTTP challenge is blocked, the host answers 525.
- The Twitch extension itself is not released by this deploy: the denied 1.0.1 build, if opened in Hosted Test, still reads `designer_url` / `card_url`, which the state no longer sends. The new panel reaches viewers only as version 1.1.0, uploaded and approved in the Twitch console.
