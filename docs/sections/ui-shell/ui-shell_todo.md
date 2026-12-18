# ui-shell todo

Section: `ui-shell` (`UI`) · Archive: `history.md` *(created when completed tasks are archived)*.

## Current state
Task completed: UI-02.1 · Branch: `feat/ui-02-login-hygiene-wcag` (create branch from `main` before committing, then merge via **Create a merge commit**) · Next step: UI-03.1 (add `POST /logout` CSRF form & `PL`/`EN` locale switcher to `navigation.php` and `mobile-nav.php`, remove hardcoded `'Piotr Kątniak'` fallbacks, render role-appropriate links, mark non-MVP Figma tabs as placeholders, and fix `"DS-3 Akropol"` -> `"DS-3 Bartek"` drift).

## Steps

### UI-01 Anti-FOUC theme bootstrap & dynamic `<html lang>`
- [x] UI-01.1 Extract tiny pre-CSS `public/scripts/theme-init.js` and load it **before** `<link rel="stylesheet">` in `public/views/layout.html.php`; load interactive `public/scripts/theme.js` with `defer`, read toggle labels/aria strings from `data-*` attributes, expose `<meta name="csrf-token">`, and bind dynamic `<html lang="...">`
  - Files: `public/views/layout.html.php`, `public/scripts/theme-init.js`, `public/scripts/theme.js`, `public/views/login.html.php`, `public/views/partials/navigation.php`
  - Done when: hard reload in light mode shows zero dark-theme flash (FOUC), theme toggle updates `data-theme` + `localStorage` + `aria-pressed`, and `php -l` passes
  - Depends on: none

### UI-02 Login template hygiene & WCAG checkbox/script fixes
- [x] UI-02.1 Move inline `<script>` out of `public/views/login.html.php` into external `defer` `public/scripts/login.js`, remove `console.log($debugPayload)`, replace `hidden` on `<input type="checkbox" name="remember">` with accessible `.sr-only` styling, wire `aria-invalid` / `aria-describedby` on errors, and mark non-MVP SSO buttons with `disabled` / `aria-disabled="true"` placeholder copy
  - Files: `public/views/login.html.php`, `public/scripts/login.js`, `public/css/globals.css`, `public/css/login.css`, `src/controllers/SecurityController.php`, `lang/pl.php`, `lang/en.php`
  - Done when: zero inline `<script>` in `login.html.php`, checkbox is focusable and toggleable via keyboard `Tab`/`Space`, password toggle works, and no `$debugPayload` logs to console
  - Depends on: UI-01.1 (coordinated with `AUTH-01.2`)

### UI-03 Authenticated navigation shell, `POST /logout`, `PL`/`EN` switcher & live user context
- [ ] UI-03.1 Add `POST /logout` CSRF form and `PL`/`EN` locale switcher to `navigation.php` and `mobile-nav.php`, remove hardcoded `'Piotr Kątniak'` fallbacks, render role-appropriate links (e.g., Admin panel for `administration`/`admin`, Staff messages for staff), mark non-MVP Figma tabs (*Finanse*, *Wnioski*) as placeholders, and fix `"DS-3 Akropol"` -> `"DS-3 Bartek"` drift while keeping existing Polish Figma CSS classes intact
  - Files: `public/views/partials/navigation.php`, `public/views/partials/mobile-nav.php`, `public/views/partials/greeting.php`, `public/views/partials/rooms.php`, `public/views/partials/schedule.php`, `public/css/main.css`
  - Done when: logged-in user sees their own real name/dorm/room, logout posts with CSRF, `PL`/`EN` toggles copy cleanly, and DS-3 matches DB seed
  - Depends on: `AUTH-01.2`, `INFRA-05.1`

### UI-04 Shared UI states, styled `403`/`404` pages & Lab 2 view cleanup
- [ ] UI-04.1 Style `public/views/not-found.html.php`, add `public/views/forbidden.html.php` (`403`) and reusable partials for flash alerts, loading, empty, and error states (for SSR & Fetch API views); remove Lab 2 leftover views (`home.html.php`, `projects.html.php`, `project.html.php`)
  - Files: `public/views/not-found.html.php`, `public/views/forbidden.html.php`, `public/views/partials/flash.php`, `public/css/globals.css`, delete `public/views/{home,projects,project}.html.php`
  - Done when: `403` and `404` render cleanly inside `layout.html.php` in both themes and locales, and no Lab 2 views remain
  - Depends on: `INFRA-03.1`, UI-01.1

