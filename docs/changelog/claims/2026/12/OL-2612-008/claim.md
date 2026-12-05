## OL-2612-008 - docs(claims): record what OL-2612-007 changed about the Duck Designer login and viewer gate

Remedies OL-2612-007 audit F1, F2.

**Shipped:** 2026-12-05
**Commit:** `git log --grep=OL-2612-008`

### Surface
- `docs/changelog/claims/2026/12/OL-2612-007/remedy.md` - remedy of the OL-2612-007 audit

### Claims
- **C1** [code] `DuckDesignerAuthController` logs a banned user in with `Auth::login($user)` (no remember) and redirects to `notices.banned`, instead of answering 404 without logging them in (supersedes OL-2611-056 C13, audit F1).
- **C2** [test] DuckDesignerRoleTest "a banned viewer is sent to the ban page and nowhere else" asserts the duck callback redirects a banned duck_designer to `notices.banned`, then that `/ducks` answers 404 and `/banned` answers 200 (supersedes OL-2611-056 C13, audit F1).
- **C3** [code] `RestrictDuckDesigners::closedToViewers()` returns false for a route whose name starts with `ducks.` or `notices.` or is `logout`, so every `notices.*` route is open to a duck_designer (corrects OL-2611-056 C15, audit F2).
- **C4** [test] DuckDesignerRoleTest "every route behind a login is closed to a viewer, except the duck pages, their notices and logout" expects a login-gated route to be open to a viewer exactly when its name starts with `ducks.` or `notices.` or is `logout` (corrects OL-2611-056 C15, audit F2).
