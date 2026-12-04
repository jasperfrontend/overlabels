## Audit of OL-2612-004 - feat(versions): overlay history, restore, and product updates

**Audited:** 2026-12-04
**Commit:** 8275d0af (the only commit with the trailer) plus the range the claim names, b1d447d7, ad8bb972, b5cf5405, 3edc568d, 8ef7e070, 8e2e868e, 0bd4efc9, 336cc831. All nine are audited as one diff, `git diff b1d447d7^ 8275d0af`. 8275d0af is HEAD, so every @8275d0af reading holds @HEAD.

### Claims
| Claim | Verdict | Evidence |
|-------|---------|----------|
| C1 | CONFIRMED | `app/Services/Revisions/OverlayRevisions.php:212-217 @8275d0af` - `in_array($control->type, LIVE_STATE_TYPES)` (`:39` `['counter','timer']`) `\|\| source_managed \|\| source !== null`; `:197-199` adds `value` only when `! isLiveState()` |
| C2 | CONFIRMED | `OverlayRevisions.php:142-147 @8275d0af` - returns null when `$latest->state_hash === $hash && $latest->product_version_id === $basedOn` and the author is not in `ALWAYS_RECORD` (`:42` `['install','upgrade','restore','backfill']`) |
| C3 | CONFIRMED | `OverlayRevisions.php:152-156 @8275d0af` - `$edited ?? match ($author) { 'install','upgrade' => false, 'streamer' => true, default => $latest?->edited ?? false }` |
| C4 | CONFIRMED | `app/Models/OverlayControl.php:115-123 @8275d0af` - `updated` touches only when `definitionChanged()`; `OverlayRevisions.php:220-234 @8275d0af` - false unless a `DEFINITION_FIELDS` column (`:33`, no `value`) changed or config differs once `TIMER_RUNTIME_KEYS` (`:36`) are stripped from both sides |
| C5 | CONFIRMED | `app/Services/Revisions/RevisionRestore.php:46 @8275d0af` - `record($template, 'snapshot', ...)` before any write; `:84-88` deletes only `! isLiveState()`; `:48-55` `as('restore', ..., RESTORE_NOTE, $revision->edited)` with `basedOn()` so it always records |
| C6 | CONFIRMED | `RevisionRestore.php:156-171 @8275d0af` - returns unless the instance holding the overlay has `count(overlays) === 1` and `recipe_id !== $revision->productVersion->recipe_id`, then sets and saves `recipe_id` |
| C7 | CONFIRMED | `app/Services/Recipes/ProductUpgrade.php:437-454 @8275d0af` - `default` when absent or `expression`, `type_changed` when types differ, `carry` only when `isLiveState() \|\| valueAllowed()`; `:476-498` checks choices first, then min/max for `number`/`counter` |
| C8 | CONFIRMED | `ProductUpgrade.php:119 @8275d0af` computes `isEdited()` for every existing overlay before `DB::transaction` (`:121`); in-place path `:128-139` leaves id and slug alone; `:241` renames by `editedName()`, `:152` replaces the ref's id in `overlays`, `:244-254` filters both `alert_triggers` lists |
| C9 | CONFIRMED | `ProductUpgrade.php:131 @8275d0af` - `record($template, 'snapshot', snapshotNote($to->version), null, $this->versionId($to->slug, $from, $ref))` |
| C10 | CONFIRMED | `ProductUpgrade.php:179-197 @8275d0af` - null when `count($overlayIds) < 2`, and null when any overlay has no `snapshot` revision noted `snapshotNote($instance->recipe->version)` |
| C11 | CONFIRMED | `app/Http/Controllers/ProductController.php:411 @8275d0af` - `'upgrade' => $upgradeTo ? $this->upgradePlan(...) : null`; `:685-693` catches `RuntimeException`, `report($e)`, returns null |
| C12 | CONFIRMED | `app/Services/Recipes/RecipeManifestValidator.php:161-203 @8275d0af` - errors for an empty list or a missing own-version entry, `$entryVersion > $version`, a version already `$seen`, and `$entryVersion > $previous` |
| C13 | CONFIRMED | `tests/Feature/ProductUpgradeTest.php @8275d0af` has 29 `it()` blocks. Each listed case is asserted: in place `:172-297`, edited path `:336-388` (fingerprint unchanged, defaults, `static_overlay_ids` `[$old->id, $new->id]`, one `RecipeInstance`, uninstall keeps the old one), Ko-fi alert `:390-412`, two overlays `:477-494`, Back `:496-511`, Lists/settings/tower `:559-578`. `php artisan test` on the six new test files: 71 passed (528 assertions) |
| C14 | UNVERIFIABLE | tagged [unverified] (mutation runs against trees that no longer exist) |
| C15 | UNVERIFIABLE | tagged [unverified] (Firefox observation) |

Unchanged: `OverlayRenderer.vue`, `OverlayTemplateController.php` and `app/Events/TemplateUpdated.php` are not in the diff. No top-level `"version"` line in any `manifest.json` is removed or added (`git diff ... -- 'resources/recipes/*/manifest.json'`: the only `"version"` lines are added ones inside the new changelog entries). 14 manifests are at version 1 and `twitch-chat-overlay` is at 2.

### Surface
Undisclosed: `app/Models/Recipe.php` - casts `changelog` to `array` (`:57 @8275d0af`) and retypes its `@property` from `string|null` to a list of entries (`:23`).

### Findings
- **F1** undisclosed path - `app/Models/Recipe.php:57 @8275d0af` adds `'changelog' => 'array'`, so every `Recipe` row's `changelog` attribute now reads as an array (or null) instead of a string, and Surface does not list the file; a remedy claim should add it.

### Notes
- Read from the code, not run (the scratch Pest run was not permitted): `ProductUpgrade.php:131` snapshots through `record()`, and `snapshot` is not in `ALWAYS_RECORD`. An unedited overlay whose state still matches its `install` revision therefore gets no "Before the upgrade" snapshot, and `backPlan()` (`:188-197`) then returns null, so a multi-overlay product nobody has restyled would get no "Back to version N". Every Back test sets values first through query-builder `update()` (`ProductUpgradeTest.php:466`, `:137-143`), so none covers this case.
- C5: the snapshot is skipped when nothing has changed since the latest revision (`OverlayRevisions.php:142-147`). This is deliberate and pinned by `RevisionRestoreTest.php:150`, so it is a wording point only.
- `twitch-chat-overlay` is already at version 2. The Unchanged line's "no Update button until a product ships a version 2" holds only if no install points at a v1 `recipes` row. `manage()` offers Update whenever the newest row's version is higher (`ProductController.php:357-358`), and prod data cannot be checked from the repo.
- Two docblocks are orphaned: `recentlyUpdated()` was inserted under `installedView()`'s docblock (`ProductController.php:1032-1050 @8275d0af`), and `changelogErrors()` under `semanticErrors()`'s (`RecipeManifestValidator.php:144-161 @8275d0af`). This is the same pattern OL-2612-003's audit noted.
- Surface names the five fixture-touched tests by count only (`IntegrationReadinessTest`, `ProductChatInstallsTest`, `ProductSlugRenameTest`, `RecipeAlertWiringTest`, `RecipeIngredientsTest`). Each gains a single changelog line; they were not run.
