## OL-2612-021 - feat(templates): an import page that explains the .md and takes pasted text

**Shipped:** 2026-12-12
**Commit:** `git log --grep=OL-2612-021`

### Surface
- `app/Http/Controllers/OverlayTemplateController.php` - new `importPage()`; `import()` accepts `markdown` text as well as `file`
- `routes/web.php` - `GET /templates/import` named `templates.import.page`
- `resources/js/pages/templates/import.vue` - new page: AI prompt, drop zone, where to get a .md, what importing does
- `resources/js/components/MarkdownDropZone.vue` - new drop zone for a .md file or pasted text
- `resources/js/pages/templates/index.vue` - the "Import .md" button links to the page instead of opening a file picker
- `resources/help/pages/markdown-endpoints.md` - `context: templates.import.page`, two keywords, mentions pasting
- `public/llms.txt` - section 11 says the overlay document imports at `/templates/import`
- `tests/Feature/OverlayImportTest.php` - four new tests

### Claims
- **C1** [code] `GET /templates/import` is registered before the `/{template}` wildcard in `routes/web.php` and renders the Inertia component `templates/import` via `OverlayTemplateController::importPage()`.
- **C2** [code] `importPage()` passes `exampleUrl`, the overlabels.com public URL of the overlay with slug `IMPORT_EXAMPLE_SLUG` (`elba-elbe-bergen-rockies`).
- **C3** [code] `import()` validates `file` as `required_without:markdown` and `markdown` as `required_without:file`, and parses the uploaded file when present, otherwise the `markdown` string.
- **C4** [test] "pasted text imports exactly like the same document uploaded as a file" asserts a `markdown` post creates a private copy with the source's html, css and control count.
- **C5** [test] "an import with neither a file nor text says what it wants" asserts a session error on `file` and no template created.
- **C6** [test] "pasted text that is not an overlay document is refused on the file key" asserts a session error on `file`.
- **C7** [test] "the import page explains the file and offers the drop zone" asserts the page renders `templates/import` with an `exampleUrl` prop.
- **C8** [code] `MarkdownDropZone.vue` emits `file` for a dropped, pasted or browsed file and `text` for pasted or dropped plain text; it posts nothing itself.
- **C9** [code] `import.vue` does not post a pasted string that is a single http(s) URL; it shows a message linking to that URL, with `.md` appended when it ends in `/overlay/<slug>/public`.
- **C10** [code] `templates/index.vue` no longer holds a hidden file input or an import error line; the button is a `Link` to `templates.import.page`.
- **C11** [unverified] In Chrome, Ctrl+V of an overlay `.md` text on the focused drop zone imported it, and Ctrl+V of a public overlay URL showed the link message. Firefox paste was not tested.

### Unchanged
- `OverlayMarkdown::parse()`, which both input paths feed, is not in the diff.
- `ImageDropZone.vue`, whose look `MarkdownDropZone.vue` copies, is not in the diff.
- The POST route `templates.import` keeps its path, name and `throttle:template-write` middleware.
