## OL-2612-041 - feat(products): one navigation strip over an installed product, with its settings on board

**Shipped:** 2026-12-26
**Commit:** range `e01bff3e..` the commit carrying `Changelog: OL-2612-041` (`git log --grep=OL-2612-041`). Six commits, audit them as one diff: `git diff e01bff3e <that commit>`. Only the last commit carries the trailer, and it holds this claim and the changelog entry; the five before it were committed first.

### Surface
- `app/Support/ProductNav.php` - new file, builds the strip: name, tabs, the overlay Add to OBS adds
- `app/Support/ProductSettings.php` - `backFor()` removed, docblock rewritten
- `app/Http/Controllers/ProductController.php` - `nav` prop in `manage()` and `design()`
- `app/Http/Controllers/Settings/ChatArtSettingsController.php` - `nav` prop in place of `back`, docblock
- `app/Http/Controllers/Settings/CheckinIntegrationController.php` - `PRODUCT_SLUG`, `nav` in place of `back`, redirect without the product, redirect after disconnect
- `app/Http/Controllers/Settings/DuckSettingsController.php` - `nav` prop in place of `back`, docblock
- `app/Http/Controllers/Settings/PlinkoSettingsController.php` - `nav` prop in place of `back`, docblock
- `app/Http/Controllers/Settings/TowerIntegrationController.php` - the same changes as Checkin's
- `app/Http/Controllers/Settings/IntegrationController.php` - a product's integration is listed only once the product is installed
- `app/Http/Controllers/Settings/BotBuiltinsController.php` - `settings_url` per command
- `routes/settings.php` - five `products.settings.*` routes, the five old GETs turned into redirects
- `resources/js/components/ProductNavStrip.vue` - new file, the strip
- `resources/js/components/ProductSettingsBack.vue` - deleted
- `resources/js/components/AppSidebar.vue` - `activePrefix` on the Products item
- `resources/js/components/NavMain.vue` - reads `activePrefix`
- `resources/js/layouts/ProductsLayout.vue` - `strip` slot, `installed` prop that hides the category rail
- `resources/js/pages/products/show.vue` - draws the strip, reloads `nav` with `installed`, Discord line on every installed product
- `resources/js/pages/products/design.vue` - draws the strip, title row and back link removed, one sentence moved under the preview, preview pins lower
- `resources/js/pages/settings/bot/builtins/Index.vue` - links to `settings_url`
- `resources/js/pages/settings/integrations/chat-makes-art.vue` - strip, breadcrumb, Settings layout and back links removed
- `resources/js/pages/settings/integrations/checkin.vue` - the same, plus the Cancel link and the page title
- `resources/js/pages/settings/integrations/ducks.vue` - strip, breadcrumb, Settings layout and back links removed
- `resources/js/pages/settings/integrations/plinko.vue` - strip, breadcrumb, Settings layout and back links removed
- `resources/js/pages/settings/integrations/tower.vue` - the same, plus the Cancel link and the page title
- `resources/js/types/index.d.ts` - `ProductNav`, `ProductNavTab`, `NavItem.activePrefix`
- `resources/js/utils/integrationRows.ts` - a row with a product links to the product's settings
- `resources/js/utils/integrationRows.test.ts` - the expected Plinko address
- `resources/js/plinko/plinkoBoard.ts` - an address in a comment
- `resources/recipes/chat-checkin/manifest.json` - settings route, a note, the pitch note without its link
- `resources/recipes/chat-makes-art/manifest.json` - settings route
- `resources/recipes/chat-plinko/manifest.json` - settings route, one answer and one note reworded
- `resources/recipes/chat-tower/manifest.json` - settings route, one note reworded
- `resources/recipes/duckn-quack/manifest.json` - settings route
- `resources/recipes/recipe-manifest.schema.json` - the example route in a description
- `resources/help/pages/chat-makes-art.md` - two addresses
- `resources/help/pages/chat-plinko.md` - the address, "under Settings, Integrations" removed
- `resources/help/pages/chat-tower.md` - connecting by hand removed, a line about help with the bot, the address
- `resources/help/pages/checkin.md` - installing instead of connecting by hand, a line about help with the bot, where home is set
- `resources/help/pages/duckn-quack.md` - one address
- `CLAUDE.md` - a section on the strip, the Plinko settings address
- `tests/Feature/ProductNavTest.php` - new file
- `tests/Feature/ProductSettingsLinksTest.php` - new route names, the `backFor()` assertions removed
- `tests/Feature/IntegrationsPageOrderTest.php` - Tower and Checkin listed only with the product
- `tests/Feature/ChatArtSettingsTest.php` - new addresses, `nav.tabs` in place of `back`
- `tests/Feature/PlinkoCommandSettingTest.php` - new addresses
- `tests/Feature/ProductDucknQuackTest.php` - new addresses
- `tests/Feature/ProductPitchPageTest.php` - the pitch note has no settings link
- `tests/Feature/TowerCooldownSettingTest.php` - installs the product before opening its settings

