## OL-2612-006 - fix(versions): an update always keeps its "Before the upgrade" snapshot

**Shipped:** 2026-12-04
**Commit:** `git log --grep=OL-2612-006`

Settles a note in the audit of OL-2612-004: an overlay unchanged since its install got no
"Before the upgrade" snapshot, because the snapshot equalled the install revision and was skipped as
a duplicate. A product with several such overlays then had no "Back to version N", and a one-overlay
product had no "Kept before a change" entry, contrary to `/help/history-and-updates`.

### Surface
- `app/Services/Revisions/OverlayRevisions.php` - `record()` gains `bool $always = false`, which skips the duplicate check
- `app/Services/Recipes/ProductUpgrade.php` - the in-place upgrade records its snapshot with `always: true`
- `tests/Feature/ProductUpgradeTest.php` - two new tests; `twoOverlayInstall()` gains `$styled`

### Claims
- **C1** [code] `OverlayRevisions::record()` with `always: true` writes a revision even when its state hash and product version equal the latest revision's.
- **C2** [code] The only caller passing `always: true` is the in-place branch of `ProductUpgrade::upgrade()`; the restore snapshot in `RevisionRestore::restore()` is unchanged.
- **C3** [test] "keeps a snapshot to go back to even when nothing changed since the install" and "offers Back for a two-overlay product nobody restyled" both failed before the fix and pass after it.

### Unchanged
- Which authors always record (`ALWAYS_RECORD`) is unchanged.
