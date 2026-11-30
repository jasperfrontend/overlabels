## Audit of OL-2611-056 - feat(ducks): Duck Designer, viewers design their own Duck'n Quack duck

**Audited:** 2026-11-30
**Commit:** 45f8fa22 (the only commit with the trailer: changelog and claim only). The claim's **Commit** line names the range `9c9a76e7^..45f8fa22`, so that range was audited as one diff: 9c9a76e7, acd2b081, 4b4cb1ea, 1f96b70c, ca08f7b6, 05bc6cdd, a1ca1ab9, af25f282, f826e1a0, 45f8fa22. HEAD is 45f8fa22, so @45f8fa22 and @HEAD are the same tree.

**Verdict:** FINDINGS

### Claims
| Claim | Verdict | Evidence |
|-------|---------|----------|
| C1 | CONFIRMED | `resources/js/ducks/duckSprites.ts:596-597 @45f8fa22` - `duckPixels(i)` returns `designPixels(speciesDesign(i))`; `drawDuckAtlas`/`paintAtlasRow` (same file) and `paintDesign()` (`duckDesignCanvas.ts:21 @45f8fa22`) all draw through `designPixels()` |
| C2 | CONFIRMED | `duckSprites.ts:606,689,691 @45f8fa22` - `preset = speciesByKey(sp.preset)`; marks read `preset?.marks`, outline `preset?.out ?? OUTLINE`; no `sp.marks`/`sp.out` read remains in the file |
| C3 | CONFIRMED | `resources/js/ducks/duckDesign.test.ts:52-54 @45f8fa22` - compares `fingerprint(duckPixels(i))` for all species to `BUILT_IN_FINGERPRINTS` (27 entries); `npm test -- resources/js/ducks/duckDesign.test.ts resources/js/ducks/duckDesignStore.test.ts` passed, 10 tests |
| C4 | UNVERIFIABLE | tagged [unverified]; see F1 - running the pre-refactor `duckPixels()` from `resources/js/ducks/duckSprites.ts @9c9a76e7^` through the test's FNV-1a fingerprint reproduced all 27 values in the list, in order |
| C5 | CONFIRMED | `app/Services/Ducks/DuckDesignRules.php:181,184,196,215-221,223-235 @45f8fa22` - allowed keys are REQUIRED_COLOURS (`H K N R F W S T B`), OPTIONAL_COLOURS (`P E`), `patch`, `crest`, `tail`, FLAGS (5), `preset`; any other key adds a problem; required missing or not `#rrggbb` adds a problem; optional checked only when present |
| C6 | CONFIRMED | `tests/Feature/DuckDesignTest.php:31-56 @45f8fa22` - reads `duckSprites.ts` and holds PRESETS (27, in order), PATCHES, CRESTS, TAILS, FLAGS and the union of REQUIRED_COLOURS + OPTIONAL_COLOURS to it; passed |
| C7 | CONFIRMED | `app/Models/DuckDesign.php:31,44-46,51-52 @45f8fa22` - `PUBLIC_ID_LENGTH = 10`; `creating` sets `public_id = Str::lower(Str::random(self::PUBLIC_ID_LENGTH))`; `updating` throws `LogicException` |
| C8 | CONFIRMED | `app/Http/Controllers/Ducks/DuckDesignerAuthController.php` `redirect()` @45f8fa22 - `$driver->setScopes([])->redirect()`; `vendor/socialiteproviders/twitch/Provider.php:18` default `['user:read:email']`, and `AbstractProvider::setScopes()` replaces rather than merges (`vendor/laravel/socialite/src/Two/AbstractProvider.php:411`) |
| C9 | CONFIRMED | `tests/Feature/DuckDesignerRoleTest.php:57-64 @45f8fa22` - asserts `$query['scope'] ?? ''` is `''`; passed |
| C10 | UNVERIFIABLE | tagged [unverified] |
| C11 | CONFIRMED | `routes/web.php:479-484 @45f8fa22` - the callback closure's first statement is `if (session()->pull(DuckDesignerAuthController::FLOW_KEY)) return app(DuckDesignerAuthController::class)->callback(request());` |
| C12 | CONFIRMED | `DuckDesignerRoleTest.php:66-85 @45f8fa22` - asserts null `access_token`, `refresh_token`, `webhook_secret`, `twitch_scopes`, `twitch_data`, `eventsub_auto_connect` false, `UserRegistered` not dispatched, `SetupUserEventSubSubscriptions` not pushed, `Http::assertNothingSent()`; passed |
| C13 | CONFIRMED | `DuckDesignerRoleTest.php:101-109 @45f8fa22` - `assertNotFound()` and `assertGuest()`; passed |
| C14 | CONFIRMED | `DuckDesignerRoleTest.php:111-131 @45f8fa22` - role `user`, designs count 1, `User::count()` 1, `UserRegistered` dispatched, `SetupUserEventSubSubscriptions` pushed; passed |
| C15 | CONFIRMED | `app/Http/Middleware/RestrictDuckDesigners.php:25,31-32,45-58 @45f8fa22` - `LOGIN_MIDDLEWARE` is `auth, auth.redirect, admin.role, twitch.token, verified`, plus `auth:*`, `RedirectIfUnauthenticated`, `Authenticate`; `ducks.*` and `logout` exempt; `abort(404)` |
| C16 | CONFIRMED | `DuckDesignerRoleTest.php:133-148 @45f8fa22` - iterates `Route::getRoutes()` and asserts `closedToViewers()` per route, with more than 100 closed; passed |
| C17 | CONFIRMED | `DuckDesignerRoleTest.php:150-158 @45f8fa22` - asserts 404 on `/dashboard`, `/settings/integrations`, `/templates` for a duck_designer; passed. The only code that 404s on `isDuckDesigner()` is `RestrictDuckDesigners.php:31 @45f8fa22` (grep of `app routes bootstrap resources/views`). The run with the middleware unregistered was not done (see Notes) |
| C18 | CONFIRMED | `app/Services/IdleAccountSweep.php:83 @45f8fa22` - `->where('role', '!=', User::ROLE_DUCK_DESIGNER)` |
| C19 | CONFIRMED | `DuckDesignerRoleTest.php:172-192 @45f8fa22` - idle viewer and its designs deleted; recent-login, recent-design, banned viewers and a streamer kept; passed |
| C20 | CONFIRMED | `app/Http/Controllers/Ducks/DuckDesignController.php:26,55-59 @45f8fa22` - `MAX_SAVED = 10`; at count >= 10 throws `ValidationException` keyed `design` |
| C21 | CONFIRMED | `DuckDesignController.php:45-65,97-107 @45f8fa22` - `store()` writes no `active_duck_design_id`; `activate()` sets it to a design from `$user->duckDesigns()` (`firstOrFail`) or null; grep of `app/` and `routes/` finds no other write to `active_duck_design_id` |
| C22 | CONFIRMED | `database/migrations/2026_11_30_100000_add_active_duck_design_to_users.php:17 @45f8fa22` - `foreignId(...)->nullable()->constrained('duck_designs')->nullOnDelete()` |
| C23 | CONFIRMED | `app/Services/Ducks/DuckService.php:192,217-229 @45f8fa22` - `join()` sets `design_public_id` from `activeDesignFor($twitchId)`, which returns null for null/empty id, no user with an active design, or `isBanned()` |
| C24 | CONFIRMED | `database/migrations/2026_11_30_110000_add_design_to_ducks.php:22 @45f8fa22` - plain `string('design_public_id', 16)->nullable()`, no constraint |
| C25 | CONFIRMED | `tests/Feature/DuckDesignPondTest.php:98-110 @45f8fa22` - 30 designed ducks, JSON of `broadcastWith()` under `10 * 1024` bytes; passed |
| C26 | CONFIRMED | `DuckDesignController.php:84-94 @45f8fa22` - `firstOrFail()` on unknown id, `abort(404)` on missing or banned owner, header `public, max-age=31536000, immutable`; route named at `routes/api.php:177 @45f8fa22` |
| C27 | CONFIRMED | `app/Http/Middleware/RestrictOverlayHost.php:38-41,78 @45f8fa22` - `ALLOWED_ROUTES` includes `api.overlay.*`, matched with `Str::is()` |
| C28 | CONFIRMED | `resources/js/ducks/duckDesignStore.ts:19,48-55 @45f8fa22` - 404 stores null; other non-ok and fetch rejection set `retryAt = now + RETRY_MS` (15_000) |
| C29 | CONFIRMED | `resources/js/ducks/duckPond.ts:75,304-316 @45f8fa22` - `CUSTOM_ROWS = 64`; `atlasRow()` returns `d.species` when the design is not loaded (`!design`) or `designRows.size >= CUSTOM_ROWS` |
| C30 | UNVERIFIABLE | tagged [unverified] |
| C31 | CONFIRMED | `app/Http/Controllers/Admin/AdminDuckDesignController.php:51-62 @45f8fa22` - `delete()` then audit log `duck_design.deleted` with `design` in the metadata; `AdminDuckDesignTest.php:57-59` checks it and passed |
| C32 | CONFIRMED | `resources/js/pages/admin/ducks/index.vue:68-70,125 @45f8fa22` - posts to `route('admin.bans.store')` with `duration: 'permanent'`; ban button `v-if` excludes `entry.owner.admin` |
| C33 | CONFIRMED | `resources/js/components/ui/color-picker/ColorPicker.vue:55,144,262 @45f8fa22` - `opaqueHex` defaults false; `formatted()` returns `hex.slice(0, 7).toLowerCase()`; alpha slider and format buttons gated `v-if="!opaqueHex"`; hex field and Copy button gated `v-if="opaqueHex"` |
| C34 | CONFIRMED | `tests/Feature/DuckDesignPageTest.php:112-119 @45f8fa22` - calls `UserDeletionService::eraseAccount()`, asserts no designs left; passed |
| C35 | CONFIRMED | `DuckDesignPageTest.php:129-133 @45f8fa22` - asserts "Your duck" and no dashboard href; passed |

