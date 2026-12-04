## OL-2612-004 - feat(versions): overlay history, restore, and product updates

**Shipped:** 2026-12-04
**Commit:** `git log --grep=OL-2612-004` is the shipping commit (help page, changelog, this claim).
The part it ships is the eight commits before it, `b1d447d7..336cc831` (`git log --grep='(versions)'`).

### Surface
- `database/migrations/2026_12_04_130000_create_product_versions_table.php`, `..._140000_create_overlay_revisions_table.php` - new tables
- `app/Models/ProductVersion.php`, `app/Models/OverlayRevision.php` - new models
- `app/Services/Recipes/RecipeCatalog.php`, `app/Console/Commands/SyncRecipes.php` - a sync stores each version's overlay documents
- `app/Services/Revisions/OverlayRevisions.php` - new, records revisions from model events; scoped, flushed per request/command/job in `AppServiceProvider`
- `app/Models/OverlayTemplate.php`, `app/Models/OverlayControl.php` - `booted()` hooks report touched overlays
- `app/Services/Revisions/RevisionBackfill.php`, `app/Console/Commands/BackfillRevisions.php`, `docker/docker-entrypoint.sh` - `revisions:backfill` at deploy
- `app/Services/Revisions/RevisionRestore.php`, `app/Http/Controllers/OverlayRevisionController.php` - restore, and the downgrade
- `resources/js/components/templates/OverlayHistory.vue`, `resources/js/pages/templates/edit.vue` - the History tab
- `app/Services/Recipes/RecipeManifestValidator.php`, `resources/recipes/recipe-manifest.schema.json`, all 15 `manifest.json` - changelog as a list
- `resources/views/products/_whats-new.blade.php`, `page.blade.php`, `pitch.blade.php`, `resources/js/pages/products/index.vue` - What's new, Updated badge
- `app/Services/Recipes/ProductUpgrade.php` - new, the update and "Back to version N"
- `app/Services/Recipes/RecipeInstaller.php` - `overlayFromDocument()` and `createOverlay()` made public static
- `app/Http/Controllers/ProductController.php`, `resources/js/pages/products/show.vue`, `routes/web.php` - `products.upgrade`, `products.back`, the version box and its dialogs
- `app/Http/Controllers/Admin/AdminTemplateController.php`, `resources/js/pages/admin/templates/show.vue` - revision count on the admin template page
- `resources/help/pages/history-and-updates.md`, `resources/help/pages/index.md` - new guide
- Tests: `ProductVersionSyncTest`, `OverlayRevisionsTest`, `RevisionBackfillTest`, `RevisionRestoreTest`, `ProductChangelogTest`, `ProductUpgradeTest` (new); changelog fixture lines in five existing tests

### Claims
- **C1** [code] `OverlayRevisions::isLiveState()` is true for a control of type `counter` or `timer`, a `source_managed` control, or one with a non-null `source`; `stateOf()` stores no `value` for such a control.
- **C2** [code] `OverlayRevisions::record()` skips a write whose state hash and product version equal the latest revision's, except for the authors `install`, `upgrade`, `restore` and `backfill`.
- **C3** [code] A revision's `edited` defaults to false for `install` and `upgrade`, true for `streamer`, and the latest revision's value for any other author.
- **C4** [code] A control save that changes only its `value`, or only the timer keys `running`, `started_at`, `offset_seconds` in its config, does not touch the overlay's history.
- **C5** [code] `RevisionRestore::restore()` writes a `snapshot` revision before changing anything, never deletes a live-state control, and records the restore as author `restore` with the restored revision's `edited`.
- **C6** [code] When the restored revision's product version belongs to a different recipe row than the install's, and the install has exactly one overlay, `restore()` sets the install's `recipe_id` to that row (`pointInstallAt()`).
- **C7** [code] `ProductUpgrade::controlDiff()` carries a value only when the key exists in both versions, the type is equal, the type is not `expression`, and the value is a live-state control's or passes `valueAllowed()` (choices, then min and max for number and counter).
- **C8** [code] `ProductUpgrade::upgrade()` reads `isEdited()` for every overlay before writing anything. An unedited overlay keeps its id and slug; an edited one is renamed by `editedName()`, removed from `primitive_map['overlays']`, and its mapping ids removed from `primitive_map['alert_triggers']`.
- **C9** [code] The snapshot an in-place upgrade writes carries the product version id of the version being left, passed explicitly rather than inherited.
- **C10** [code] `ProductUpgrade::backPlan()` returns null for an install with fewer than two overlays, or when any of its overlays lacks a `snapshot` revision noted `snapshotNote(<current version>)`.
- **C11** [code] `ProductController::manage()` sends `upgrade` as null when `ProductUpgrade::plan()` throws a `RuntimeException`, and reports it.
- **C12** [code] `RecipeManifestValidator` refuses a manifest with no changelog entry for its own version, an entry for a higher version, two entries for one version, or entries not newest first.
- **C13** [test] `ProductUpgradeTest` (29) pins the in-place path (same id and slug, carried values, the three fallback reasons, snapshot then upgrade revision, install moved, ingredient answers kept), the edited path (old overlay's source, controls and values unchanged, new overlay at defaults, both static ids in `product_installs`, one instance, uninstall leaving the edited overlay), an edited Ko-fi alert keeping its mapping through an uninstall, Lists, integration settings and tower live data untouched, a two-overlay fixture taking both paths, and Back restoring both.
- **C14** [unverified] Mutants were caught: carry disabled, the edited decision removed, `pointInstallAt()` removed, the snapshot's version passed as null, the trigger ledger left unfiltered, the load counting skipped, Back not moving the install.
- **C15** [unverified] In Firefox on a local install: the History tab, preview and restore; the in-place Update dialog and result; the edited-path dialog and result; restore of "Before the upgrade" moving the install back. "Back to version N" was not clicked in a browser.

### Unchanged
- The overlay render endpoint and `OverlayRenderer.vue` are not in the diff: an overlay rewritten in place is reloaded through the existing `TemplateUpdated` broadcast.
- No product's version number changed: all 15 manifests are still version 1 (Twitch Chat 2), so no streamer sees an Update button until a product ships a version 2.

### Risk
- `revisions:backfill` runs in the entrypoint on every deploy and writes a first revision for every overlay without one; it is idempotent, and a failure is logged and does not stop the container.
- By the carry rule, a value the streamer never changed still carries, so a new default in version N does not reach an existing install. Built as specified; flagged for a decision.
- Product pages have no Assign flow for alerts, contrary to the spec's assumption; the edited-alert dialog points at the Triggers page instead.
