## Audit of OL-2612-012 - feat(admin): one admin table with sort, filter and search on every admin list page

**Audited:** 2026-12-07
**Commit:** dc1b9857 (carries the trailer), audited as one diff `4d6b0a93..dc1b9857` (14 commits, 7d4024f4..dc1b9857) as the claim's Commit line directs. HEAD = dc1b9857, so every @HEAD reading equals the shipped one.
**Verdict:** CLEAN

### Claims
| Claim | Verdict | Evidence |
|-------|---------|----------|
| C1 | CONFIRMED | `app/Support/AdminTable/AdminTable.php:188-190 @dc1b9857` - `if ($this->project === null) throw new LogicException(...)`; same at @HEAD |
| C2 | CONFIRMED | `AdminTable.php:299 @dc1b9857` - `'%'.addcslashes($search, '\\%_').'%'`; `:303` - `orWhereRaw("CAST({$field} AS text) ILIKE ?")` per field; same at @HEAD |
| C3 | CONFIRMED | `app/Support/AdminTable/Column.php:103 @dc1b9857` - user column field is `userAlias().'.name'`; `AdminTable.php:319-321 @dc1b9857` adds `userAlias().'.twitch_id'`; same at @HEAD |
| C4 | CONFIRMED | `AdminTable.php:391-407 @dc1b9857` - only `$column->isSortable()` takes the requested sort; else branch uses `defaultSort`; same at @HEAD |
| C5 | CONFIRMED | `AdminTable.php:398,404 @dc1b9857` - `... NULLS LAST`; `:409` - `orderBy($this->primaryKey ?? <base>.id, $this->primaryKeyDirection)`, which defaults `'desc'` (`:47`) and is `asc` only via `primaryKey(..., 'asc')` (`:127`); same at @HEAD |
| C6 | CONFIRMED | `AdminTable.php:221,226-228 @dc1b9857` - `array_key_exists($value, $column->options())` gates `whereRaw("{$column->sqlField()} = ?")`; same at @HEAD |
| C7 | CONFIRMED | `AdminTable.php:216-224 @dc1b9857` - `Column::ALL` with a default skips the filter; an invalid value with a default becomes the default; `Column.php:50` `ALL = 'all'`; same at @HEAD |
| C8 | CONFIRMED | `AdminTable.php:114 @dc1b9857` sets `perPage = null`; `:241` - `$this->perPage ?? max(1, (clone $query)->count())`; same at @HEAD |
| C9 | CONFIRMED | `tests/Feature/AdminTableCoverageTest.php:18-50 @dc1b9857` - twelve routes assert `rows`/`table` keys; Vue sources assert the `AdminTable.vue` import and no `<table`. `php artisan test --filter=AdminTableCoverageTest`: 24 passed |
| C10 | CONFIRMED | `tests/Feature/AdminUsersTableTest.php:31-38 @dc1b9857` - `search=albert` returns `['AlbertIngmar']`. `--filter=AdminUsersTableTest`: 9 passed |
| C11 | CONFIRMED | `tests/Feature/AdminAuditTableTest.php:42-54 @dc1b9857` - `search=albertingmar` returns the one entry whose `target_name` is `AlbertIngmar`. `--filter=AdminAuditTableTest`: 7 passed |
| C12 | CONFIRMED | `tests/Feature/AdminSessionsTableTest.php:56 @dc1b9857` - first row has no `payload` key; `:57-58` - 55 sessions, page 2 contains `sess-page-1`. `--filter=AdminSessionsTableTest`: 3 passed |
| C13 | CONFIRMED | `tests/Feature/AdminAccessLogTableTest.php:67 @dc1b9857` - row `not->toHaveKey('user_agent')`. `--filter=AdminAccessLogTableTest`: 2 passed |
| C14 | CONFIRMED | `tests/Feature/AdminUpdatesHighlightsTableTest.php:31 @dc1b9857` - row `not->toHaveKey('body')`. `--filter=AdminUpdatesHighlightsTableTest`: 2 passed |
| C15 | CONFIRMED | `AdminUpdatesHighlightsTableTest.php:54-58 @dc1b9857` - `last_page` 1, 32 rows, ascending `sort_order`, the two `sort_order` 5000 rows in creation (id) order. Passed (same run) |
| C16 | CONFIRMED | `tests/Feature/AdminBansTableTest.php:36 @dc1b9857` - default returns the null-expiry and future-expiry bans only; `:39` - `status=all` returns all 3. `--filter=AdminBansTableTest`: 3 passed |
| C17 | CONFIRMED | `AdminBansTableTest.php:49-53 @dc1b9857` - `search=albertingmar` returns the user ban with `target_name` `AlbertIngmar`. Passed (same run) |
| C18 | CONFIRMED | `tests/Feature/AdminTokensTableTest.php:54-56 @dc1b9857` - exact id sets for `active`, `inactive`, `expired`. `--filter=AdminTokensTableTest`: 3 passed |
| C19 | CONFIRMED | `tests/Feature/AdminReportsTableTest.php:42 @dc1b9857` - `stolen artwork` finds `STOLEN Artwork`; `:43` - `albertingmar` finds the signed-in reporter's report. `--filter=AdminReportsTableTest`: 2 passed |
| C20 | CONFIRMED | `tests/Feature/AdminDucksTableTest.php:37-41 @dc1b9857` - `active_duck_design_id` set to `$swimming`; `swimming=1` returns it, `swimming=0` returns `$resting`. `--filter=AdminDucksTableTest`: 3 passed |
| C21 | CONFIRMED | `app/Http/Controllers/Admin/AdminTwitchEventController.php:71 @dc1b9857` - `Column::user('user', 'User', 'twitch_events.user_id')->searchable()` with no `sortable()`; same at @HEAD |
| C22 | CONFIRMED | `database/factories/OverlayAccessTokenFactory.php:20 @dc1b9857` - `'token_prefix' => Str::random(8)`; same at @HEAD |
| C23 | CONFIRMED | `resources/js/components/admin/AdminPruneBar.vue:17 @dc1b9857` - prop `confirmText: (period: string) => string`; no prop named `confirm`; same at @HEAD |
| C24 | CONFIRMED | `tests/Feature/NativeDialogsTest.php` scans every `.vue`/`.ts` under `resources/js` (`:20-33`). `--filter=NativeDialogsTest`: 3 passed |
| C25 | UNVERIFIABLE | tagged [unverified] (fail-first run against a tree that no longer exists) |
| C26 | UNVERIFIABLE | tagged [unverified] (fail-first run against a tree that no longer exists) |

