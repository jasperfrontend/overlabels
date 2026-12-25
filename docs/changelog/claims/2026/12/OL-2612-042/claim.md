## OL-2612-042 - docs(claims): name the earlier claims the product navigation strip supersedes

Remedies OL-2612-041 audit F1.

**Shipped:** 2026-12-26
**Commit:** `git log --grep=OL-2612-042`

### Surface
- `docs/changelog/claims/2026/12/OL-2612-041/remedy.md` - new file

### Claims
- **C1** [code] `App\Support\ProductSettings` has one method, `forInstallPage()`; `backFor()` does not exist (supersedes OL-2612-023 C3, audit F1).
- **C2** [code] `resources/js/components/ProductSettingsBack.vue` does not exist (supersedes OL-2612-023 C6, audit F1).
- **C3** [test] `ProductSettingsLinksTest` has one test, `it links the install page to the settings page`, which asserts for five products that the first `forInstallPage()` link is the `products.settings.<slug>` route; it asserts nothing about a way back (supersedes OL-2612-023 C7, audit F1).
- **C4** [test] `ProductNavTest` `it opens the install page for Tower and Checkin settings without the product` asserts that `/products/chat-tower/settings` and `/products/chat-checkin/settings` redirect to the product's `/install` page for an account without the product (supersedes the OL-2612-023 Risk line "The Tower and Checkin settings pages open without the product installed", audit F1).
- **C5** [code] `products/show.vue` passes `:installed="nav !== null"` to `ProductsLayout.vue`, which draws its category entries only when `installed` is not set, so the product page has them only before the install (supersedes "on the product page too" in OL-2609-088 C9 for an installed product, audit Notes).
- **C6** [code] The "Got questions?" line in `products/show.vue` is drawn on `v-if="nav"`, outside the thank-you `v-if` (supersedes "inside the thank-you `v-if`" in OL-2611-050 C18, audit Notes).

### Unchanged
- `ProductSettings.php`, `ProductsLayout.vue`, `products/show.vue`, `ProductSettingsLinksTest.php` and `ProductNavTest.php` are described here and are not in the diff.
