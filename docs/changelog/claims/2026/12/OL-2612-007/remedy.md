## Remedy of OL-2612-007 - feat(notifications): the bell, notices, bans, Discord and announcements

**Remedied:** 2026-12-05
**Claim:** OL-2612-008

| Finding | Outcome | What |
|---------|---------|------|
| F1 | RECORD | OL-2612-008 C1 and C2 state the banned-viewer login at `DuckDesignerAuthController.php:74-77` and its test, superseding OL-2611-056 C13 |
| F2 | RECORD | OL-2612-008 C3 and C4 record the `notices.` exemption in `RestrictDuckDesigners::closedToViewers()` and its route-walk test, correcting OL-2611-056 C15 |
