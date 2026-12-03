## Remedy of OL-2612-001 - feat(snow): opacity slider, and flakes take their color only from the designer

**Remedied:** 2026-12-03
**Claim:** OL-2612-002

| Finding | Outcome | What |
|---------|---------|------|
| F1 | RECORD | OL-2612-002 C1 and C2 restate C15: an install already on the new `CSS` returns `'done'` (`2026_12_03_120000_give_installed_snow_overlays_an_opacity_control.php:147-149`) and is not logged (line 108); every other non-upgraded install is logged with id and reason |
