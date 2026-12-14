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

## 2. Solo-developer Pull Request template

- **Branch naming:** `<type>/<task-id>-<short-name>` branched from `main` (e.g., `chore/infra-01-ai-workflow`, `feat/auth-01-logout-csrf`).
- **PR Title:** `<type>(<scope>): <imperative summary>` (e.g., `feat(auth): enforce POST logout with CSRF and protect dashboard`).
- **Base branch:** `main`.
- **Merge strategy (MANDATORY course rule):** Always merge using **Create a merge commit** (or `git merge --no-ff`). **NEVER** use *Squash and merge* or `git rebase -i` squashing, and **NEVER** force-push `main`.

```markdown
## Summary
<1–3 sentences explaining what changed, why, and which WdPAI criterion/section it advances.>

Task: `<PREFIX>-NN` · Section: `docs/sections/<section>/`

## Changes
- <one concise bullet per commit or logical area>

## Verification
1. PHP syntax / tests:
   - [ ] `docker compose exec -T php php -l <changed-files>` passes
   - [ ] *(Phase 4+)* `docker compose exec -T php vendor/bin/phpunit` passes
2. Runtime & UI (when routes/views/CSS/JS changed):
   - [ ] Checked affected routes on `http://localhost:8080` (happy path + `401`/`403`/`404`)
   - [ ] Verified dark and light mode (zero FOUC)
   - [ ] Verified mobile (`375px`), tablet (`768px`), and desktop (`1280px+`) viewports
   - [ ] Verified PL and EN translations (once i18n is active)
3. Security & hygiene:
   - [ ] No secrets, `.env`, or debug artifacts committed (`git status` & `git diff --cached` reviewed)
   - [ ] Security Bingo / RBAC / HTTP contract docs updated if behavior changed
   - [ ] Section `*_todo.md` updated (`## Current state` + `## Handoff log`)

## Merge reminder
- [ ] Merge with **Create a merge commit** (do **NOT** squash commits)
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
