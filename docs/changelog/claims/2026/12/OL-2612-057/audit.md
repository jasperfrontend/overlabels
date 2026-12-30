## Audit of OL-2612-057 - feat(dashboard): the welcome dialog lets new accounts pick a product, and the funnel follows it

**Audited:** 2026-12-31
**Commit:** `c5065433`, `bed1e167`, `1335688e` (named on the Commit line) and `f5be145d` (carries the trailer), audited as one diff `f580aa39..f5be145d`; HEAD is `f5be145d`
**Verdict:** FINDINGS

### Claims
| Claim | Verdict | Evidence |
|-------|---------|----------|
| C1 | CONFIRMED | `app/Support/WelcomePicker.php:19-35 @f5be145d` - stops at `count($slots)`, which is `welcome.products` plus the seasonal slot; skips null and already shown; `card()` returns null when not `listed` or without `hero` |
| C2 | CONFIRMED | `tests/Feature/DashboardWelcomeTest.php:84 @f5be145d` - asserts the three slugs, `toBeFile()` per image and `assertOk()` per `products.manage`; passed |
| C3 | CONFIRMED | `tests/Feature/DashboardWelcomeTest.php:114 @f5be145d` - passed |
| C4 | CONFIRMED | `tests/Feature/DashboardWelcomeTest.php:120 @f5be145d` - datasets `no-such-product`, `dice`, `ko-fi-alerts`; all three passed |
| C5 | CONFIRMED | `app/Http/Controllers/DashboardController.php:52 @f5be145d` - `$isNewUser ? app(WelcomePicker::class)->cards() : []` |
| C6 | CONFIRMED | `resources/js/components/WelcomeDialog.dom.test.ts:53 @f5be145d` - passed |
| C7 | CONFIRMED | `resources/js/components/WelcomeDialog.dom.test.ts:66,75,83 @f5be145d` - one POST, one POST, none; passed |
| C8 | CONFIRMED | `app/Support/WelcomeFunnel.php:95-100 @f5be145d` - the `dialog_card_at` stamp is inside `if ($viaDialog)` |
| C9 | CONFIRMED | `tests/Feature/WelcomeFunnelTest.php:311 @f5be145d` - passed |
| C10 | CONFIRMED | `tests/Feature/WelcomeFunnelTest.php:341 @f5be145d` - passed |
| C11 | CONFIRMED | `app/Support/WelcomeFunnel.php:124-130 @f5be145d` - `DB::transaction()` around `lockForUpdate()->first()`, `stamp()` and `save()` |
| C12 | CONFIRMED | `tests/Feature/WelcomeFunnelTest.php:371 @f5be145d` - passed |
| C13 | CONFIRMED | `app/Support/SignupJourneys.php:154 @f5be145d` - writes only when `$journey->installed_at === null` |
| C14 | CONFIRMED | `tests/Feature/WelcomeFunnelTest.php:418 @f5be145d` - passed |
| C15 | CONFIRMED | `app/Http/Controllers/Admin/AdminFunnelController.php:277,278,285 @f5be145d` - `banner_at` null, `dialog_at` from `dialog_all_at`, `on_stream_at` null |
| C16 | CONFIRMED | `tests/Feature/WelcomeFunnelTest.php:385 @f5be145d` - passed |
| C17 | CONFIRMED | `app/Http/Controllers/Admin/AdminFunnelController.php:74,80,102-106 @f5be145d` - `>=` from and `<` to on signups (322-323), deleted signups and installs (395-396); `config/app.php:97 @f5be145d` is `UTC` |
| C18 | CONFIRMED | `tests/Feature/WelcomeFunnelTest.php:446 @f5be145d` - passed |
| C19 | CONFIRMED | `resources/js/pages/admin/funnel/index.vue:260-262,639-648 @f5be145d` - in the table; the card view draws an outline whose tooltip says skipped (268, 588-594) |
| C20 | CONFIRMED | `resources/js/pages/admin/funnel/index.vue:147-149,174 @f5be145d` - `sub: true`, and `numbered()` gives a `sub` step `lost: 0` |
| C21 | CONFIRMED | `app/Support/SignupJourneys.php:164-174 @f5be145d`; used by the list, filter, detail page and `summary()` in `AdminVoidUserController.php @f5be145d` |
| C22 | CONFIRMED | `tests/Feature/SignupJourneyTest.php:384 @f5be145d` - passed |
| C23 | CONFIRMED | `tests/Feature/SignupJourneyTest.php:402 @f5be145d` - passed |

### Surface
Complete.

### Findings
- **F1** [broken] wrong product on Void users - "Got as far as" pairs the new step "An install page" with a product whose install page was never opened: `app/Http/Controllers/Admin/AdminVoidUserController.php:67` and `:108 @f5be145d` send `product_slug ?? dialog_card_slug`, and `product_slug` is the product page someone opened, while `furthest` is now `install_page`. Trigger: a new account picks Chat Plinko in the dialog, does not install it, then opens `/products/chat-tower`; the list (`void-users/index.vue:168`) and the detail page (`void-users/show.vue:88`) read "An install page (chat-tower)". Checked in tinker on an unsaved journey with those values: `install_page (chat-tower)`. Before this change the slug stood beside "A product page", where it was right. When `furthest` is `install_page`, show the product of that install page or none, and add a test with both a pick and a later product page.

### Notes
- Ran `php artisan test --filter=` for `DashboardWelcomeTest` (13 passed), `WelcomeFunnelTest` (24 passed) and `SignupJourneyTest` (37 passed), `npm test -- resources/js/components/WelcomeDialog.dom.test.ts` (5 passed) and `npm run typecheck` (no errors).
- F1 is limited to what admins read on Void users; stored data, the filter and the `void_by_step` counts are not affected.
- The lock in C11 protects a click from the dismissal, not the other way round: a click that read the user before the dismissal was saved can still drop `dialog_dismissed_at` from the user. The funnel then reads it from the journey (`AdminFunnelController.php @f5be145d`, `signups()`).
