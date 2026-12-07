## OL-2612-012 - feat(admin): one admin table with sort, filter and search on every admin list page

**Shipped:** 2026-12-07
**Commit:** range `4d6b0a93..` the commit carrying `Changelog: OL-2612-012` (`git log --grep=OL-2612-012`). Fourteen commits, audit them as one diff: `git diff 4d6b0a93 <that commit>`. Only the last commit carries the trailer; the thirteen before it were committed one per milestone first.

### Surface
- `app/Support/AdminTable/AdminTable.php` - new: the builder (search, choice filters, toggles, date ranges, sort, paging, projection)
- `app/Support/AdminTable/Column.php` - new: column types `text`, `number`, `date`, `boolean`, `choice`, `user`
- `app/Http/Controllers/Admin/AdminUserController.php` - `index()` on `AdminTable`
- `app/Http/Controllers/Admin/AdminAuditLogController.php` - `index()` on `AdminTable`
- `app/Http/Controllers/Admin/AdminTemplateController.php` - `index()` on `AdminTable`
- `app/Http/Controllers/Admin/AdminTwitchEventController.php` - `index()` on `AdminTable`, Twitch and external branches
- `app/Http/Controllers/Admin/AdminAccessTokenController.php` - `index()` on `AdminTable`
- `app/Http/Controllers/Admin/AdminSessionController.php` - `index()` on `AdminTable`, ban marks moved to `withBanMarks()`
- `app/Http/Controllers/Admin/AdminBanController.php` - `index()` on `AdminTable`
- `app/Http/Controllers/Admin/AdminReportController.php` - `index()` on `AdminTable`
- `app/Http/Controllers/Admin/AdminAccessLogController.php` - `index()` on `AdminTable`, token joined
- `app/Http/Controllers/Admin/AdminUpdateController.php` - `index()` on `AdminTable`
- `app/Http/Controllers/Admin/AdminHighlightController.php` - `index()` on `AdminTable`, unpaginated
- `app/Http/Controllers/Admin/AdminDuckDesignController.php` - `index()` on `AdminTable`, ban marks in `withBanMarks()`
- `database/factories/OverlayAccessTokenFactory.php` - `token_prefix` default shortened to 8 characters
- `resources/js/components/admin/AdminTable.vue` - new: filter bar, sortable headers, phone cards, pagination, cell and action slots
- `resources/js/components/admin/AdminPruneBar.vue` - new: the "prune older than" bar with a confirm step
- `resources/js/types/adminTable.ts` - new: the table description and paginator types
- `resources/js/pages/admin/users/index.vue` - rewritten on `AdminTable`
- `resources/js/pages/admin/audit/index.vue` - rewritten on `AdminTable`
- `resources/js/pages/admin/templates/index.vue` - rewritten on `AdminTable`
- `resources/js/pages/admin/events/index.vue` - rewritten on `AdminTable`, source tabs as links
- `resources/js/pages/admin/tokens/index.vue` - rewritten on `AdminTable`
- `resources/js/pages/admin/sessions/index.vue` - rewritten on `AdminTable`, ban form on plain inputs
- `resources/js/pages/admin/bans/index.vue` - rewritten on `AdminTable`, create form on plain inputs
- `resources/js/pages/admin/reports/index.vue` - rewritten on `AdminTable`
- `resources/js/pages/admin/logs/index.vue` - rewritten on `AdminTable`
- `resources/js/pages/admin/updates/index.vue` - rewritten on `AdminTable`
- `resources/js/pages/admin/highlights/index.vue` - rewritten on `AdminTable`
- `resources/js/pages/admin/ducks/index.vue` - rewritten on `AdminTable`, size picker in the toolbar slot
- `tests/Feature/AdminUsersTableTest.php` - new
- `tests/Feature/AdminAuditTableTest.php` - new
- `tests/Feature/AdminTemplatesTableTest.php` - new
- `tests/Feature/AdminEventsTableTest.php` - new
- `tests/Feature/AdminTokensTableTest.php` - new
- `tests/Feature/AdminSessionsTableTest.php` - new
- `tests/Feature/AdminBansTableTest.php` - new
- `tests/Feature/AdminReportsTableTest.php` - new
- `tests/Feature/AdminAccessLogTableTest.php` - new
- `tests/Feature/AdminUpdatesHighlightsTableTest.php` - new
- `tests/Feature/AdminDucksTableTest.php` - new
- `tests/Feature/AdminTableCoverageTest.php` - new
- `tests/Feature/AdminFollowerCountsTest.php` - reads `rows.data` and `sort`/`dir` instead of the old props
- `tests/Feature/AdminTemplateStreamLoadsTest.php` - reads `rows.data`
- `tests/Feature/AdminReportTest.php` - reads `rows.data` instead of `reports.data`
- `tests/Feature/AdminDuckDesignTest.php` - reads `rows.` instead of `designs.`
- `tests/Feature/BanNoticeTest.php` - reads `rows.data` on the users page
- `tests/Feature/BanhammerTest.php` - sessions test reads `rows.data` and array rows
- `CLAUDE.md` - new "The admin table (Dec 2026)" section under Admin Panel

