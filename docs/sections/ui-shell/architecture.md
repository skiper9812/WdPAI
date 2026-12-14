# UI shell and design system: architecture

## Purpose

Deliver one cohesive, Figma-faithful visual language and accessible responsive shell across all resident and staff screens, supporting instant flicker-free dark/light theming, Polish and English translations, and WCAG 2.1 AA compliance without CSS/JS frameworks.

---

## 1. Current verified state (as of 2026-12-14)

### Template & asset structure
```text
public/views/layout.html.php          (HTML5 shell: tokens.css -> globals.css -> $stylesheets -> theme.js)
 ├─ public/views/login.html.php       (Figma login split layout + inline <script> at lines 201–217)
 ├─ public/views/main.html.php        (Resident dashboard assembling 7 partials)
 │   ├─ partials/navigation.php       (Top bar + desktop sub-nav; reads $currentUser with hardcoded fallback)
 │   ├─ partials/greeting.php         (Static mock HTML for "Piotr / DS-4 Balon / Pokój 330")
 │   ├─ partials/schedule.php         (Static mock HTML: 4 agenda/duty entries, mentions "DS-3 Akropol")
 │   ├─ partials/rooms.php            (Static mock HTML: 6 common-room cards, mentions "DS-3 Akropol")
 │   ├─ partials/sidebar.php          (Static mock HTML: porter desk, notices, DS-4 photo card, docs)
 │   ├─ partials/footer.php           (Static footer with OSPK contacts & legal links)
 │   └─ partials/mobile-nav.php       (Fixed mobile bottom nav bar)
 ├─ public/views/not-found.html.php   (Bare unstyled <main><h1>404</h1>...)
 └─ Lab 2 leftovers: home.html.php, projects.html.php, project.html.php
```

### CSS tokens & breakpoints
- **`public/css/tokens.css`:** Declares full Light Mode and Dark Mode Figma palettes (`--colour-palette-light-mode-*`, `--colour-palette-dark-mode-*`), semantic theme tokens defaulting to **Dark Mode** on `:root` (`--bg-page`, `--bg-nav`, `--bg-card`, `--text-primary`, `--accent-crimson`, `--status-success*`, `--duty-*`, `--border-*`, `--shadow-card`) overridden by `[data-theme="light"], body.light-mode`, plus 26 reusable SVG data-URI icon masks (`--mask-*`).
- **`public/css/globals.css`:** Loads external `@import` for `meyer-reset` (`cdnjs.cloudflare.com`) and Google Fonts (`Inter`, `Plus Jakarta Sans`, `JetBrains Mono`), sets base typography, `.ikona-mask` icon sizing, `.przelacznik-motywu` theme toggle, and PK brand header classes.
- **`public/css/login.css`:** Responsive breakpoints at `min-width: 861px`, `max-width: 860px`, and `max-width: 360px`.
- **`public/css/main.css`:** Responsive breakpoints at `max-width: 1120px` (tablet/narrow desktop) and `max-width: 860px` (mobile).

### Verified live defects & gaps
1. **FOUC in `public/views/layout.html.php` (line 24):** `<script src="<?= $assetUrl('/scripts/theme.js') ?>"></script>` is placed **after** `<link rel="stylesheet">` tags (lines 19–23), so users with Light Mode saved or `prefers-color-scheme: light` briefly flash Dark Mode before JS executes (violates Criterion 18).
2. **Hardcoded `<html lang="pl">` & hardcoded Polish JS labels:** `layout.html.php` line 10 hardcodes `lang="pl"`, and `public/scripts/theme.js` lines 43 & 48 hardcode `'Tryb jasny'`, `'Tryb ciemny'`, `'Przełącz na tryb ciemny'`, `'Przełącz na tryb jasny'` (blocks Criterion 30 i18n).
3. **Inline `<script>` & debug `console.log` in `login.html.php` (lines 201–217):** Password visibility toggle and `console.log('Login POST received data:', ...)` live inline inside the template (violates AGENTS.md external `defer` JS rule & Security Bingo `A3`/`D4`).
4. **WCAG focus & keyboard traps:**
   - `login.html.php` lines 155–162 put the HTML `hidden` attribute on `<input type="checkbox" name="remember">`, removing it from keyboard Tab order and assistive technology.
   - `globals.css` line 35 styles `button:focus-visible` only, omitting `a:focus-visible`, `input:focus-visible`, and `select:focus-visible`.
   - No skip-to-content link (`<a class="skip-link" href="#main-content">`) and no `prefers-reduced-motion` media query.
   - Login form uses `novalidate` without `aria-invalid` / `aria-describedby` linking errors to inputs.
