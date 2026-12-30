## Audit of OL-2612-058 - fix(admin): Void users name only a product whose install page was opened

**Audited:** 2026-12-31
**Commit:** `55e9f583`; HEAD is the same commit
**Verdict:** CLEAN

### Claims
| Claim | Verdict | Evidence |
|-------|---------|----------|
| C1 | CONFIRMED | `app/Support/SignupJourneys.php:181-186 @55e9f583` - `install_page_at !== null && installed_at === null` gives `dialog_card_slug`, anything else `product_slug`; return type `?string` |
| C2 | CONFIRMED | `app/Http/Controllers/Admin/AdminVoidUserController.php:67` and `:108 @55e9f583` - both send `SignupJourneys::furthestSlug($journey)` |
| C3 | CONFIRMED | `tests/Feature/SignupJourneyTest.php:402 @55e9f583` - `$picked` opens `/products/chat-plinko/install?from=welcome-dialog`, then `/products/chat-tower`; `chat-plinko` asserted on list and detail page; passed |
| C4 | CONFIRMED | same test - `$unknown` opens `/products/chat-tower`, then `/products/chat-plinko/install` without `from`; null asserted on list and detail page; passed |
| C5 | CONFIRMED | same test - `$installed` picks `chat-plinko` with `from=welcome-dialog`, then `SignupJourneys::reached(..., 'installed', 'chat-tower')`; `chat-tower` asserted on list and detail page; passed |
| C6 | UNVERIFIABLE | tagged [unverified]; a run against the tree before the fix |

### Surface
Complete.

### Findings
None.

### Notes
- Ran `php artisan test --filter=SignupJourneyTest`: 38 passed (354 assertions).
- The C5 case records the install by calling `SignupJourneys::reached()` directly, not by posting the install form; the form reaches the same method through `WelcomeFunnel::installed()` (`app/Http/Controllers/ProductController.php:479 @55e9f583`).