### UI-05 Cross-view responsiveness & WCAG 2.1 AA hardening
- [ ] UI-05.1 Add skip-to-content link, `a:focus-visible` / `input:focus-visible` / `select:focus-visible` outlines, `prefers-reduced-motion`, replace external `cdnjs` `meyer-reset` `@import` with a compact local reset in `globals.css`, and verify contrast + zero horizontal overflow across mobile (`375px`), tablet (`768px`), and desktop (`1280px+`) on `>= 5` core views
  - Files: `public/views/layout.html.php`, `public/css/globals.css`, `public/css/tokens.css`, `public/css/login.css`, `public/css/main.css`
  - Done when: keyboard-only pass covers every core view with visible focus and zero horizontal overflow on all 3 viewport classes in both dark and light modes
  - Depends on: UI-03.1, UI-04.1, domain MVP views

### UI-06 Final WCAG audit report & README 5+5 screenshots
- [ ] UI-06.1 Run Lighthouse / axe / WAVE accessibility audit across core views, fix remaining issues, document date/score/screenshot/fixes for `README.md`, and capture 5 mobile + 5 desktop screenshots of the live app
  - Files: `docs/wcag-report.md` *(or section in `README.md`)*, `docs/screenshots/*`
  - Done when: WCAG report and 10 real-app screenshots are ready for `INFRA-09.2` (`README.md`)
  - Depends on: UI-05.1

## Open questions
- [ ] **Google Fonts vs self-hosted / system fallback:** `public/css/globals.css` currently `@import`s `Inter`, `Plus Jakarta Sans`, and `JetBrains Mono` from `fonts.googleapis.com` and `meyer-reset` from `cdnjs.cloudflare.com`. Confirm replacing `meyer-reset` with a local reset (recommended) and whether to keep Google Fonts via `<link>` in `layout.html.php` (easier CSP) or self-host WOFF2 fonts (`UI-05`).
- [ ] **Non-MVP Figma tabs visibility:** Confirm whether *Finanse i Opłaty* and *Wnioski i Formularze* in `navigation.php` / `mobile-nav.php` should remain visible as disabled `"Wkrótce / Coming soon"` placeholders (matching Figma visual parity) or be hidden in MVP (`UI-03`).
- [ ] **Theme toggle placement on mobile dashboard:** Confirm whether `#theme-toggle` remains in the top navigation bar on mobile (`375px`) alongside the new `PL`/`EN` switcher and logout button without crowding the header (`UI-03`).

## Handoff log
### 2026-12-19 · UI-02.1
- Done: Extracted the inline password-toggle script out of `public/views/login.html.php` into external `defer` `public/scripts/login.js` (wired via `$scripts` in `SecurityController::login()`, reading localized `data-label-show`/`data-label-hide` attributes with zero hardcoded strings and zero `$debugPayload`/`console.log`); replaced `hidden` on `<input id="remember" type="checkbox" name="remember">` with accessible `.sr-only` (added to `public/css/globals.css`), explicit `<label for="remember">`, `position: relative` on `.zapamitaj-urzdzenie`, and a visible `:focus-visible` outline on `.pole-wyboru`; moved `.ikona-mask.ikona-eye` to a decorative child `<span>` inside `<button id="toggle-password">` (`28px × 28px`) so `:focus-visible` is never clipped by `mask-image`; wired `id="login-error"` (`role="alert"`) with `aria-invalid="true"`, `aria-describedby="login-error"`, `.pole-danych.field-invalid`, and `.pole-danych.field-invalid:focus-within` (targeting missing fields on `422`, all 3 fields generically on `401` to avoid enumeration, and none on `403`, never echoing passwords); marked both non-MVP SSO buttons (Microsoft 365 PK & `login.gov.pl`) with `disabled`, `aria-disabled="true"`, localized `title` (`auth.login.sso_unavailable_title` in `lang/pl.php` & `lang/en.php`), and visible localized `.sso-badge` (`Wkrótce` / `Coming soon`); added `id="main-content"` and `aria-hidden="true"` on decorative icons while keeping all legacy Figma Polish CSS classes intact. Verified `docker compose exec -T php php -l` on all 4 modified PHP files, `node --check public/scripts/login.js`, PL/EN key parity (`91` keys), 24 live HTTP/HTML assertions (`GET /login`, empty/partial `422`, `401`, `POST /locale` `en` + `GET /login`), `ui-standards-reviewer` re-review (`COMPLIANT`, 0 required changes), and live Chrome DevTools browser verification on `http://localhost:8080/login` (zero inline scripts/console errors, keyboard `Tab`/`Space` checkbox & `#toggle-password` focus/toggle, disabled SSO buttons, `422`/`401` ARIA + `.field-invalid:focus-within`, Dark/Light zero-FOUC reload, `375px`/`768px`/`1280px` zero horizontal overflow).
- Next conversation needs to know: Next step in `ui-shell` is `UI-03.1` (authenticated navigation shell: `POST /logout` CSRF form, `PL`/`EN` locale switcher, live `$currentUser` context replacing `'Piotr Kątniak'` fallbacks, role-based links, non-MVP tab placeholders, and `"DS-3 Akropol"` -> `"DS-3 Bartek"` fix). Notice two polish items captured for `UI-05.1`/`UI-06.1`: (1) on `375x812` mobile `/login`, the pre-existing `position: fixed; bottom: 20px; left: 16px;` `#theme-toggle` pill can overlap lower form inputs while scrolling; (2) review `aria-pressed` + dynamic action `aria-label` phrasing on `#theme-toggle` and `#toggle-password` together during WCAG audit.
- Fragile / not covered: Live `EN` locale rendering was verified via authenticated/cookie-jar HTTP (`POST /locale` -> `GET /login`) rather than interactive Chrome script evaluation (because `chrome_devtools/evaluate_script` is denied by local MCP rules and `/login` has no locale switcher form yet); `GET /favicon.ico` returns `404` (pre-existing asset gap queued for `UI-04`/`UI-05`); PHPUnit is deferred until Phase 4 (`INFRA-08.1`).

