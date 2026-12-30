## OL-2612-054 - fix(admin): an install page opened after the first install no longer says what a signup came for

Remedies OL-2612-053 audit F1, F2.

**Shipped:** 2026-12-30
**Commit:** `git log --grep=OL-2612-054`

### Surface
- `app/Http/Controllers/Admin/AdminFunnelController.php` - `signups()` leaves `install_page_slug` out of `came_for` when that page was opened after the first install
- `tests/Feature/WelcomeFunnelTest.php` - one new test
- `docs/changelog/claims/2026/12/OL-2612-053/remedy.md` - new file: the outcome of that audit's findings

### Claims
- **C1** [code] In `AdminFunnelController::signups()`, for a row without an `entry_slug`, `came_for` is `install_page_slug` only when `$installedAt` is null or `install_page_at` is not later than `$installedAt`, and `installed_slug` otherwise (corrects OL-2612-053, audit F1).
- **C2** [test] `does not let an install page opened after the first install say what someone came for` asserts `came_for` is `chat-checkin` for an account that installed Chat Checkin and opened Chat Tower's install page a day later.
- **C3** [test] The same test asserts `came_for` is `chat-tower` for an account that opened Chat Tower's install page and installed Chat Checkin five minutes later.
- **C4** [unverified] Before the change in C1, the test failed on the assertion in C2 with `chat-tower` in place of `chat-checkin`.
- **C5** [test] `stamps the install page only while that product is not installed` asserts, for an account that opens the page before installing, `install_page_slug` on the user and `install_page_at` on the journey; it does not assert `install_page_at` on the user (corrects OL-2612-053 C5, audit F2).
- **C6** [code] `WelcomeFunnel::openedInstallPage()` writes `install_page_at` and `install_page_slug` to the user in one `stamp()` call (corrects OL-2612-053 C5, audit F2).

### Unchanged
- `WelcomeFunnel::openedInstallPage()` still stamps the first install page an account opens, also when it already installed another product; the order is judged where the funnel page reads the stamp, and the method is not in the diff.
- `AdminFunnelController::path()` takes the earlier of the install page and the install, so a later install page does not move a signup to another path; it is not in the diff.