### Claims
- **C1** [code] `ProductNav::for()` returns null when it is given no `RecipeInstance`.
- **C2** [code] `ProductNav::tabs()` adds a `design` tab only when `ProductDesigner::declared()` returns a designer and `ProductDesigner::overlayFor()` returns an overlay owned by the user.
- **C3** [code] `ProductNav::tabs()` adds a `settings` tab only when the manifest's `settings` block has a link.
- **C4** [code] `ProductNav::tabs()` returns an empty list when `overview` is the only tab.
- **C5** [code] For a product whose only overlay is an alert, `ProductNav::obs()` returns the account's Alerts overlay, or null when the account has none.
- **C6** [code] `ProductNavStrip.vue` is drawn on `products/show.vue`, `products/design.vue` and the five product settings pages.
- **C7** [code] The root element of `ProductNavStrip.vue` is `sticky top-0`.
- **C8** [code] The preview column in `design.vue` is `lg:sticky lg:top-[73px]`.
- **C9** [code] `routes/settings.php` declares `GET /products/<slug>/settings` for `chat-checkin`, `chat-makes-art`, `chat-plinko`, `chat-tower` and `duckn-quack`, named `products.settings.<slug>`.
- **C10** [code] `GET /settings/integrations/` followed by `checkin`, `plinko`, `ducks`, `chat-makes-art` or `tower` answers a 301 to the matching `products.settings.*` route with the query string kept.
- **C11** [code] `TowerIntegrationController::show()` and `CheckinIntegrationController::show()` redirect to `products.manage` when the product is not installed.
- **C12** [code] `TowerIntegrationController::disconnect()` and `CheckinIntegrationController::disconnect()` redirect to `products.manage`.
- **C13** [code] `IntegrationController::index()` leaves out a registered service that belongs to a listed product the user has not installed, also when a connection for it exists.
- **C14** [code] No reference to `ProductSettingsBack` or `backFor` is left in `app/`, `resources/` or `tests/`.
- **C15** [code] `ProductsLayout.vue` draws its category rail only when its `installed` prop is not set.
- **C16** [code] `NavMain.vue` marks an item active when the page URL starts with the item's `activePrefix`, which only the Products item in `AppSidebar.vue` sets.
- **C17** [test] `ProductNavTest` `it derives the tabs of every listed product from its manifest` installs every listed product and compares its tabs with its manifest.
- **C18** [test] `ProductNavTest` `it hands the same strip to every page a tab leads to` asserts an equal `nav` prop on Overview, Design and Settings of the five products with settings.
- **C19** [test] `ProductNavTest` `it saves from the new settings page and comes back to it` posts one form of each of the five products to its `/settings/integrations/` address and asserts the redirect to the new page.
- **C20** [test] `IntegrationsPageOrderTest` asserts a Tower connection without the product is not listed, and is listed after the install.
- **C21** [unverified] In Chrome on a local install the strip had the same position, height and tab positions on Overview, Design and Settings of Chat Plinko, and the designer's preview was 1229 px wide before and after.

### Unchanged
- The settings forms still save to their `/settings/integrations/...` addresses: the POST, PATCH, PUT and DELETE routes there kept their paths and names.
- Saving Tower or Checkin settings does not ask for the product: `save()` in both controllers is not in the diff, only `show()` is closed without the product.
- Plinko, Duck'n Quack and Chat Makes Art settings answer 404 without the product. Their install checks are not in the diff.
- "Design its look" and "Tweak the settings" on the Overview lead to the same pages as the new tabs. Both sections are not in the diff.
- `ProductStrip.vue` is the dashboard's row of installed products, a different component with a similar name. It is not in the diff.

### Risk
An account with a Chat Tower or Chat Checkin connection but without the product no longer sees that
connection under Integrations and cannot open its settings. The connection and its data stay, and
installing the product brings the page back.
