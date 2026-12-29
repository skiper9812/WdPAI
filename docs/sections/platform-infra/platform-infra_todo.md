# platform-infra todo

Section: `platform-infra` (`INFRA`) · Archive: [`history.md`](./history.md) *(contains `INFRA-01`–`INFRA-06`)*.

## Current state
Task completed: INFRA-07.1 · Branch: `feat/infra-07-upload-service` (create branch from `main` before committing, then merge via **Create a merge commit**) · Next step: `INFRA-08.1` (PHPUnit test harness), or any unblocked Phase 3 module (`ADM-01.1` / `ADM-02.2`, `SCH-01.1` / `SCH-04.1`, `NOTIF-01.1`, `PROF-01.1`).

## Steps

### INFRA-07 Safe photo upload infrastructure
- [x] INFRA-07.1 Implement `src/Service/UploadService.php` (size cap, `finfo` MIME check, `getimagesize` sanity check, allowlisted extensions mapped from MIME, random filenames, subdirectory allowlist `'rooms'` / `'reports'` via `storeImage(array $file, string $subdirectory): string`, and `delete(string $relativePath): void` for rollback/replacement cleanup) + dedicated `uploads-data` volume
  - Files: `src/Service/UploadService.php`, `src/Container.php`, `lang/pl.php`, `lang/en.php`, `docker-compose.yaml`, `docker/nginx/nginx.conf`, `docker/php/Dockerfile`, `docker/php/entrypoint.sh`, `public/uploads/.gitkeep`, `.gitignore`
  - Done when: valid JPEG/PNG/WebP saves with random filename into `/uploads/rooms/` or `/uploads/reports/` outside `src/`, `delete()` removes old files safely without path traversal, and spoofed PHP/text files or oversized files are rejected
  - Depends on: INFRA-02.2, INFRA-03.2, INFRA-06.3

### INFRA-08 PHPUnit test harness (Phase 4, ADR-007)
- [ ] INFRA-08.1 Add `phpunit/phpunit` to `composer.json` `require-dev`, configure `phpunit.xml`, update local `docker-compose.yaml` to install dev deps, and add core unit tests
  - Files: `composer.json`, `composer.lock`, `phpunit.xml`, `docker-compose.yaml`, `tests/`
  - Done when: `docker compose exec -T php vendor/bin/phpunit` passes with isolated unit tests for core services/policies
  - Depends on: INFRA-03.2

### INFRA-09 Production deployment & 14-section `README.md`
- [ ] INFRA-09.1 Add `compose.production.yaml` and `Caddyfile` (automatic HTTPS, `--no-dev`, `display_errors=0`) and verify live deployment
  - Files: `compose.production.yaml`, `Caddyfile`
  - Done when: production stack validates cleanly and deployed public URL responds over HTTPS
  - Depends on: INFRA-08.1
- [ ] INFRA-09.2 Complete full 14-section `README.md` (with synced Mermaid ERD, WCAG report, Security Bingo evidence table, 5+5 screenshots, CRON/mail, deploy URL)
  - Files: `README.md`
  - Done when: clean clone following `README.md` alone passes all 36 evaluation criteria checks
  - Depends on: INFRA-09.1, `UI-06`, `AUTH-06`

## Open questions
- [x] Confirm SMTP transport implementation for `MailService`: custom PHP socket SMTP client (no external packages) against Mailpit (`mailpit:1025` in dev), per owner decision (`https://ii.pk.edu.pl/~awidlak/content/45`).
- [x] Confirm CRON scheduling topology in Docker Compose: separate lightweight `cron` service using the built `php` image running `crond -f` (decided by owner before `RES-01.1` / `INFRA-06.2`).
- [ ] Confirm public deployment target (VPS provider + domain for `Caddyfile` automatic HTTPS) before `INFRA-09.1`.

