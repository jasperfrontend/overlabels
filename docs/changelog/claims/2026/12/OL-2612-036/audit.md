## Audit of OL-2612-036 - feat(overlay): add a Content-Security-Policy to the overlay page

**Audited:** 2026-12-22
**Commit:** 5d7e0d60b9a6b96b1aa4d2b8402bcde9ee648b10
**Verdict:** CLEAN

### Claims
| Claim | Verdict | Evidence |
|-------|---------|----------|
| C1 | CONFIRMED | `app/Http/Controllers/OverlayTemplateController.php:617-621 @5d7e0d60` - `serveAuthenticated()` makes the nonce and sets the header from `OverlayContentSecurityPolicy::forNonce($nonce)`; @HEAD is the same commit |
| C2 | CONFIRMED | `app/Support/OverlayContentSecurityPolicy.php:21-34 @5d7e0d60` - the four listed sources, and the hot file's URL only inside `if (Vite::isRunningHot())` |
| C3 | CONFIRMED | `app/Support/OverlayContentSecurityPolicy.php:36-42 @5d7e0d60` - `script-src`, `worker-src 'self' blob:`, `object-src 'none'`, `base-uri 'none'` and nothing else |
| C4 | CONFIRMED | `tests/Feature/OverlayContentSecurityPolicyTest.php:25-28 @5d7e0d60` - one `not->toContain` per named source; passed |
| C5 | CONFIRMED | `tests/Feature/OverlayContentSecurityPolicyTest.php:37,42 @5d7e0d60` - every `<script>` without `src` must carry the header's nonce, the list may not be empty, and the two nonces differ; passed |
| C6 | CONFIRMED | `tests/Feature/OverlayContentSecurityPolicyTest.php:51 @5d7e0d60` - each `<script src>` must start with a `script-src` source; passed |
| C7 | UNVERIFIABLE | tagged [unverified] |

`php artisan test --filter=OverlayContentSecurityPolicyTest`: 3 passed, 15 assertions.

### Surface
Complete.

### Findings
None.

### Notes
- The tests point Vite at a hot file that does not exist (`OverlayContentSecurityPolicyTest.php:16 @5d7e0d60`), so the dev-server branch of C2 is confirmed by reading only.
- The C6 test reads `<script src>` tags in the served HTML, not chunks imported at runtime, and has no guard against finding zero tags. The assertion count shows it checked two in this run.
- The tests ran against the `public/build` already on disk; no build was run for this audit.
