## Audit of OL-2612-041 - feat(products): one navigation strip over an installed product, with its settings on board

**Audited:** 2026-12-26
**Commit:** `46fb95ea` carries the trailer; audited as one diff `e01bff3e..46fb95ea` (`a123aad5`, `28efe4e9`, `fb975741`, `28281cb6`, `a3c39898`, `46fb95ea`), as the claim's Commit line says. HEAD was `46fb95ea` at audit time, so @46fb95ea and @HEAD are the same tree.
**Verdict:** FINDINGS

### Claims
| Claim | Verdict | Evidence |
|-------|---------|----------|
| C1 | CONFIRMED | `app/Support/ProductNav.php:43-45 @46fb95ea` - `if ($instance === null) return null` |
| C2 | CONFIRMED | `app/Support/ProductNav.php:72 @46fb95ea` - `$designer !== null && ProductDesigner::overlayFor(...)?->owner_id === $user->id` |
| C3 | CONFIRMED | `app/Support/ProductNav.php:76-79 @46fb95ea` - tab added only when `forInstallPage($manifest)['links'][0]['url']` is not null |
| C4 | CONFIRMED | `app/Support/ProductNav.php:81 @46fb95ea` - `count($tabs) === 1 ? [] : $tabs` |
| C5 | CONFIRMED | `app/Support/ProductNav.php:114-124 @46fb95ea` - `AlertsOverlay::pageState()` overlay, or null when it has none |
| C6 | CONFIRMED | `ProductNavStrip` mounted at `products/show.vue:695`, `products/design.vue:839`, and in `settings/integrations/` at `chat-makes-art.vue:173`, `checkin.vue:75`, `ducks.vue:90`, `plinko.vue:38`, `tower.vue:98`, all @46fb95ea |
| C7 | CONFIRMED | `resources/js/components/ProductNavStrip.vue:40 @46fb95ea` - root `div` has `sticky top-0` |
| C8 | CONFIRMED | `resources/js/pages/products/design.vue:1087 @46fb95ea` - `lg:sticky lg:top-[73px]` |
| C9 | CONFIRMED | `routes/settings.php:207-211 @46fb95ea`; `php artisan route:list` shows all five GETs with those names |
| C10 | CONFIRMED | `routes/settings.php:228 @46fb95ea` - `redirect()->route('products.settings.'.$product, $request->query(), 301)` for the five addresses; `ProductNavTest` "sends the old settings address..." passes for all five |
| C11 | CONFIRMED | `TowerIntegrationController.php:40-41` and `CheckinIntegrationController.php:40-41 @46fb95ea` - redirect to `products.manage` when `$nav === null` |
| C12 | CONFIRMED | `TowerIntegrationController.php:150` and `CheckinIntegrationController.php:154 @46fb95ea` |
| C13 | CONFIRMED | `IntegrationController.php:46-49 @46fb95ea` - the filter runs on the registry before connections are read; "belongs to" is the manifest's `requires_integrations`, which only `chat-checkin` and `chat-tower` fill |
| C14 | CONFIRMED | `git grep -nE 'ProductSettingsBack\|backFor' 46fb95ea -- app resources tests routes` - no output |
| C15 | CONFIRMED | `resources/js/layouts/ProductsLayout.vue:151 @46fb95ea` - `<aside v-if="!installed"` |
| C16 | CONFIRMED | `resources/js/components/NavMain.vue:37 @46fb95ea`; the only item setting `activePrefix` is `AppSidebar.vue:55 @46fb95ea` |
| C17 | CONFIRMED | `tests/Feature/ProductNavTest.php:51-63 @46fb95ea` - loops `RecipeCatalog::listed()`, installs each, compares tab keys with the manifest. `php artisan test --filter=ProductNavTest`: 28 passed (293 assertions) |
| C18 | CONFIRMED | `tests/Feature/ProductNavTest.php:65-73 @46fb95ea` - asserts three tabs and `where('nav', $nav)` on each tab's page, five slugs; same run |
| C19 | CONFIRMED | `tests/Feature/ProductNavTest.php:141 @46fb95ea` - five datasets, `assertRedirect("/products/{$slug}/settings")`; same run |
| C20 | CONFIRMED | `tests/Feature/IntegrationsPageOrderTest.php:94 @46fb95ea`. `php artisan test --filter=IntegrationsPageOrderTest`: 7 passed (102 assertions) |
| C21 | UNVERIFIABLE | tagged [unverified] |

### Surface
Complete.

### Findings
- **F1** reverses earlier claims without citing them - `app/Support/ProductSettings.php` loses `backFor()` and `resources/js/components/ProductSettingsBack.vue` is deleted @46fb95ea, which undoes OL-2612-023 C3, C6 and C7 ("`ProductSettingsBack.vue` renders the designer link only when `back.designer` is set, and the installer link with `ml-auto`"), and C11 undoes its Risk line "The Tower and Checkin settings pages open without the product installed"; the claim discloses the changes but names no earlier ID, so a follow-up claim should record that it supersedes those lines.

### Notes
- Two more earlier lines are superseded the same way: OL-2609-088 C9 (category entries "on the product page too", now hidden once installed, C15) and OL-2611-050 C18 (Discord line in `show.vue` "inside the thank-you `v-if`", now `v-if="nav"`).
- The other changed test files also pass: `ProductSettingsLinksTest` 5, `ChatArtSettingsTest` 12, `PlinkoCommandSettingTest` 13, `ProductDucknQuackTest` 13, `ProductPitchPageTest` 16, `TowerCooldownSettingTest` 4, `integrationRows.test.ts` 16.
- All Unchanged lines hold: no POST, PATCH, PUT or DELETE line in `routes/settings.php` differs between e01bff3e and 46fb95ea, and `ProductStrip.vue` is not in the diff.
