---
name: add-portal-view
description: Create or update an HTML5 PHP view, partial, custom CSS stylesheet, or external defer ES6+ JavaScript module using tokens.css (light/dark anti-FOUC), WCAG 2.1 AA accessibility, bilingual PL/EN copy, and XSS-safe DOM updates.
---

# Skill: `add-portal-view`

## 1. Purpose and when to use
Use this skill whenever creating or modifying server-rendered PHP views in `public/views/`, shared partials in `public/views/partials/`, custom stylesheets in `public/css/`, or vanilla ES6+ client scripts in `public/scripts/` (including Fetch API pages such as `/reservations` and `/admin/users`).

## 2. Required context before starting
1. Read the target section's `AGENTS.md`, `architecture.md`, and active sections (`## Current state`, active `## Steps`, `## Open questions`) of `<section>_todo.md` (root `AGENTS.md` is already loaded).
2. Read [`docs/sections/ui-shell/AGENTS.md`](../../../docs/sections/ui-shell/AGENTS.md) and [`docs/sections/ui-shell/architecture.md`](../../../docs/sections/ui-shell/architecture.md).
3. Inspect live [`public/views/layout.html.php`](../../../public/views/layout.html.php), [`public/css/tokens.css`](../../../public/css/tokens.css), [`public/css/globals.css`](../../../public/css/globals.css), and [`public/scripts/theme.js`](../../../public/scripts/theme.js) before editing.

## 3. Step-by-step procedure
1. **Build semantic HTML5 fragments inside `layout.html.php` (Criterion 9):**
   - Render every page through `public/views/layout.html.php` and reuse shared partials (`navigation.php`, `mobile-nav.php`, `footer.php`, `flash.php`, `state-loading.php`, `state-empty.php`, `state-error.php`, and `status-page-header.php`/`status-page-footer.php` for auth/status-card views).
   - Use semantic landmarks (`<header>`, `<nav>`, `<main id="main-content">`, `<section>`, `<article>`, `<footer>`) and clean heading hierarchy (`h1` -> `h2` -> `h3`).
   - Escape **every** dynamic PHP value with `htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8')` (Security Bingo `D4`). Never run SQL queries or mutate session state inside view files.
2. **Use `tokens.css`, dark/light mode & anti-FOUC bootstrap (Criteria 16, 18):**
   - Style exclusively with custom CSS in `public/css/` consuming `public/css/tokens.css` variables (`--bg-*`, `--text-*`, `--accent-*`, `--status-*`, `--duty-*`, `--border-*`, `--shadow-*`) and reusable utilities such as `.custom-scrollbar` in `globals.css`. No CSS frameworks (Bootstrap/Tailwind) and no ad-hoc inline `style="..."` attributes.
   - Verify both **Dark Mode** (default `:root`) and **Light Mode** (`[data-theme="light"]`).
   - Keep the pre-CSS anti-FOUC bootstrap (`public/scripts/theme-init.js`) loaded **before** any `<link rel="stylesheet">` in `layout.html.php` so `<html data-theme>` is applied prior to first paint (`localStorage` + `prefers-color-scheme` fallback).
   - **Naming rule:** Preserve existing Figma Polish CSS class names (`.logowanie-dark`, `.nawigacja-portalu`, `.przelacznik-motywu`, `.ikona-mask`, etc.) untouched until an explicit CSS refactor task; write all **new** CSS classes, IDs, filenames, and JS identifiers in **English**.
3. **Enforce WCAG 2.1 AA accessibility & form semantics (Criteria 9, 19):**
   - Pair every form control with an explicit `<label for="...">` and proper HTML5 input type (`email`, `password`, `date`, `time`, `file`).
   - Never apply HTML `hidden` to interactive controls such as checkboxes or file inputs — use visually-hidden CSS (`.sr-only`) so keyboard `Tab`/`Space` and screen readers remain fully operable.
   - Link validation errors with `aria-invalid="true"`, `aria-describedby`, and `role="alert"` / `role="status"`.
   - Include `<input type="hidden" name="csrf_token" value="...">` inside every state-changing `<form method="post">`.
   - Ensure visible `:focus-visible` outlines on `a`, `button`, `input`, `select`, and `textarea`, provide meaningful `alt` on content images (`alt=""` on decorative icons/photos), meet WCAG AA contrast in both themes, and never convey status by color alone.
   - For native `<dialog>` modals (confirmations, booking rules, details): open via `showModal()`, label with `aria-labelledby`, support `Escape` dismissal, and restore focus to the triggering element on close.
