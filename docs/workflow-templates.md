# Workflow Templates — Portal Mieszkańca Domów Studenckich PK

Standard templates for solo-developer + Antigravity sessions, extracted from [`AGENTS.md`](../AGENTS.md) so root rules remain concise.

---

## 1. Section todo file format (`docs/sections/<section>/<section>_todo.md`)

`.agents/hooks/session-start.mjs` automatically reads `## Current state` from every `docs/sections/*/*_todo.md` file at session start, strips struck-through lines (`~~...~~`), and matches branch task IDs (e.g., `INFRA-01`, `AUTH-01`, `UI-01`).

```markdown
# <section> todo

Section: `<section>` (`<PREFIX>`) · Archive: [`history.md`](./history.md).

## Current state
Task in progress: <PREFIX>-NN · Branch: <type>/<prefix>-nn-<short-name> · Next step: <PREFIX>-NN.1

## Steps
### <PREFIX>-NN <task title>
- [ ] <PREFIX>-NN.1 <one deliverable>
  - Files: <exact paths created or modified>
  - Done when: <verifiable command, PHPUnit test, HTTP response, or UI check>
  - Depends on: <step ids or "none">

## Open questions
- [ ] <question or product/security decision> (Owner decision needed; impacts `<PREFIX>-NN`)

## Handoff log
### YYYY-MM-DD · <PREFIX>-NN.1
- Done: <concise summary of verified changes and checks run>
- Next conversation needs to know: <important context or follow-up>
- Fragile / not covered: <skipped checks, known limitations, or follow-ups>
```

### Todo hygiene rules
1. **One step per conversation:** each step is a single focused deliverable (typically 1–2 commits, a small set of files). If scope expands, stop and split it into follow-up steps.
2. **Never silently delete completed history:** keep active work in `<section>_todo.md` (target `< 15 KB`). Once completed tasks/handoffs grow past ~15 KB, move completed items verbatim to `docs/sections/<section>/history.md`. Strike superseded active lines through (`~~...~~`) with date and reason rather than erasing them.
3. **Keep `## Current state` clean:** one or two plain lines with zero `~~...~~` lines, always citing the active task ID (matching the branch name when a branch is active) so `session-start.mjs` injects crisp startup context.
4. **Stay within MVP scope:** unplanned features discovered mid-task go under `## Open questions` instead of expanding the active step.

---

## 2. Solo-developer Pull Request template (English title, Polish description)

- **Branch naming:** `<type>/<task-id>-<short-name>` branched from `main` (e.g., `chore/infra-01-ai-workflow`, `feat/auth-01-logout-csrf`).
- **PR language (owner preference):** Keep the **PR title** and Conventional Commit messages in **English**, and always write the **PR description in Polish**.
- **PR Title:** `<type>(<scope>): <imperative English summary>` (e.g., `feat(auth): enforce POST logout with CSRF and protect dashboard`).
- **Base branch:** `main`.
- **Merge strategy (MANDATORY course rule):** Always merge using **Create a merge commit** (or `git merge --no-ff`). **NEVER** use *Squash and merge* or `git rebase -i` squashing, and **NEVER** force-push `main`.

```markdown
## Podsumowanie
<1–3 zdania wyjaśniające co się zmieniło, dlaczego i które kryteria WdPAI / sekcje projektu to realizuje.>

Zadanie: `<PREFIX>-NN` · Sekcja: `docs/sections/<section>/`

## Zmiany
- <jeden zwięzły punkt na commit lub logiczny obszar zmian>

## Weryfikacja
1. Składnia PHP / testy:
   - [ ] `docker compose exec -T php php -l <zmienione-pliki>` przechodzi bez błędów
   - [ ] *(Faza 4+)* `docker compose exec -T php vendor/bin/phpunit` przechodzi bez błędów
2. Działanie aplikacji i UI (gdy zmieniono routing/widoki/CSS/JS):
   - [ ] Sprawdzono zmienione trasy na `http://localhost:8080` (poprawna ścieżka + `401`/`403`/`404`)
   - [ ] Zweryfikowano tryb ciemny i jasny (brak FOUC)
   - [ ] Zweryfikowano widoki mobile (`375px`), tablet (`768px`) i desktop (`1280px+`)
   - [ ] Zweryfikowano tłumaczenia PL i EN (po wdrożeniu i18n)
3. Bezpieczeństwo i higiena:
   - [ ] Brak sekretów, `.env` ani artefaktów debugowania w commitach (`git status` i `git diff --cached` sprawdzone)
   - [ ] Zaktualizowano Security Bingo / RBAC / kontrakt HTTP, jeśli zmieniło się zachowanie
   - [ ] Zaktualizowano plik `*_todo.md` sekcji (`## Current state` + `## Handoff log`)

## Przypomnienie o merge
- [ ] Zmergować przez **Create a merge commit** (NIE squashować commitów)
```

---

## 3. Agent commit proposal format (owner runs Git writes)

Agents never run `git commit`, `git push`, `git merge`, or branch-switching commands (enforced by `.agents/hooks/guard-commands.mjs`). At the end of each step, propose exact commands for the repository owner:

```sh
git status
git add <explicit/path/file1> <explicit/path/file2>
git diff --cached --stat
git commit -m "<type>(<scope>): <imperative lowercase English message>"
```

- Never propose `git add -A` or `git add .`.
- Group logically distinct deliverables into separate small Conventional Commits (`feat`, `fix`, `refactor`, `test`, `docs`, `chore`).
