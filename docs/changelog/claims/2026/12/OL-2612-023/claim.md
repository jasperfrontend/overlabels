## OL-2612-023 - feat(products): install page, designer and settings page link to each other

**Shipped:** 2026-12-19
**Commit:** `git log --grep=OL-2612-023`

### Surface
- `resources/recipes/recipe-manifest.schema.json` - new optional `settings` object: `texts[]`, `links[]` of `{label, route}`
- `app/Services/Recipes/RecipeManifestValidator.php` - new `settingsErrors()`, merged into `semanticErrors()`
- `app/Support/ProductSettings.php` - new: `forInstallPage()` and `backFor()`
- `app/Http/Controllers/ProductController.php` - `product.settings` prop on the install page
- `app/Http/Controllers/Settings/ChatArtSettingsController.php` - `back` prop
- `app/Http/Controllers/Settings/PlinkoSettingsController.php` - `back` prop
- `app/Http/Controllers/Settings/TowerIntegrationController.php` - `back` prop
- `app/Http/Controllers/Settings/CheckinIntegrationController.php` - `back` prop
- `app/Http/Controllers/Settings/DuckSettingsController.php` - `back` prop
- `resources/js/pages/products/show.vue` - "Tweak the settings" step between "Make it yours" and "Good to know"
- `resources/js/components/ProductSettingsBack.vue` - new: the two links back
- `resources/js/pages/settings/integrations/chat-makes-art.vue` - mounts `ProductSettingsBack`
- `resources/js/pages/settings/integrations/plinko.vue` - mounts `ProductSettingsBack`
- `resources/js/pages/settings/integrations/tower.vue` - mounts `ProductSettingsBack`
- `resources/js/pages/settings/integrations/checkin.vue` - mounts `ProductSettingsBack`
- `resources/js/pages/settings/integrations/ducks.vue` - mounts `ProductSettingsBack`
- `resources/recipes/chat-makes-art/manifest.json` - `settings` block
- `resources/recipes/chat-plinko/manifest.json` - `settings` block
- `resources/recipes/chat-tower/manifest.json` - `settings` block
- `resources/recipes/chat-checkin/manifest.json` - `settings` block
- `resources/recipes/duckn-quack/manifest.json` - `settings` block
- `tests/Feature/ChatArtSettingsTest.php` - two new tests
- `tests/Feature/ProductSettingsLinksTest.php` - new file

### Claims
- **C1** [code] `RecipeManifestValidator::settingsErrors()` reports `/settings/links/N/route` when the named route does not exist or has parameter names.
- **C2** [code] `ProductSettings::forInstallPage()` returns null when the manifest declares neither texts nor links, and otherwise resolves each link's route to a URL with `route()`.
- **C3** [code] `ProductSettings::backFor($routeName)` returns the first listed manifest whose `settings.links` names that route, with `products.manage` and, only when `ProductDesigner::declared()` is non-null, `products.design`.
- **C4** [code] The install page draws the "Tweak the settings" buttons only when `installed` is set; before that the step is greyed and has text only.
- **C5** [code] Each link renders as a `btn-secondary` `Link` in its own `div`.
- **C6** [code] `ProductSettingsBack.vue` renders the designer link only when `back.designer` is set, and the installer link with `ml-auto`.
- **C7** [test] `ProductSettingsLinksTest` asserts, for all five products, the install-page URL and the exact `backFor()` result.
- **C8** [test] `ChatArtSettingsTest` asserts the install page and settings page props, and that an unknown route and a route with parameters are refused.
- **C9** [unverified] The refusal test was not run against the tree without `settingsErrors()`.

### Unchanged
- The "Good to know" notes are untouched, including the Chat Makes Art note naming "the Chat Makes Art settings" without a link.
- Manifest `version` numbers were not bumped; the block changes no install.

### Risk
`backFor()` reads every listed manifest per settings-page request. The Tower and Checkin settings pages open without the product installed, so their links show there too and lead to the product page.
