## OL-2611-056 - feat(ducks): Duck Designer, viewers design their own Duck'n Quack duck

**Shipped:** 2026-11-30
**Commit:** `git log --grep=OL-2611-056` is the changelog commit only. The feature is the range
`9c9a76e7^..HEAD` of that push: nine commits (D1 to D6 of the Duck Designer milestones, the colour
picker swap and its hex field, plus `acd2b081`, an unrelated storm-test steadying that sits inside
the range). Surface below lists every path in that range.

### Surface
- `app/Console/Commands/PruneIdleDuckDesigners.php` - new, `ducks:prune-designers`, deletes viewer accounts idle 90 days
- `app/Http/Controllers/Admin/AdminDuckDesignController.php` - new, `/admin/ducks` index and delete
- `app/Http/Controllers/Ducks/DuckDesignController.php` - new, designer page, save, delete, activate, public fetch
- `app/Http/Controllers/Ducks/DuckDesignerAuthController.php` - new, the zero-scope viewer login and its callback
- `app/Http/Middleware/RestrictDuckDesigners.php` - new, a duck_designer reaches no route behind a login except `ducks.*` and `logout`
- `app/Models/Duck.php` - `design_public_id` fillable, `design` in `toPond()`
- `app/Models/DuckDesign.php` - new, immutable model with a random `public_id`
- `app/Models/User.php` - `ROLE_DUCK_DESIGNER`, `isDuckDesigner()`, `duckDesigns()`
- `app/Services/Ducks/DuckDesignRules.php` - new, server validation of a design
- `app/Services/Ducks/DuckService.php` - `activeDesignFor()`, `join()` stores the chatter's active design id
- `app/Services/IdleAccountSweep.php` - excludes role `duck_designer`
- `bootstrap/app.php` - `RestrictDuckDesigners` appended to the web and api groups
- `database/factories/DuckDesignFactory.php` - new
- `database/migrations/2026_11_30_090000_create_duck_designs_table.php` - new table
- `database/migrations/2026_11_30_100000_add_active_duck_design_to_users.php` - `users.active_duck_design_id`
- `database/migrations/2026_11_30_110000_add_design_to_ducks.php` - `ducks.design_public_id`
- `resources/css/product-page.css` - `.dg-make` link style on gallery tiles
- `resources/help/pages/duckn-quack.md` - "Your own duck" section, keywords
- `resources/js/components/AppSidebar.vue` - Admin > Ducks link
- `resources/js/components/ducks/DuckCanvas.vue` - new, draws one design at a scale
- `resources/js/components/ui/color-picker/ColorPicker.vue` - optional `opaqueHex` prop
- `resources/js/ducks/duckDesign.test.ts` - new
- `resources/js/ducks/duckDesignCanvas.ts` - new, `paintDesign()`, `DESIGNER_PREVIEW_SCALE`
- `resources/js/ducks/duckDesignStore.test.ts` - new
- `resources/js/ducks/duckDesignStore.ts` - new, fetches and caches designs for the pond
- `resources/js/ducks/duckPond.ts` - 64 spare atlas rows, `atlasRow()` picks a duck's design row
- `resources/js/ducks/duckPondState.ts` - `PondDuck.design`
- `resources/js/ducks/duckSprites.ts` - `DuckDesign`, `designPixels()`, `speciesDesign()`, `speciesByKey()`, `DESIGN_PATCHES`, `paintAtlasRow()`, `drawDuckAtlas(extraRows)`
- `resources/js/pages/admin/ducks/index.vue` - new admin page
- `resources/js/pages/ducks/Designer.vue` - new designer page
- `resources/js/welcome/duckGallery.ts` - "Make this one yours" link on every tile
- `resources/recipes/duckn-quack/manifest.json` - `pitch.links` gains "Design your own duck"
- `resources/views/products/extras/duckn-quack/ducks.blade.php` - gallery copy and calls to action lead to the designer
- `resources/views/welcome/navbar.blade.php` - a duck_designer's button says "Your duck" and goes to `/ducks`
- `routes/admin.php` - `admin.ducks.index`, `admin.ducks.destroy`
- `routes/api.php` - `api.overlay.duck-design`
- `routes/console.php` - `ducks:prune-designers` daily at 04:30
- `routes/web.php` - `ducks.designer`, `ducks.login`, `ducks.designs.store`, `ducks.designs.destroy`, `ducks.active`; hand-off and viewer upgrade in the Twitch callback
- `tests/Feature/AdminDuckDesignTest.php` - new
- `tests/Feature/DuckDesignPageTest.php` - new
- `tests/Feature/DuckDesignPondTest.php` - new
- `tests/Feature/DuckDesignTest.php` - new
- `tests/Feature/DuckDesignerRoleTest.php` - new
- `tests/Feature/DuckPondTest.php` - the pinned pond-duck key list gains `design`
- `tests/Feature/DuckStormTest.php` - `acd2b081`: the dive test moves its hail batch out of the way

