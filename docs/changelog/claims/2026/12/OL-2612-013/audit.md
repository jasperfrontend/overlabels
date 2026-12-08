## Audit of OL-2612-013 - feat(extension): the whole duck inside the Twitch panel, and ducks.cards/<n>

**Audited:** 2026-12-08
**Commit:** aedbfe8d fd0aa89b f9b4715f ac8e639f 4770b7b8 f6ff375d d5c9d6fa 00964a12 46aca506 dec6ef77 934b76b8 (`16c3a324..934b76b8`, audited as one diff; only 934b76b8 carries the trailer). HEAD is 934b76b8, so @934b76b8 and @HEAD are the same tree.

### Claims
| Claim | Verdict | Evidence |
|-------|---------|----------|
| C1 | CONFIRMED | `app/Services/Ducks/Extension/ExtensionViewers.php:55-65 @934b76b8` - `find()` only queries `User::where('twitch_id', ...)->first()`, no create; `:74-101` - `forWrite()` returns the existing `withTrashed()` row (`:81`) or `User::create([... 'role' => ROLE_DUCK_DESIGNER ...])` (`:94`) |
| C2 | CONTRADICTED | `tests/Feature/ExtensionPanelViewerTest.php:40-45 @934b76b8` - the named test calls `ExtensionViewers::find()` directly and asserts it returns null and no user row exists; it makes no `GET /api/extension/v1/state` request. The GET assertion exists in a different test: `ExtensionPanelDesignsTest.php:65-73` "shows a viewer who only looks their state, and makes no account" (passes). |
| C3 | CONFIRMED | `tests/Feature/ExtensionPanelViewerTest.php:80-92 @934b76b8` - asserts `forWrite()` and `find()` null for a banned account, `forWrite()` null for a deleted one which stays trashed with one row; passed (`php artisan test tests/Feature/ExtensionPanelViewerTest.php`, 8/8) |
| C4 | CONFIRMED | `app/Services/Ducks/DuckDesigns.php:19 @934b76b8` - `MAX_SAVED = 10`; `app/Http/Controllers/Ducks/DuckDesignController.php:30 @934b76b8` - `MAX_SAVED = DuckDesigns::MAX_SAVED` |
| C5 | CONFIRMED | `tests/Feature/ExtensionPanelDesignsTest.php:116-130 @934b76b8` - after `MAX_SAVED` factory designs, `POST api.extension.designs.store` answers 422 on `design` and the count stays 10; passed (8/8) |
| C6 | CONFIRMED | `app/Http/Controllers/Api/ExtensionController.php:49,57,67,87,105 @934b76b8` - all five writes return `response()->json($this->payload($claims, $user->refresh()))` (store with 201); `state()` returns `$this->payload(...)` at `:40` |
| C7 | CONFIRMED | `app/Http/Controllers/Api/ExtensionController.php:191 @934b76b8` - `writer()` aborts 403 with `error` = `'identity'` when `ExtensionViewers::twitchId($claims) === null`; also asserted by `ExtensionPanelDesignsTest.php:102-103` |
| C8 | CONFIRMED | `tests/Feature/ExtensionPanelOwnTest.php:130-152 @934b76b8` - save, pick, hold, then `POST api.extension.mint` asserts `outcome` `minted` and `number` = the held number; state shows `ducks.0.number` = it; passed (6/6) |
| C9 | CONFIRMED | `tests/Feature/ExtensionPanelOwnTest.php:154-166 @934b76b8` - for a shared and an unshared token, the encoded state contains neither `card_url` nor `overlabels` (and has no `designer_url` key); passed |
| C10 | CONFIRMED | `app/Http/Controllers/Api/ExtensionController.php:169-173 @934b76b8` - `array_map` adds `'pattern' => DuckSheens::CATALOGUE[$sheen['key']]['pattern']` to `DuckSheens::closetList(...)`; `app/Services/Ducks/DuckSheens.php` is not in `git diff --stat 16c3a324 934b76b8` |
| C11 | CONFIRMED | `resources/js/extension/panelStore.ts:192-199 @934b76b8` - `/pick` is posted only when `typed !== state.picks?.number` (also requires `typed !== null` and `!state.picks?.random`); when the returned `picks.number !== typed` it returns before `/hold` and `buy()` (`:261-265`, the only `useBits` call) |
| C12 | CONFIRMED | `resources/js/extension/panelStore.dom.test.ts:53-82 @934b76b8` - three cases: `/pick` then `/hold` then `useBits('duck-mint')`; a random draw stops with no `/hold` and no `useBits`; the picked number posts only `/hold`. `npx vitest run` on it: passed |
| C13 | CONFIRMED | `resources/js/ducks/card/mountCard.ts:560-566 @934b76b8` - the returned function calls `cancelAnimationFrame(frameId)`, `observer?.disconnect()` (the `ResizeObserver` from `:549`) and `gl?.getExtension('WEBGL_lose_context')?.loseContext()` |
| C14 | CONFIRMED | `resources/js/ducks/card/mountCard.ts:214 @934b76b8` - `verb: options.verb ?? 'MINTED'`; `resources/js/extension/DuckCard.vue:19` passes `verb: 'OWNED'`; `resources/js/ducks/card/mintedCard.ts:19` calls `mountCard(canvas, data)` with no options |
| C15 | CONFIRMED | `app/Services/Ducks/MintedDucks.php:46-51 @934b76b8` - `config('app.ducks_cards_links') ? 'https://'.self::CARDS_HOST.'/'.$number : route('ducks.minted.show', $number)`, `CARDS_HOST = 'ducks.cards'` (`:39`) |
| C16 | CONFIRMED | `config/app.php:84 @934b76b8` - `(bool) env('DUCKS_CARDS_LINKS', false)`; `grep DUCKS_CARDS_LINKS config/ .github/` finds only that line, none in `config/deploy.yml` |
| C17 | CONFIRMED | `tests/Feature/MintedDuckCardTest.php:167-180 @934b76b8` - `https://ducks.cards/<n>` 200, and 404 for `/@quietfox`, `/`, `/ducks`, `/login`, `/api/extension/v1/state`, `/ducks/minted/<n>` (plus `/@<n>`, `/0<n>`, an unminted number); passed (10/10) |
| C18 | CONFIRMED | `app/Services/Ducks/Extension/MintAnnouncement.php:47-51 @934b76b8` - `"{$name} just claimed Duck #".number_format($number).'. '.MintedDucks::cardUrl($number)` |
| C19 | CONFIRMED | `app/Http/Controllers/Api/Internal/BotDuckController.php:124-129 @934b76b8` - when `MintedDucks::find($number)` is non-null, returns `'Duck #'.number_format($number).' is owned by '.($design->user->name ?? 'someone').'. '.MintedDucks::cardUrl($number)` |
| C20 | CONFIRMED | `app/Http/Controllers/Api/Internal/BotDuckController.php:100-108 @934b76b8` - falls through to `"@{$displayName} you don't own a duck yet."`, no URL, when the active design has no number or no card |
| C21 | UNVERIFIABLE | tagged [unverified] |
| C22 | UNVERIFIABLE | tagged [unverified] |