### 2026-12-18 · UI-01.1
- Done: Created pre-CSS anti-FOUC bootstrap `public/scripts/theme-init.js` (`localStorage` + `prefers-color-scheme: light` fallback -> `<html data-theme>`); updated `public/views/layout.html.php` to load `theme-init.js` synchronously before CSS, expose `<meta name="csrf-token">`, load `public/scripts/theme.js` (and optional `$scripts`) with `defer`, and bind dynamic `<html lang="...">`; refactored `public/scripts/theme.js` to read localized toggle labels and ARIA copy strictly from `data-label-*` / `data-aria-to-*` attributes (zero hardcoded strings, `textContent` only, plus cross-tab `storage` sync); updated `#theme-toggle` markup in `public/views/login.html.php` and `public/views/partials/navigation.php` with `aria-pressed="false"`, `aria-hidden="true"` on decorative icon spans, and `Translator`-backed `data-*` attributes; synced `AGENTS.md` and `docs/project-status.md`. Passed `docker compose exec -T php php -l` on all 3 modified PHP templates, `node --check` on both JS files, `ui-standards-reviewer` subagent review (`COMPLIANT`, 0 required changes), and live Chrome DevTools browser verification on `http://localhost:8080/login` and `http://localhost:8080/` (verified pre-CSS `theme-init.js` order, `defer` `theme.js`, `<meta name="csrf-token">`, zero-FOUC reload persistence in light mode, Dark/Light toggle syncing `data-theme`/`light-mode`/`aria-pressed`/`aria-label`, `PL` and `EN` locale switching via `POST /locale`, and zero JS console errors).
- Next conversation needs to know: Next step in `ui-shell` is `UI-02.1` (coordinate with `AUTH-01.2` for `$debugPayload` removal). `layout.html.php` now already supports an optional `$scripts` array rendered with `defer`, ready for `public/scripts/login.js`. Two optional polish notes from `ui-standards-reviewer`: consider harmonizing `aria-pressed` + dynamic action `aria-label` on `#theme-toggle` during `UI-05`/`UI-06` WCAG audit, and use `[data-theme-toggle]` if `UI-03` ever introduces multiple toggles on one page.
- Fragile / not covered: Unrelated `GET /favicon.ico` returns `404` (existing asset gap, not introduced by `UI-01.1`); can be addressed when adding shell polish/assets in `UI-04`/`UI-05`.

### 2026-12-14 · Phase 2 baseline
- Done: Audited `layout.html.php`, `login.html.php`, `main.html.php`, all 7 dashboard partials, `tokens.css`, `globals.css`, `login.css`, `main.css`, and `theme.js`; documented pre-CSS anti-FOUC plan, legacy Figma Polish CSS class preservation rule, WCAG defects (hidden checkbox, inline JS, missing link focus ring), and `"DS-3 Akropol"` vs `"DS-3 Bartek"` drift.
- Next conversation needs to know: `UI-01` (anti-FOUC bootstrap before CSS in `layout.html.php` + localized `theme.js`) can be executed independently at any time; `UI-02` coordinates with `AUTH-01.2` (`$debugPayload` removal).
- Fragile / not covered: Live visual/contrast verification requires Docker running (`http://localhost:8080`); not run during this documentation-only phase.
