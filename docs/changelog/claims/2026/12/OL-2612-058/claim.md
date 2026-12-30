## OL-2612-058 - fix(admin): Void users name only a product whose install page was opened

Remedies OL-2612-057 audit F1.

**Shipped:** 2026-12-31
**Commit:** `git log --grep=OL-2612-058`

### Surface
- `app/Support/SignupJourneys.php` - new method `furthestSlug()`
- `app/Http/Controllers/Admin/AdminVoidUserController.php` - the list and the detail page take `product_slug` from it
- `tests/Feature/SignupJourneyTest.php` - one new test
- `docs/changelog/claims/2026/12/OL-2612-057/remedy.md` - new file: the outcome of the audit's finding

### Claims
- **C1** [code] `SignupJourneys::furthestSlug()` returns `dialog_card_slug`, which can be null, for a journey with an `install_page_at` and no `installed_at`, and `product_slug` for every other journey.
- **C2** [code] `AdminVoidUserController::index()` and `show()` both send `SignupJourneys::furthestSlug()` as `product_slug` (corrects what OL-2612-057 C21 shows beside "An install page", audit F1).
- **C3** [test] `names only a product whose install page was opened beside that step` asserts, on the list and on the detail page, `chat-plinko` for an account that picked it in the dialog and then opened the product page of `chat-tower`.
- **C4** [test] The same test asserts no product for an account that opened the product page of `chat-tower` and then the install page of `chat-plinko` without the dialog.
- **C5** [test] The same test asserts `chat-tower` for an account that picked `chat-plinko` in the dialog and then installed `chat-tower`.
- **C6** [unverified] Run before the fix, the test in C3 failed on the list with `chat-tower` where `chat-plinko` was expected.

### Unchanged
- `SignupJourneys::furthest()`, `furthestSql()` and the `void_by_step` counts decide the step itself; they are not in the diff.
- `void-users/index.vue` and `void-users/show.vue` already leave the brackets out when `product_slug` is null; neither is in the diff.
- `SignupJourneys::openedInstallPage()` still stores when an install page was opened and not which one; it is not in the diff.

### Risk
On Void users, an account that reached an install page without the dialog and did not install now reads
"An install page" with no product after it, also when it had opened that same product's page first.
