## Audit of OL-2612-054 - fix(admin): an install page opened after the first install no longer says what a signup came for

**Audited:** 2026-12-30
**Commit:** 6d2f3be69c4b83be58b302f3426b2331a79bd4b8 (also HEAD at the time of the audit)
**Verdict:** CLEAN

### Claims
| Claim | Verdict | Evidence |
|-------|---------|----------|
| C1 | CONFIRMED | `app/Http/Controllers/Admin/AdminFunnelController.php:313 @6d2f3be6` - `$installedAt === null \|\| $row['install_page_at'] <= $installedAt`; line 317 takes `entry_slug`, then `install_page_slug` only if that holds, then `installed_slug` |
| C2 | CONFIRMED | `tests/Feature/WelcomeFunnelTest.php:261 @6d2f3be6` - `came_for` is `chat-checkin` after a `travel(1)->days()` between install and page; ran, passed |
| C3 | CONFIRMED | `tests/Feature/WelcomeFunnelTest.php:263 @6d2f3be6` - `came_for` is `chat-tower` after a `travel(5)->minutes()` between page and install; ran, passed |
| C4 | UNVERIFIABLE | tagged [unverified] |
| C5 | CONFIRMED | `tests/Feature/WelcomeFunnelTest.php:195-196 @6d2f3be6` - `install_page_slug` on the user, `install_page_at` on the journey; the only user `install_page_at` assertion (line 190) is the null one for the other account; ran, passed |
| C6 | CONFIRMED | `app/Support/WelcomeFunnel.php:87 @6d2f3be6` - `self::stamp($user, 'install_page_at', ['install_page_slug' => $slug])` |

### Surface
Complete.

### Findings
None.

### Notes
- Test run: `php artisan test --filter=WelcomeFunnelTest`, 16 passed (159 assertions).
