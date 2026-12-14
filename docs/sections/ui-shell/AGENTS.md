# UI shell and design system: AGENTS.md

Local rules for the `ui-shell` (`UI`) section. Root [`AGENTS.md`](../../../AGENTS.md) applies in full and takes precedence. Design detail is in [`architecture.md`](./architecture.md) and the active step plan is in [`ui-shell_todo.md`](./ui-shell_todo.md).

## Scope

- **Task ID prefix:** `UI`
- **WdPAI criteria covered:** `#9` Semantic HTML & shared partials, `#14` Vanilla JS modules, `#16` Consistent CSS Design, `#17` Responsiveness (`>= 5` core views across mobile/tablet/desktop), `#18` Dark/Light mode (`data-theme` + `localStorage` + `prefers-color-scheme` + pre-CSS anti-FOUC script), `#19` WCAG 2.1 AA compliance & audit report, `#30` Bilingual UI (`PL` + `EN` in templates & client scripts), plus `#1` real 5 mobile + 5 desktop README screenshots.
- **Out of scope:** Backend business logic, SQL queries, and implementing out-of-MVP Figma screens (*Finanse i Opłaty*, *Wnioski i Formularze*, Microsoft 365 PK / `login.gov.pl` SSO).

## Read before starting

- [`docs/product/prd.md`](../../product/prd.md) and [`docs/product/evaluation-criteria.md`](../../product/evaluation-criteria.md)
- Section docs: [`architecture.md`](./architecture.md) and active sections of [`ui-shell_todo.md`](./ui-shell_todo.md)
- Live files: `public/views/layout.html.php`, `public/views/login.html.php`, `public/views/main.html.php`, `public/views/not-found.html.php`, `public/views/partials/*.php`, `public/css/tokens.css`, `public/css/globals.css`, `public/css/login.css`, `public/css/main.css`, `public/scripts/theme.js`.

## Owned paths

- **Shared layout & shell views:** `public/views/layout.html.php`, `public/views/not-found.html.php`, `public/views/forbidden.html.php` *(planned)*, `public/views/partials/` (`navigation.php`, `mobile-nav.php`, `footer.php`, `greeting.php`, `sidebar.php`, `rooms.php`, `schedule.php`, plus planned `flash.php` / state partials).
- **Stylesheets & design tokens:** `public/css/tokens.css`, `public/css/globals.css`, `public/css/login.css`, `public/css/main.css`, and shared component CSS.
- **Shell & shared client scripts:** `public/scripts/theme-init.js` *(planned pre-CSS anti-FOUC)*, `public/scripts/theme.js`, `public/scripts/login.js` *(planned)*, shared Fetch/DOM helpers.
- **Static visual assets:** `public/img/`.

## Section checks

- `docker compose exec -T php php -l <changed-view.php>` on every modified `.php` template.
- Inspect affected pages on `http://localhost:8080` in **both dark and light modes** (verify zero FOUC on hard reload in light mode).
- Check responsive viewports: mobile (`375px`), tablet (`768px`), and desktop (`1280px+`) — zero horizontal overflow (`scrollWidth <= innerWidth`) and no overlapping controls.
- Keyboard-only navigation pass (`Tab` / `Shift+Tab` / `Enter` / `Space`) confirming visible focus rings and reachable controls.
- Verify both `PL` and `EN` locales once `INFRA-05` (`Translator`) is active.

## Rules

1. **Preserve legacy Figma Polish CSS class names:** Do **not** rename existing Figma-exported Polish CSS classes (`.logowanie-dark`, `.nawigacja-portalu`, `.przelacznik-motywu`, `.ikona-mask`, `.uczelnia-i-domy`, `.pole-logowania`, `.administracja-footer`, etc.) until an explicit CSS refactor task is scheduled. Write all **new** CSS classes, IDs, filenames, and JS identifiers in **English**.
2. **Anti-FOUC script MUST load before CSS in `<head>`:** In `public/views/layout.html.php`, execute the tiny theme-bootstrap script (`theme-init.js`) **before** any `<link rel="stylesheet">` so `<html data-theme="...">` is set prior to first paint (Criterion 18). Interactive toggle wiring runs in `defer` `theme.js`.
3. **No frameworks, no inline styles, no inline scripts:** Use custom CSS driven by `public/css/tokens.css` variables for both dark (default) and light (`[data-theme="light"]`) modes. Load page JS exclusively from external `defer` files (`public/scripts/`). Never use raw unescaped `innerHTML`; build dynamic DOM with `textContent` / `document.createElement`.
4. **Strict HTML escaping & bilingual copy:** Escape every dynamic PHP value with `htmlspecialchars(..., ENT_QUOTES, 'UTF-8')`. Once `Translator` (`INFRA-05`) lands, source all UI strings (and `data-*` attributes consumed by JS) from `lang/pl.php` and `lang/en.php`, and set `<html lang="<?= $locale ?>">` dynamically.
5. **WCAG 2.1 AA by default:** Every form input has an explicit `<label for="...">` (never `hidden` on interactive inputs — use visually-hidden CSS `.sr-only` so keyboard & screen readers work), every image has accurate `alt` (or `alt=""` if decorative), interactive elements (`a`, `button`, `input`, `select`) have clear `:focus-visible` outlines, and color contrast meets AA in both themes.
6. **Non-MVP Figma controls stay placeholders:** Keep *Finanse i Opłaty*, *Wnioski i Formularze*, Microsoft 365 PK, and `login.gov.pl` controls non-functional and clearly marked/disabled (e.g., `aria-disabled="true"` / tooltip) until explicitly authorized.

## Handoffs

- **From `platform-infra`:** `Translator` + `lang/pl.php` / `lang/en.php` (`INFRA-05`) and removal of Lab 2 leftover routes (`INFRA-03.1`).
- **From `auth-rbac`:** `POST /logout` CSRF form contract, `<meta name="csrf-token">`, removal of `$debugPayload`, and login/register error keys (`AUTH-01`, `AUTH-04`).
- **To `reservations`, `schedules-info`, `notifications-comms`, `admin-panel`:** Shared `layout.html.php`, `tokens.css` variables, flash/loading/empty/error partials, and role-aware navigation tabs.
