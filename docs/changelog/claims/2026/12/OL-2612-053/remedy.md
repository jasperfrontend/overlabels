## Remedy of OL-2612-053 - feat(admin): the funnel shows the two ways people sign up, and counts deleted accounts

**Remedied:** 2026-12-30
**Claim:** OL-2612-054

| Finding | Outcome | What |
|---------|---------|------|
| F1 | FIXED | `app/Http/Controllers/Admin/AdminFunnelController.php:313` ignores an install page opened after the first install when it works out `came_for`; `WelcomeFunnelTest` "does not let an install page opened after the first install say what someone came for" failed then passed |
| F2 | RECORD | OL-2612-054 C5 restates what the test asserts, C6 what the code writes |