5. **Missing shell controls & static drift:**
   - `navigation.php` has **no logout button/form** (`POST /logout` + CSRF) and **no `PL`/`EN` language switcher**; falls back to hardcoded `'Piotr Kątniak'` / `'Pokój 330 • DS-4 Balon'`.
   - All dashboard partials (`greeting`, `schedule`, `rooms`, `sidebar`, `footer`) ignore `$currentUser` and live DB data; `rooms.php` and `schedule.php` display `"DS-3 Akropol"` contradicting `003_seed_demo.sql` (`"DS-3 Bartek"`).
   - `not-found.html.php` is unstyled; no `403 Forbidden` or shared flash/loading/empty/error partials exist yet.
6. **External CSS CDN dependency:** `globals.css` uses `@import` for `meyer-reset` on `cdnjs.cloudflare.com`; replacing it with a compact local CSS reset avoids external CDN blocking and improves CSP/offline reliability.

---

## 2. Target UI architecture

### Flicker-free theme loading (`UI-01`, Criterion 18)
Split theme initialization from UI event wiring with **zero inline `<script>`**:

```html
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <meta name="csrf-token" content="<?= htmlspecialchars($csrfToken ?? '', ENT_QUOTES, 'UTF-8') ?>" />
    <title>...</title>
    <!-- 1. Anti-FOUC bootstrap runs synchronously BEFORE CSS parses -->
    <script src="<?= $assetUrl('/scripts/theme-init.js') ?>"></script>
    <!-- 2. Design tokens & stylesheets -->
    <link rel="stylesheet" href="<?= $assetUrl('/css/tokens.css') ?>">
    <link rel="stylesheet" href="<?= $assetUrl('/css/globals.css') ?>">
    ...
    <!-- 3. Interactive theme toggle & page modules load with defer -->
    <script src="<?= $assetUrl('/scripts/theme.js') ?>" defer></script>
</head>
```

- `public/scripts/theme-init.js` (~15 lines): reads `localStorage.getItem('theme')` (guarded in `try/catch`), falls back to `window.matchMedia('(prefers-color-scheme: light)').matches ? 'light' : 'dark'`, and sets `document.documentElement.setAttribute('data-theme', theme)` immediately before stylesheets render.
- `public/scripts/theme.js` (`defer`): wires `#theme-toggle` click handler, syncs `aria-pressed` / `aria-label` / visible label from localized `data-label-light` / `data-label-dark` / `data-aria-to-light` / `data-aria-to-dark` attributes rendered by PHP `Translator`, and listens for OS `prefers-color-scheme` changes when no manual override is saved.

### CSS naming & token invariants
- **Legacy compatibility:** Existing Figma Polish CSS class names in `login.css`, `main.css`, and `globals.css` stay intact so current Figma layouts never regress.
- **New components:** All new UI components (flash alerts, empty/loading/error banners, reservations grid/modal, admin user table, maintenance report cards, visually-hidden `.sr-only`, `.skip-link`, `.locale-switcher`, `.logout-form`) use **English** semantic class names and consume `tokens.css` variables exclusively (`--bg-*`, `--text-*`, `--accent-*`, `--status-*`, `--border-*`).

### Responsive & WCAG target (`>= 5` core views — Criteria 17 & 19)
Target 5+ verified responsive views (each captured in mobile `375px` + desktop `1280px+` for the 5+5 `README.md` screenshot requirement):
1. `/login` (and `/register`) — resident/staff authentication.
2. `/` — personalized resident/staff dashboard (`main.html.php`).
3. `/reservations` — common-room & laundry catalog + Fetch API booking calendar/list.
4. `/reports` (or `/announcements` / `/dormitories`) — fault reporting with photo upload & dormitory info.
5. `/admin/users` (or `/staff/messages`) — role-protected Fetch API user management & blocking panel.

Every view inherits shared skip-link, keyboard focus styles, semantic landmarks (`<header>`, `<nav>`, `<main id="main-content">`, `<footer>`), flash alerts (`role="status"` / `role="alert"`), and AA contrast across both dark and light themes, audited with Lighthouse + axe/WAVE (`UI-06`).