4. **Wire bilingual `PL`/`EN` translations (Criterion 30, ADR-006):**
   - Resolve all visible text, navigation labels, `aria-label` values, validation messages, and empty/error copy from `lang/pl.php` and `lang/en.php` via `$t(...)` (keeping 1:1 key and `:placeholder` parity verified via `docker compose exec -T php php bin/check-i18n.php`).
   - Pass localized strings needed by client JS via `data-*` attributes on HTML elements rather than hardcoding Polish or English copy inside `public/scripts/*.js`.
   - Bind `<html lang="...">` dynamically to the active session locale (`pl` or `en`).
5. **Write modular external `defer` JavaScript & XSS-safe Fetch API DOM (Criteria 14, 15):**
   - Place all page logic in external `public/scripts/<module>.js` files loaded with `defer` — **zero inline `<script>` tags** and zero `console.log` debug dumps (Security Bingo `A3`, `D4`).
   - For Fetch API pages (`/reservations`, `/admin/users`, `/admin/rooms`, `/`): reuse shared `public/scripts/api-client.js` (once `INFRA-06.3` lands), read the CSRF token from `<meta name="csrf-token">`, send `X-CSRF-Token` on `POST`/`PATCH`/`DELETE`, cancel stale overlapping requests with `AbortController`, toggle `aria-busy` loading states, and handle empty, success, and error (`401`/`403`/`409`/`422`/`500`) states cleanly without page reload.
   - Construct dynamic DOM strictly with `document.createElement()` and `textContent` — **never** inject user or API data via raw `innerHTML` (Security Bingo `D4`).
6. **Verify responsiveness & MVP boundaries (Criterion 17):**
   - Ensure clean layout with zero horizontal overflow (`scrollWidth <= innerWidth`) and zero overlapping elements across mobile (`375px`), tablet (`768px`), and desktop (`1280px+`).
   - Keep out-of-MVP Figma controls (*Finanse i Opłaty*, *Wnioski i Formularze*, Microsoft 365 PK, `login.gov.pl`) non-functional placeholders (`disabled` / `aria-disabled="true"`).

## 4. Rules and common pitfalls
- **UI hiding is not security:** Conditionally hiding staff/admin nav links improves UX only; server-side RBAC in controllers/guards enforces real access control.
- **No stale mock data:** Never hardcode `"Piotr Kątniak"`, `"Pokój 330"`, or `"DS-3 Akropol"` (physical DB seed defines `"DS-3 Bartek"` in `docker/db/init/003_seed_demo.sql`).
- **Avoid external CDN fragility:** Do not introduce new third-party CSS/JS CDNs.
- **No passwords in views:** Never render raw password values back into `<input type="password" value="...">` on form validation failure (Security Bingo `B5`).

## 5. Verification checklist (DoD)
- [ ] `node .agents/scripts/verify-dod.mjs` passes (`php -l`, `node --check public/scripts/*.js`, and `bin/check-i18n.php`).
- [ ] All dynamic PHP values escaped via `htmlspecialchars(..., ENT_QUOTES, 'UTF-8')`; zero inline `<script>` or inline `style`; dynamic JS uses `textContent` only (with `AbortController` & `aria-busy` on Fetch views).
- [ ] Checked on `http://localhost:8080` in both **Dark** and **Light** modes (zero FOUC on hard reload in light mode).
- [ ] Checked mobile (`375px`), tablet (`768px`), and desktop (`1280px+`) viewports (zero horizontal overflow) plus keyboard-only `Tab`/`Shift+Tab`/`Enter`/`Space`/`Escape` focus navigation.
- [ ] Checked `PL` and `EN` copy and confirmed non-MVP controls stay placeholders.
