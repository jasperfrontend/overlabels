## Audit of OL-2612-023 - feat(products): install page, designer and settings page link to each other

**Audited:** 2026-12-19
**Commit:** 9a95c2ef84a73d59f07acafd540874c65ca37c03 (the only commit carrying the trailer; it is HEAD at audit time, so @9a95c2ef and @HEAD are the same tree)

### Claims
| Claim | Verdict | Evidence |
|-------|---------|----------|
| C1 | CONFIRMED | `app/Services/Recipes/RecipeManifestValidator.php:333-346 @9a95c2ef` - `settingsErrors()` adds pointer `/settings/links/{$i}/route` when `getByName()` returns null and when `parameterNames() !== []`; merged at line 321 into `semanticErrors()`; same @HEAD |
| C2 | CONFIRMED | `app/Support/ProductSettings.php:30,33 @9a95c2ef` - each link's `url` is `route($link['route'])`; returns null when `$texts === [] && $links === []`; same @HEAD |
| C3 | CONFIRMED | `app/Support/ProductSettings.php:45-54 @9a95c2ef` - iterates `RecipeCatalog::listed()`, returns on the first manifest whose `settings.links` routes contain the name, `installer` = `route('products.manage', slug)`, `designer` = `route('products.design', slug)` only when `ProductDesigner::declared()` is non-null, else null; same @HEAD |
| C4 | CONFIRMED | `resources/js/pages/products/show.vue:1068-1080 @9a95c2ef` - step state is `installed ? 'extra' : 'later'`, texts always rendered (muted when not installed), links inside `<template v-if="installed">`; same @HEAD |
| C5 | CONFIRMED | `resources/js/pages/products/show.vue:1079-1080 @9a95c2ef` - `<div v-for="link in product.settings.links">` wrapping `<Link class="btn btn-secondary ...">`; same @HEAD |
| C6 | CONFIRMED | `resources/js/components/ProductSettingsBack.vue:19,29 @9a95c2ef` - designer `Link` has `v-if="back.designer"`; installer `Link` carries `ml-auto`; same @HEAD |
| C7 | CONFIRMED | `tests/Feature/ProductSettingsLinksTest.php @9a95c2ef` - dataset of five slugs asserts `forInstallPage()['links'][0]['url']` equals the settings route and `backFor()` `toBe` the exact `{name, installer, designer}` array. Ran `php artisan test --filter=ProductSettingsLinksTest`: 6 passed (11 assertions) |
| C8 | CONFIRMED | `tests/Feature/ChatArtSettingsTest.php @9a95c2ef` - asserts `product.settings.links.0.url` and `product.settings.texts` count 1 on the install page, `back.installer` and `back.designer` on the settings page, and pointer `/settings/links/0/route` for `settings.integrations.nope.show` and for `products.manage` (route `products/{slug}/install`, has a parameter per `php artisan route:list`). Ran `php artisan test --filter=ChatArtSettingsTest`: 11 passed (117 assertions) |
| C9 | UNVERIFIABLE | tagged [unverified] |

### Surface
Complete. All 23 diff paths other than the claim file and `docs/changelog/changelog-2026-12.md` are listed; no phantom paths.

### Findings
None.

### Notes
- C3's null-designer branch is not exercised by any test (all five products declare a designer); C3 is [code] and holds by reading.
- C5: the button `href` goes through `withLastMileHint(link.url, product.slug)` (`show.vue:1080 @9a95c2ef`), an existing helper, not mentioned in the claim.
- Unchanged lines hold: the `notes` arrays appear only as context in the manifest hunks, and no manifest `version` line is in the diff.
- Record check: `CLAUDE.md` "Tower and Checkin integration settings stay on their settings pages" is consistent with this change; OL-2609-084 records nothing this narrows.