### Surface
Complete.

### Findings
- **F1** test narrower than its claim - C2 says `ExtensionPanelViewerTest` "makes no account when a viewer only looks" asserts a `GET /api/extension/v1/state` creates no user, but that test (`tests/Feature/ExtensionPanelViewerTest.php:40-45 @934b76b8`) only calls `ExtensionViewers::find()` and sends no request; the route-level assertion is `ExtensionPanelDesignsTest.php:65-73` "shows a viewer who only looks their state, and makes no account". Restate C2 in a new claim naming that test.

### Notes
- `resources/js/extension/OwnedDucks.vue` was added in aedbfe8d and deleted in d5c9d6fa; it is not in the net diff, so Surface rightly omits it.
- C1: `forWrite()` also returns null for an unshared id, a banned account or a trashed one (`ExtensionViewers.php:76-88`); C3 covers that, so the omission in C1 is wording only.
- C21 names `extension/dist`, which is gitignored (`.gitignore:8`) and produced by `npm run build:extension`; no test inspects it, so `[unverified]` was the only tag that fit. Not built during this audit.
- `vite.extension.config.mts` also adds `plugins: [vue()]`, which the Surface line (only `publicDir`) does not name; the Vue panel lines in Surface account for it.
- Tests run: `php artisan test` on ExtensionPanelViewerTest, ExtensionPanelDesignsTest, ExtensionPanelOwnTest, MintedDuckCardTest (32 passed); `npx vitest run` on panelStore.dom.test.ts, panelView.test.ts, duckDesignEditing.test.ts (16 passed).
