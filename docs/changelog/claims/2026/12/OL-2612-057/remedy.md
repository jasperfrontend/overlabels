## Remedy of OL-2612-057 - feat(dashboard): the welcome dialog lets new accounts pick a product, and the funnel follows it

**Remedied:** 2026-12-31
**Claim:** OL-2612-058

| Finding | Outcome | What |
|---------|---------|------|
| F1 | FIXED | `app/Http/Controllers/Admin/AdminVoidUserController.php:67` and `:108` now send `SignupJourneys::furthestSlug()`, the product picked in the dialog or none beside "An install page"; `SignupJourneyTest` "names only a product whose install page was opened beside that step" failed then passed |