### Claims
- **C1** [code] `designPixels(design)` in `duckSprites.ts` is the one drawing path; `duckPixels(i)` returns `designPixels(speciesDesign(i))`.
- **C2** [code] In `designPixels()`, single-pixel marks and a non-standard outline come only from the species named by `design.preset` (`speciesByKey`), never from the design itself.
- **C3** [test] `duckDesign.test.ts` "draws all 27 built-ins pixel for pixel as before" compares each built-in's pixel grid fingerprint to a list recorded before the refactor.
- **C4** [unverified] The 27 fingerprints in that test were recorded from `duckPixels()` before `designPixels()` existed.
- **C5** [code] `DuckDesignRules::problems()` accepts only the keys `H K N R F W S T B` (required, `#rrggbb`), `P E` (optional, `#rrggbb`), `patch`, `crest`, `tail`, the five flags and `preset`; any other key is a problem.
- **C6** [test] `DuckDesignTest` holds `DuckDesignRules::PRESETS`, `PATCHES`, `CRESTS`, `TAILS`, `FLAGS` and the colour regions to `duckSprites.ts` by reading that file.
- **C7** [code] `DuckDesign` throws `LogicException` on `updating`; `public_id` is 10 lowercase alphanumerics generated on `creating`.
- **C8** [code] `DuckDesignerAuthController::redirect()` calls `setScopes([])` on the Twitch driver, replacing the provider's default `user:read:email`.
- **C9** [test] DuckDesignerRoleTest "the viewer login asks Twitch for no scopes at all, not even email" asserts the authorize URL's `scope` is empty.
- **C10** [unverified] A real Twitch login through `/ducks/login` showed a consent screen and returned the user (checked by Jasper with an alt account, 2026-11-30).
- **C11** [code] The Twitch callback route in `web.php` hands over to `DuckDesignerAuthController::callback()` on its first statement when the session holds `DuckDesignerAuthController::FLOW_KEY`.
- **C12** [test] DuckDesignerRoleTest "a new viewer becomes a duck_designer with none of the streamer setup" asserts no tokens, no webhook secret, no `twitch_data`, `eventsub_auto_connect` false, no `UserRegistered`, no `SetupUserEventSubSubscriptions`, no HTTP calls.
- **C13** [test] DuckDesignerRoleTest "a banned viewer gets the plain 404 and is not logged in".
- **C14** [test] DuckDesignerRoleTest "a viewer who logs in as a streamer is upgraded, set up as new, and keeps their ducks" asserts role `user`, `UserRegistered` dispatched, EventSub setup queued, designs kept, one user row.
- **C15** [code] `RestrictDuckDesigners::closedToViewers()` closes a route to a duck_designer when its gathered middleware includes `auth`, `auth.redirect`, `admin.role`, `twitch.token`, `verified`, any `auth:*`, `RedirectIfUnauthenticated` or `Authenticate`, unless its name starts with `ducks.` or is `logout`; the middleware answers 404.
- **C16** [test] DuckDesignerRoleTest "every route behind a login is closed to a viewer, except the duck pages and logout" walks every registered route.
- **C17** [test] DuckDesignerRoleTest "a viewer sees public pages and the designer, and 404s on the app" fails with the middleware unregistered from the web group.
- **C18** [code] `IdleAccountSweep::idle()` excludes `role = duck_designer`.
- **C19** [test] DuckDesignerRoleTest "viewers idle for 90 days are deleted with their ducks; active and banned ones stay".
- **C20** [code] `DuckDesignController::MAX_SAVED` is 10 and `store()` refuses an eleventh design with a `design` validation error.
- **C21** [code] `store()` never sets `active_duck_design_id`; only `activate()` does, and only to one of the user's own designs or null.
- **C22** [code] `users.active_duck_design_id` is a nullable foreign key to `duck_designs` with `nullOnDelete`.
- **C23** [code] `DuckService::join()` sets `design_public_id` from `activeDesignFor($twitchId)`, which returns null for no Twitch id, no active design, or a banned owner.
- **C24** [code] `ducks.design_public_id` has no foreign key, so a swimming duck keeps its id when the design is deleted.
- **C25** [test] DuckDesignPondTest "thirty custom ducks in one broadcast stay far under Reverb's 10 KB".
- **C26** [code] `DuckDesignController::fetch()` (route `api.overlay.duck-design`) answers 404 for an unknown id or a banned owner, and sends `Cache-Control: public, max-age=31536000, immutable`.
- **C27** [code] `api.overlay.duck-design` matches `RestrictOverlayHost::ALLOWED_ROUTES` (`api.overlay.*`).
- **C28** [code] `duckDesignStore.lookupDesign()` marks a design gone only on a 404; any other failure waits `RETRY_MS` (15 s) before asking again.
- **C29** [code] `duckPond.ts` reserves `CUSTOM_ROWS` (64) atlas rows; `atlasRow()` draws the duck's species until its design has loaded, and when the rows are full.
- **C30** [unverified] In a local pond a duck whose random species was 26 drew its owner's saved Hooded Merganser design.
- **C31** [code] `AdminDuckDesignController::destroy()` deletes the design and writes an `duck_design.deleted` audit row carrying the design.
- **C32** [code] The admin ducks page bans through the existing `admin.bans.store` with `duration: permanent`, and offers no ban button on an admin's design.
- **C33** [code] `ColorPicker` with `opaqueHex` hides the alpha slider and the format buttons, returns `hex.slice(0, 7)` lowercased, and shows a `#rrggbb` field with a Copy button; without it nothing changes.
- **C34** [test] DuckDesignPageTest "erasing an account takes its ducks with it" runs `UserDeletionService::eraseAccount()`.
- **C35** [test] DuckDesignPageTest "a logged-in viewer's navbar points at their duck, never the dashboard".

### Unchanged
- `DuckService::SPECIES_COUNT` and the `SPECIES` list in `duckSprites.ts` decide a duck's random species and are append-only by the server's species number; the designer adds no species, and neither list is in the diff.
- The 48-hour `IdleAccountSweep` rules for streamer accounts are what deletes idle sign-ups; only the role exclusion line moved, the activity tables and grace hours did not.
- `AdminBanController` already wipes sessions and audit-logs a ban; the admin ducks page posts to it unchanged rather than adding a second ban path.
- The streamer callback's scope bookkeeping, `getExtendedUserData()` and redirect logic serve streamer logins; apart from the first-line hand-off and the viewer upgrade branch they are not in the diff.

### Risk
Three migrations run on deploy (a new table, two nullable columns). No streamer action is needed.
The privacy policy does not yet describe viewer accounts, their designs or the 90-day deletion.