### Surface
Complete. 50 paths in `git diff --name-status 4d6b0a93 dc1b9857`; minus the claim file, all 49 are listed and each listed path is in the diff.

### Findings
None.

Unchanged lines: all four hold. Controller hunks (`git diff -U2 ... -- app/Http/Controllers`) fall only in import blocks, `index()`, new private constants and the new `withBanMarks()` helpers; `AdminKitController`, `pages/admin/kits`, funnel, growth, announcements, lockdown, Twitch bot and any migration are absent from the diff.

### Notes
- Also ran AdminFollowerCountsTest (4), AdminTemplateStreamLoadsTest (1), AdminReportTest (10), AdminDuckDesignTest (4), BanNoticeTest (11), BanhammerTest (21), AdminEventsTableTest (3), AdminTemplatesTableTest (4): all passed.
- No `OL-2612-012` heading in `docs/changelog/changelog-2026-12.md @HEAD`; the claims guide expects a claim only with a prose entry or when Jasper asks for one. The heading's subject also matches none of the 14 commit subjects (the trailer commit is `fix(admin): prune bar takes confirmText...`).
- `CLAUDE.md:955 @HEAD` still says every page that lists things uses `CollectionList.vue`. The new section at `CLAUDE.md:712 @HEAD` limits that to streamer-facing pages, but line 955 was not edited to match.
- Stale comments: `tests/Feature/AdminAccessLogTableTest.php:21 @HEAD` and `tests/Feature/AdminTokensTableTest.php:23 @HEAD` say the factory prefix is 10 characters. bb6c7002 (in this range) made it 8.
- OL-2609-102 C2 counted seven external and five Twitch fields in the events projection. Here they are eight and six (`user` became `user_id` + `user_name`). The no-payload rule that claim records still holds (`AdminTwitchEventController.php:45-54,80-87 @dc1b9857`).
