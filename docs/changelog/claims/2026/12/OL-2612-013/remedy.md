## Remedy of OL-2612-013 - feat(extension): the whole duck inside the Twitch panel, and ducks.cards/<n>

**Remedied:** 2026-12-08
**Claim:** OL-2612-014

| Finding | Outcome | What |
|---------|---------|------|
| F1 | RECORD | OL-2612-014 C1 names `ExtensionPanelDesignsTest` "shows a viewer who only looks their state, and makes no account" as the route-level assertion; C2 restates what `ExtensionPanelViewerTest` "makes no account when a viewer only looks" actually covers (`ExtensionViewers::find()`, no request) |