Tests run: `php artisan test` on DuckDesignerRoleTest, DuckDesignTest, DuckDesignPageTest, DuckDesignPondTest, AdminDuckDesignTest, DuckPondTest, DuckStormTest - 68 passed (830 assertions). Vitest: `duckDesign.test.ts`, `duckDesignStore.test.ts` - 10 passed.

### Surface
Complete. 45 paths in `git diff --name-only 9c9a76e7^ 45f8fa22` after the two exempt files, 45 Surface lines, no difference either way.

### Findings
- **F1** mistagged, checkable as [code] - C4 is tagged [unverified], but the pre-refactor `duckPixels()` is still in the repo at `resources/js/ducks/duckSprites.ts @9c9a76e7^`, and fingerprinting its output with the test's own FNV-1a function reproduced all 27 entries of `BUILT_IN_FINGERPRINTS` (`duckDesign.test.ts:21-49 @45f8fa22`) in order. The statement is true; a later claim can restate it as [code] against `9c9a76e7^`.

### Notes
- Unchanged lines hold: `SPECIES_COUNT` and the `SPECIES` entries are not in the diff (only `SPECIES.length`/`find` uses are), the IdleAccountSweep hunk is the one role line, `AdminBanController` is not in the diff, and the callback changes are the hand-off plus the `$upgradedViewer` branch (`routes/web.php` hunks @45f8fa22).
- C17's "fails with the middleware unregistered": a scratch Pest run with `removeMiddlewareFromGroup('web', RestrictDuckDesigners::class)` was refused permission and not run. The verdict rests on the middleware being the only source of these 404s.
- C18 adds a fifth kind of exclusion to `IdleAccountSweep::idle()` beside those recorded in OL-2611-001 C2. That does not make any OL-2611-001 line false, and this claim does not cite it.
- The nine feature commits in the range carry no `Changelog:` trailer. Only the claim's Commit line ties them to this ID.
- `routes/web.php @45f8fa22`: the Duck Designer block was inserted between the "Products:" comment and the `/products` routes that comment describes.
