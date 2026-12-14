# ui-shell todo

Section: `ui-shell` (`UI`) · Archive: `history.md` *(created when completed tasks are archived)*.

## Current state
No active task in progress (Phase 2 documentation baseline ready). Next step: UI-01 (move anti-FOUC script before CSS in `layout.html.php` and localize `theme.js`).

## Steps

### UI-01 Anti-FOUC theme bootstrap & dynamic `<html lang>`
- [ ] UI-01.1 Extract tiny pre-CSS `public/scripts/theme-init.js` and load it **before** `<link rel="stylesheet">` in `public/views/layout.html.php`; load interactive `public/scripts/theme.js` with `defer`, read toggle labels/aria strings from `data-*` attributes, expose `<meta name="csrf-token">`, and bind dynamic `<html lang="...">`
  - Files: `public/views/layout.html.php`, `public/scripts/theme-init.js`, `public/scripts/theme.js`, `public/views/login.html.php`, `public/views/partials/navigation.php`
  - Done when: hard reload in light mode shows zero dark-theme flash (FOUC), theme toggle updates `data-theme` + `localStorage` + `aria-pressed`, and `php -l` passes
  - Depends on: none

### UI-02 Login template hygiene & WCAG checkbox/script fixes
- [ ] UI-02.1 Move inline `<script>` out of `public/views/login.html.php` into external `defer` `public/scripts/login.js`, remove `console.log($debugPayload)`, replace `hidden` on `<input type="checkbox" name="remember">` with accessible `.sr-only` styling, wire `aria-invalid` / `aria-describedby` on errors, and mark non-MVP SSO buttons with `disabled` / `aria-disabled="true"` placeholder copy
  - Files: `public/views/login.html.php`, `public/scripts/login.js`, `public/css/globals.css`, `public/css/login.css`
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
### 2026-12-14 · Phase 2 baseline
- Done: Audited `layout.html.php`, `login.html.php`, `main.html.php`, all 7 dashboard partials, `tokens.css`, `globals.css`, `login.css`, `main.css`, and `theme.js`; documented pre-CSS anti-FOUC plan, legacy Figma Polish CSS class preservation rule, WCAG defects (hidden checkbox, inline JS, missing link focus ring), and `"DS-3 Akropol"` vs `"DS-3 Bartek"` drift.
- Next conversation needs to know: `UI-01` (anti-FOUC bootstrap before CSS in `layout.html.php` + localized `theme.js`) can be executed independently at any time; `UI-02` coordinates with `AUTH-01.2` (`$debugPayload` removal).
- Fragile / not covered: Live visual/contrast verification requires Docker running (`http://localhost:8080`); not run during this documentation-only phase.
