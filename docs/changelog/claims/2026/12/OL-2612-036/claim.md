## OL-2612-036 - feat(overlay): add a Content-Security-Policy to the overlay page

**Shipped:** 2026-12-22
**Commit:** `git log --grep=OL-2612-036`

### Surface
- `app/Support/OverlayContentSecurityPolicy.php` - new file: `forNonce()` builds the header value
- `app/Http/Controllers/OverlayTemplateController.php` - `serveAuthenticated()` makes a nonce, passes it to the view and sets the header; two imports
- `resources/views/overlay/authenticate.blade.php` - the inline script carries the nonce
- `tests/Feature/OverlayContentSecurityPolicyTest.php` - new file

### Claims
- **C1** [code] `OverlayTemplateController::serveAuthenticated()` sets a `Content-Security-Policy` header built by `OverlayContentSecurityPolicy::forNonce()`.
- **C2** [code] `script-src` lists the app's `/build/` path, the request's nonce, `'wasm-unsafe-eval'` and `https://static.cloudflareinsights.com`, plus the Vite dev server only when `Vite::isRunningHot()`.
- **C3** [code] The policy also sets `worker-src 'self' blob:`, `object-src 'none'` and `base-uri 'none'`, and no style, font, image, media or connect directive.
- **C4** [test] `OverlayContentSecurityPolicyTest` asserts `script-src` holds none of `'unsafe-inline'`, `'unsafe-eval'`, `'self'` and `*`.
- **C5** [test] The same file asserts every inline script on the page carries the header's nonce, and that two requests get different nonces.
- **C6** [test] The same file asserts every script file the page loads starts with a source in `script-src`.
- **C7** [unverified] In headless Chrome, with the built assets, this header and a stubbed render API, a Lottie animation, Chat Tower, the checkin globe, Plinko, Chat Makes Art, the duck pond, snow and fireworks all rendered.

### Unchanged
- The public demo frame (`ProductDemoController::frame()`) uses the same renderer with our own recipes only; it gets no header.
- `HtmlSanitizationService` still runs on every save and is not in the diff.

### Risk
An overlay that brings its own script does not run it. Not tried in OBS: a version whose browser does
not know `'wasm-unsafe-eval'` would not draw Lottie animations.
