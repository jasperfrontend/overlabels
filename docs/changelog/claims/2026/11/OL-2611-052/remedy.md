## Remedy of OL-2611-052 - feat(ducks): Duck'n Quack, a chat game refereed by the server

**Remedied:** 2026-11-29
**Claim:** OL-2611-053

| Finding | Outcome | What |
|---------|---------|------|
| F1 | RECORD | OL-2611-053 C1, C2 restate C5 as automatic round starts and record `DuckService::adminStart()` ignoring the gate |
| F2 | RECORD | OL-2611-053 C3 names `private-duck-pond.<twitch_id>` as a private channel used for occupancy |
| F3 | RECORD | OL-2611-053 C4 states `DuckPondGate::pondOnScreen()` fails open (returns true on exception) |
| F4 | RECORD | OL-2611-053 C5, C6, C7 restate C1 as horizontal position only, with `hitAt`, bob, drop and `throwFacing()` |
| F5 | RECORD | OL-2611-053 C8 names `TwitchScopeService::REQUIRED_SCOPES` |
| F6 | RECORD | OL-2611-053 C9 records `BotBuiltin::INSTALL_ONLY` as a third list outside the CLAUDE.md two-edit rule; CLAUDE.md itself is left for Jasper to amend |
| F7 | RECORD | OL-2611-053 C10, C11 cover tier/VIP starting pops and the cached Helix lookups in `DuckSupport::startingPops()` |
| F8 | RECORD | OL-2611-053 C12, C13 cover `setCommandWords()` hidden `bot_aliases` rows and their removal on uninstall |
| F9 | RECORD | OL-2611-053 C14 and Risk record `getMissingScopes()` diffing against `scopesFor()` and the re-auth prompt |
