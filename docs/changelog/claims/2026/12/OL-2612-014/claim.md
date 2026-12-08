## OL-2612-014 - docs(claims): restate which test pins that looking at the panel makes no account

Remedies OL-2612-013 audit F1.

**Shipped:** 2026-12-08
**Commit:** `git log --grep=OL-2612-014`

### Surface
- `docs/changelog/claims/2026/12/OL-2612-013/remedy.md` - new; the remedy of the OL-2612-013 audit

### Claims
- **C1** [test] `ExtensionPanelDesignsTest` "shows a viewer who only looks their state, and makes no account" asserts a `GET` of `route('api.extension.state')` with a shared-identity token answers 200 and leaves no `User` row (trashed included) for that Twitch id (corrects OL-2612-013 C2, audit F1).
- **C2** [test] `ExtensionPanelViewerTest` "makes no account when a viewer only looks" sends no request; it asserts `ExtensionViewers::find()` returns null for an unknown Twitch id and leaves no `User` row (trashed included) for it (corrects OL-2612-013 C2, audit F1).

### Unchanged
- Both tests named above, and the `ExtensionViewers` and `ExtensionController` code they exercise, are not in the diff; only the record of which test asserts what changes.