## Handoff log
### 2026-12-29 · INFRA-07.1
- Done: Implemented `src/Service/UploadService.php` (allowlisted subdirectories `'rooms'` / `'reports'`, `hasUploadedFile()` cleanly separating `UPLOAD_ERR_NO_FILE` from oversized/malformed multi-file `photo[]` uploads, strict `$_FILES` shape/error validation, disallowed client-extension & control-byte checks including trailing dots, `is_uploaded_file()` + non-symlink guard, real on-disk `filesize()` cap `5 MiB`, dual `finfo(FILEINFO_MIME_TYPE)` + `getimagesize()` check for `image/jpeg`, `image/png`, `image/webp` `<= 4096×4096 px`, MIME-derived extensions, CSPRNG `bin2hex(random_bytes(16))` filenames, non-executable `0644` permissions, traversal-/symlink-/static-asset-safe `isManagedPath()` & `delete(string $relativePath, ?string $expectedSubdirectory = null): void`, localized `422` field errors via `Translator`, `LogSanitizer`-redacted error logging, and injectable test seams for PHPUnit), registered it as a lazy singleton in `src/Container.php`, and added 8 PL/EN `upload.error.*` translation keys in `lang/{pl,en}.php` (`572/572` parity). Added named Docker volume `uploads-data` in `docker-compose.yaml` (`rw` on `php`, `:ro` on `server`, absent on `cron`), `public/uploads/.gitkeep` + `.gitignore` rule, `www-data:www-data` `0755` directory init in `docker/php/Dockerfile` & `mountpoint -q`/`[ ! -L ]`-guarded `docker/php/entrypoint.sh`, and hardened `docker/nginx/nginx.conf` `location ^~ /uploads/` (`autoindex off`, `disable_symlinks on from=$document_root`, dotfile/PHP blocks, quoted canonical allowlist regex `"^/uploads/(?:rooms|reports)/[0-9a-f]{32}\.(?:jpg|png|webp)$"`, full security headers + `Content-Security-Policy: default-src 'none'; sandbox`, `Cache-Control: private, no-transform, max-age=3600`, `404` catch-all). Synced `AGENTS.md`, `docs/project-status.md`, `docs/sections/platform-infra/{AGENTS,architecture}.md`, `docs/sections/auth-rbac/security.md`, `docs/contracts/http-contract.md`, and `docs/product/evaluation-criteria.md`. Verified via rebuilt `php`/`server`/`cron` containers: `node .agents/scripts/verify-dod.mjs` (0 failed: `docker compose config`, `php -l` 4/4, `check-i18n.php` 572/572, `dump.sql` hygiene; JS check skipped as no JS changed), `nginx -t`, `server` `:ro` mount confirmation, `www-data` ownership & clean host `public/uploads/.gitkeep`, 82/82 live `www-data` `UploadService` + Nginx HTTP assertions (JPEG/PNG/WebP `200`, spoofed `.php`/`.php.`/SVG/GIF/text/oversize/pixel-bomb/nested `photo[]`/symlink/traversal rejected, scoped `delete()` verified, `/uploads/rooms/evil.php` & non-canonical paths `404`, `POST` `405`), 4/4 portal regression routes, and canonical reviewers (`security-auditor`: **PASS** 0 required, `contract-checker`: **CONSISTENT** 0 required).
- Next conversation needs to know: Create branch `feat/infra-07-upload-service` from `main` before committing, push, and merge into `main` via GitHub PR using **Create a merge commit** (never squash). `ADM-02.2` (room photo upload via `UploadService::storeImage($_FILES['photo'], UploadService::SUBDIR_ROOMS)` + `delete($oldPath, UploadService::SUBDIR_ROOMS)`) and `SCH-04.1` (optional maintenance fault report photo via `hasUploadedFile()` + `storeImage(..., UploadService::SUBDIR_REPORTS)`) are now completely unblocked.
- Fragile / not covered: PHPUnit (`vendor/bin/phpunit`) remains `SKIPPED` until `INFRA-08.1` installs `phpunit/phpunit` — port the `UploadService` cases into `tests/` during `INFRA-08.1`. Optional future hardening noted by reviewers: EXIF stripping via GD re-encoding (requiring `libwebp` + `--with-webp` in `docker/php/Dockerfile`) and `X-Accel-Redirect` behind `report.read` if fault-report photos are deemed PII in `SCH-04.1`.