### Claims
- **C1** [code] `AdminTable::resolve()` throws a `LogicException` when `project()` was never called.
- **C2** [code] `AdminTable::applySearch()` matches every search field with `CAST(<field> AS text) ILIKE ?` and escapes `%`, `_` and `\` in the term with `addcslashes`.
- **C3** [code] A `Column::user()` column is searched on both `<key>_user.name` and `<key>_user.twitch_id` (`AdminTable::searchFields()`).
- **C4** [code] `AdminTable::applySort()` orders only by a column declared `sortable()`; any other `sort` value falls back to the default order.
- **C5** [code] Every sort appends `NULLS LAST` and then orders by the primary key, `desc` unless `primaryKey()` was given `asc`.
- **C6** [code] A choice filter is applied as `whereRaw("<field> = ?")` and only for a value that is one of the column's options.
- **C7** [code] A choice column with `defaultChoice()` filters on that default when the request names no valid value, and applies no filter when the request sends `Column::ALL` (`'all'`).
- **C8** [code] `AdminTable::unpaginated()` makes `resolve()` paginate with a page size equal to the query's row count (at least 1).
- **C9** [test] `AdminTableCoverageTest` asserts that twelve admin routes (users, templates, events, tokens, sessions, bans, reports, logs, audit, updates, highlights, ducks) answer with `rows` and `table` props, and that each page's Vue file imports `AdminTable.vue` and contains no `<table`.
- **C10** [test] `AdminUsersTableTest` asserts that a search for a lowercase part of a user's name finds that user.
- **C11** [test] `AdminAuditTableTest` asserts that searching an account's name finds audit entries whose target is that account.
- **C12** [test] `AdminSessionsTableTest` asserts that session rows carry no `payload` key and that sessions past the first fifty are reachable on page 2.
- **C13** [test] `AdminAccessLogTableTest` asserts that access-log rows carry no `user_agent` key.
- **C14** [test] `AdminUpdatesHighlightsTableTest` asserts that update rows carry no `body` key.
- **C15** [test] `AdminUpdatesHighlightsTableTest` asserts that highlights come back on one page in `sort_order` order, with two equal `sort_order` values ordered by ascending id.
- **C16** [test] `AdminBansTableTest` asserts that `/admin/bans` with no `status` lists only bans whose `expired_at` is null or in the future, and that `status=all` lists expired ones too.
- **C17** [test] `AdminBansTableTest` asserts that a search for the banned account's name finds its ban.
- **C18** [test] `AdminTokensTableTest` asserts that `status=active`, `status=inactive` and `status=expired` each return only the tokens in that state.
- **C19** [test] `AdminReportsTableTest` asserts that the report search is case-insensitive and finds a report by its signed-in reporter's name.
- **C20** [test] `AdminDucksTableTest` asserts that `swimming=1` returns the design that is its designer's `active_duck_design_id` and `swimming=0` returns the other.
- **C21** [code] `AdminTwitchEventController::index()` declares the Twitch events table's user column searchable but not sortable.
- **C22** [code] `OverlayAccessTokenFactory::definition()` sets `token_prefix` to `Str::random(8)`.
- **C23** [code] `AdminPruneBar.vue` takes the confirm sentence as the `confirmText` prop; no prop of it is named `confirm`.
- **C24** [test] `NativeDialogsTest` passes against the tree with `AdminPruneBar.vue` in it.
- **C25** [unverified] With the prop named `confirm`, `NativeDialogsTest` failed on `components/admin/AdminPruneBar.vue:45`.
- **C26** [unverified] The case-insensitive search assertion in `AdminUsersTableTest` was run against the previous `LIKE` search and failed.

### Unchanged
- Each controller's non-list actions (`prune()`, `destroy()`, `update()`, `store()`, `show()`, `banFromSession()`, `setStarter()` where present) do the same work as before; the diff in these controllers touches `index()`, imports and new private helpers only.
- `/admin/kits` still renders its own table: `AdminKitController::index()` and `pages/admin/kits/index.vue` are not in the diff.
- `/admin/funnel`, `/admin/growth`, announcements, lockdown and the Twitch bot page are not in the diff.
- No migration is in the diff: no index was added for the new sorts.

### Risk
Admin pages only. The page props were renamed to `rows` and `table`, so an open admin tab needs a
reload after the deploy. Bookmarked URLs with the old access-log parameters (`template_slug`,
`from`, `to`) and the old users sort parameter no longer filter or sort.
