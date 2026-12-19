---
name: review-and-handoff
description: Run Docker DoD checks, launch canonical reviewer subagents via define_subagent/invoke_subagent (plus optional browser UI checks), update section *_todo.md and Handoff log, and prepare exact non-squashed Conventional Commit commands and PR summaries.
---

# Skill: `review-and-handoff`

## 1. Purpose and when to use
Use this skill at the close of every implementation or documentation step (and before opening a Pull Request) to verify Definition of Done checks inside Docker, run the appropriate specialized reviewers, update continuity docs cleanly, and hand exact Git commands to the repository owner.

## 2. Required context before starting
1. Follow root `AGENTS.md` (*Commands & Definition of Done*, *Session workflow*, *Git*).
2. Read [`docs/workflow-templates.md`](../../../docs/workflow-templates.md) for todo hygiene, PR template, and commit proposal format.
3. Read the target section's `docs/sections/<section>/<section>_todo.md` and `AGENTS.md`.
4. Read the applicable reviewer profile(s) in `.agents/subagents/`.

## 3. Step-by-step procedure
1. **Execute Docker & Host Definition of Done checks:**
   - Run the unified read-only DoD runner (validates `docker compose config --quiet`, `php -l` on changed PHP files, `node --check` on changed JS files, PL/EN key & `:placeholder` parity via `bin/check-i18n.php`, `database/dump.sql` UTF-8 LF hygiene, plus optional `--migrations` / `--cron` / `--all`):
     ```sh
     node .agents/scripts/verify-dod.mjs
     ```
   - *(Phase 4+, once `phpunit/phpunit` is installed in `INFRA-08`)* Run unit tests:
     ```sh
     docker compose exec -T php vendor/bin/phpunit
     ```
   - You may run these directly or delegate them to `verification-runner` (see Step 2).
   - **Honest reporting:** If Docker is stopped or PHPUnit is not yet installed, report the check explicitly as *SKIPPED* with the exact reason — never claim an unexecuted check passed.
2. **Invoke canonical reviewer subagents (`define_subagent` + `invoke_subagent`) & optional `browser` check:**
   - Select every reviewer matching the files changed in this step, read its `.agents/subagents/<name>.md` playbook, register it via `define_subagent` with the playbook as `SystemPrompt`, and launch it via `invoke_subagent`:
     - **Security / auth / SQL / uploads / Docker-PHP-Nginx / `.agents/` changes** -> `security-auditor` ([`.agents/subagents/security-auditor.md`](../../subagents/security-auditor.md), **`EnableWriteTools: false`**).
     - **Routes / HTTP-JSON contracts / DB schema-migrations / domain rules / MVC boundaries** -> `contract-checker` ([`.agents/subagents/contract-checker.md`](../../subagents/contract-checker.md), **`EnableWriteTools: false`**).
     - **Views / partials / CSS tokens / theme / JS / WCAG / i18n copy** -> `ui-standards-reviewer` ([`.agents/subagents/ui-standards-reviewer.md`](../../subagents/ui-standards-reviewer.md), **`EnableWriteTools: false`**).
     - **Full Docker DoD & test suite verification** -> `verification-runner` ([`.agents/subagents/verification-runner.md`](../../subagents/verification-runner.md), **`EnableWriteTools: true`**).
   - **Optional live UI verification (`browser` subagent):** Whenever views, CSS, theme, JS, or routes changed and the stack is running on `http://localhost:8080`, delegate a live visual/interactive check to the built-in `browser` subagent (happy path + `401`/`403`/`404`, Dark & Light modes with zero FOUC, `375px` / `768px` / `1280px+` viewports, keyboard focus, and `PL`/`EN` switch).
   - Resolve all `[REQUIRED CHANGE]` blockers before handing off (or escalate explicitly if out of step scope).
3. **Sync documentation & section `*_todo.md`:**
   - Update affected living docs when live behavior or module inventory changed (`AGENTS.md`, `README.md`, `docs/project-status.md`, `docs/contracts/http-contract.md`, `docs/database/schema.md`, `docs/sections/auth-rbac/permissions.md`, `docs/sections/auth-rbac/security.md`).
   - Update `docs/sections/<section>/<section>_todo.md`:
     - Tick completed step checkbox(es) `[x]`.
     - Update `## Current state` cleanly (1–2 plain lines, zero `~~...~~` lines, stating completed/active task ID and exact next step so `.agents/hooks/session-start.mjs` injects accurate context).
     - Append a dated `## Handoff log` entry (`### YYYY-MM-DD · <TASK-ID>` with `Done`, `Next conversation needs to know`, `Fragile / not covered`).
     - Archive completed tasks/handoffs verbatim to `docs/sections/<section>/history.md` once `*_todo.md` exceeds ~15 KB.
4. **Propose exact owner-executed Git commits & PR summary (no squashing):**
   - Run read-only `git status` and `git diff --stat` to confirm only intended files changed and zero secrets/debug artifacts exist.
   - Group logical deliverables into small Conventional Commits (`feat`, `fix`, `refactor`, `test`, `docs`, `chore`; English, lowercase, imperative) using **explicit file paths**:
     ```sh
     git status
     git add <explicit/file1> <explicit/file2>
     git diff --cached --stat
     git commit -m "<type>(<scope>): <imperative summary>"
     ```
   - Never suggest `git add -A`, `git add .`, `git merge --squash`, `Squash and merge`, or interactive rebase squashing.
   - When the branch task is ready for PR into `main`, provide a ready-to-paste PR with an **English title** and **Polish description** matching [`docs/workflow-templates.md`](../../../docs/workflow-templates.md) (while keeping Conventional Commit messages in English), with the mandatory reminder to use **Create a merge commit** (`--no-ff`).

## 4. Rules and common pitfalls
- **Owner-only Git writes:** Agents never execute `git commit`, `git push`, `git merge`, `git rebase`, `git switch`, or `git checkout` (blocked by `.agents/hooks/guard-commands.mjs`).
- **Enforce read-only isolation:** Always pass `EnableWriteTools: false` when registering `security-auditor`, `contract-checker`, and `ui-standards-reviewer` via `define_subagent`.
- **No silent skipping:** Clearly distinguish between checks that passed, checks that failed, and checks that were skipped (e.g., Docker stopped or Phase 4 PHPUnit not yet installed).
- **One step per conversation:** If review uncovers unrelated debt outside the active step, record it in the appropriate section `*_todo.md` instead of expanding scope mid-handoff.

## 5. Verification checklist (DoD)
- [ ] Applicable DoD checks (`node .agents/scripts/verify-dod.mjs`, including `docker compose config`, `php -l`, `node --check`, `bin/check-i18n.php`, `dump.sql` hygiene, plus Phase 4 `phpunit`) executed and reported honestly.
- [ ] Relevant reviewer subagent(s) (and optional `browser` check for UI/route changes) completed with zero unresolved `[REQUIRED CHANGE]` items.
- [ ] Section `*_todo.md` (`## Current state` clean without `~~...~~`, ticked steps, dated `## Handoff log`) and affected docs synced.
- [ ] Exact `git add <explicit files>` + Conventional Commit commands (and PR description with **Create a merge commit** when branch is complete) presented to the owner.
