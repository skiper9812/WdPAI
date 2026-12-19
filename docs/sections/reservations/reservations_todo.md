# reservations todo

Section: `reservations` (`RES`) · Archive: `history.md` *(created when completed tasks are archived)*.

## Current state
Task completed: RES-05.2 · Branch: `fix/res-04-reservations-hardening` (ready to commit and merge via **Create a merge commit** into `main`) · Next step: `INFRA-06.2` (idempotent CRON job `bin/cron-reservations.php`, unblocked for `reservations` expiry & reminders).

## Steps

### RES-01 Database schema, migrations & test seeder
- [x] RES-01.1 Create PostgreSQL 18 migrations for `common_rooms` (including `availability_status` / maintenance state, `capacity`, `category`, `dormitory_id`), `room_booking_rules` (supporting simple numeric limits such as `max_duration_hours <= X`, `max_daily_hours <= Y` as well as policy rules such as `restrict_to_resident_dormitory` — e.g. blocking laundry bookings from other dorms), and `reservations` (with exclusion/conflict constraints and `status`), plus a realistic sample seeder (`database/seed.sql` or dedicated dev seeder) that populates multiple rooms per dormitory (including 10+ laundry rooms per DS, fully-booked-for-today rooms, out-of-service/maintenance rooms, and sample booking rules) so card overflow, availability filtering, rule enforcement, and disabled room states can be tested end-to-end
  - Files: `database/migrations/0007_init_common_rooms.sql`, `database/migrations/0008_init_reservations.sql`, `database/seed.sql`, `database/dump.sql`, `docs/database/schema.md`
  - Done when: `bin/migrate.php --seed` runs idempotently and populates rooms with mixed availability (`available`, `full`, `maintenance`), booking rules, and 10+ rooms per dorm for overflow verification
  - Depends on: `INFRA-04.1`

### RES-02 Domain models, repositories & transactional booking service
- [x] RES-02.1 Implement `CommonRoom`, `Reservation`, `CommonRoomRepository`, `ReservationRepository`, and `ReservationService` (evaluating configurable `room_booking_rules` — max duration/daily limits and cross-dormitory restrictions like own-dorm-only laundry — plus per-slot availability filtering and `SELECT ... FOR UPDATE` conflict transactions returning `409` / `422`)
  - Files: `src/Model/CommonRoom.php`, `src/Model/Reservation.php`, `src/Repository/CommonRoomRepository.php`, `src/Repository/ReservationRepository.php`, `src/Service/ReservationService.php`, `src/Container.php`
  - Done when: room queries compute live per-day availability (`available`, `full`, `maintenance`), booking creation enforces all active room/category rules, and concurrent bookings are transactionally safe against double-booking
  - Depends on: RES-01.1

### RES-03 REST `/api/rooms` & `/api/reservations` + live `reservations.js` wiring
- [x] RES-03.1 Implement `/api/rooms`, `/api/reservations` (`GET`/`POST`), and `/api/reservations/{id}` (`DELETE`) with `X-CSRF-Token`, default-deny RBAC (`Authorization::ACTION_RESERVATION_*`), and wire `public/scripts/reservations.js` to live Fetch API endpoints
  - Files: `src/controllers/ReservationController.php`, `src/controllers/ApiReservationController.php`, `public/index.php`, `public/views/reservations.html.php`, `public/scripts/reservations.js`, `docs/contracts/http-contract.md`
  - Done when: `/reservations` loads live DB rooms & availability, books and cancels slots via Fetch API without page reload, and passes `401`/`403`/`409`/`422` checks
  - Depends on: RES-02.1

### RES-04 Backend RBAC, slot-time consistency, live UI & role views
- [x] RES-04.1 Fix `buildDaySlots()` past-slot cutoff consistency (`$cursor < $now`), route `scope=dorm` and `reservation_id` visibility through `Authorization::can()`, remove dead `getReservationForCaller()`, standardize `409 reservation_conflict`, wire `DormitoryRepository` + `?dormitory=&category=&room=` in `ReservationController`, and add `GET /rooms/{id}`
  - Files: `src/Model/Dormitory.php`, `src/Service/ReservationService.php`, `src/controllers/ApiReservationController.php`, `src/controllers/ReservationController.php`, `src/Container.php`, `public/index.php`
  - Done when: `porter` sees `reservation_id` only for own dorm, `student` `scope=dorm` returns `403`, `/rooms/{id}` returns `303`/`404`, and ongoing slots are marked `past`
  - Depends on: RES-03.1
- [x] RES-04.2 Wire `AbortController` + `aria-busy` loading states in `reservations.js`, replace static dorm cards, rules list, and live spotlight with DB data, add `porter`/`administration`/`admin` `scope=dorm` UI + disabled booking state for `porter`, and link dashboard `rooms.php`/`schedule.php` buttons to `/reservations`
  - Files: `public/views/reservations.html.php`, `public/scripts/reservations.js`, `public/css/reservations.css`, `public/views/partials/rooms.php`, `public/views/partials/schedule.php`, `public/css/main.css`, `lang/pl.php`, `lang/en.php`
  - Done when: `reservations.js` handles loading/empty/success/error states without race conditions, staff can view/cancel dorm bookings, and dashboard buttons navigate to `/reservations`
  - Depends on: RES-04.1

### RES-05 Verification, reviews & documentation sync
- [x] RES-05.1 Run multi-role HTTP checks, ephemeral `database/dump.sql` clean-import smoke test, and `security-auditor`, `contract-checker`, and `ui-standards-reviewer` reviews (fixing CSS token/contrast issues)
  - Files: `public/css/reservations.css`, `public/scripts/reservations.js`, `public/views/reservations.html.php`, `src/controllers/ApiReservationController.php`
  - Done when: `dump.sql` imports cleanly on empty DB, all 3 reviewer subagents have 0 open required changes, and `php -l` / `node --check` pass
  - Depends on: RES-04.2
- [x] RES-05.2 Create `docs/sections/reservations/{AGENTS.md,architecture.md}`, update `reservations_todo.md`, and sync `http-contract.md`, `schema.md`, `project-status.md`, `architecture.md`, and `AGENTS.md`
  - Files: `docs/sections/reservations/{AGENTS.md,architecture.md,reservations_todo.md}`, `docs/contracts/http-contract.md`, `docs/database/schema.md`, `docs/project-status.md`, `docs/architecture.md`, `AGENTS.md`
  - Done when: all contracts, schema docs, and section docs match live `RES` code
  - Depends on: RES-05.1

## Open questions
- [x] **Room photo uploads (Criterion 34):** Delegated to `ADM-02.1` (`/admin/rooms` in `docs/sections/admin-panel/admin-panel_todo.md`) and `INFRA-07.1` (`UploadService`).
- [ ] **Staff key-handover status (`completed` vs `confirmed`):** Confirm during `ADM-02` / `SCH` whether porters need a dedicated "Key handed over / Completed" button on `/reservations` or if `INFRA-06.2` CRON expiry + `DELETE` cancellation suffices for MVP.

## Handoff log
### 2026-12-19 · RES-04 & RES-05
- Done: Completed `RES-04.1` (fixed `buildDaySlots()` `$cursor < $now` past-slot consistency, enforced `Authorization::can()` for `scope=dorm` and `reservation_id` visibility, removed dead `getReservationForCaller()`, standardized `409 reservation_conflict`, added `Dormitory::toArray()`, wired `?dormitory=&category=&room=` in `ReservationController`, and added `GET /rooms/{id}`), `RES-04.2` (added `AbortController` + `aria-busy` loading states in `reservations.js`, DB-backed `dormCards`/`rules`/`liveSpotlight`, `porter`/`staff` `scope=dorm` UI + disabled booking state for `porter`, `08:00 - 22:00` hours, and dashboard links in `rooms.php`/`schedule.php`), `RES-05.1` (fixed `reservations.css` `--bg-card` / `--status-error-*` / selected badge contrast, `reservations.js` scope-tab error surfacing, SSR `$canBookFlag` gating, and `ApiReservationController` `400` on invalid `scope`), and `RES-05.2` (created `docs/sections/reservations/{AGENTS.md,architecture.md}` and synced `http-contract.md`, `schema.md`, `project-status.md`, `architecture.md`, and `AGENTS.md`).
- Verified: `php -l` on all touched PHP files, `node --check public/scripts/reservations.js`, PL/EN `546`/`546` parity, live HTTP checks (`401`/`303`/`404`/`400`/`403`/`201`/`409`/`204` across `student` and `porter`), ephemeral `database/dump.sql` clean-import smoke test (`4|47|15|15`), and `security-auditor` (`PASS`), `contract-checker` (`CONSISTENT`), and `ui-standards-reviewer` (3 required CSS fixes applied and re-linted).
- Next conversation needs to know: `INFRA-06.2` (`bin/cron-reservations.php`) can now proceed on `reservations` (`v_active_reservations`, `reminder_sent_at`, `status = 'expired'`). Note `cleaning_duties` (`SCH`) is not yet created, so `INFRA-06.2` should handle reservation expiry/reminders cleanly and leave duty reminders guarded or queued for `SCH`.
### 2026-12-19 · RES-03.1
- Done: Implemented `src/controllers/ApiReservationController.php` (`GET /api/rooms`, `GET /api/rooms/{id}`, `GET /api/reservations`, `POST /api/reservations`, `DELETE /api/reservations/{id}`) registered in `src/Container.php` and `public/index.php` with `X-CSRF-Token` validation and server-side RBAC/ownership checks. Updated `src/controllers/ReservationController.php` and `public/views/reservations.html.php` to render live DB rooms, day tabs, slots, and active user reservations (removing mock catalog/slots), added `.res-my-*` styles to `public/css/reservations.css` and PL/EN keys to `lang/{pl,en}.php`, rewired `public/scripts/reservations.js` to live Fetch API calls using `textContent`/`createElement` only, and updated `docs/contracts/http-contract.md`.
- Verified: `docker compose exec -T php php -l` passed on all 7 touched PHP files; end-to-end HTTP checks against `http://localhost:8080` verified unauthenticated `401`, student login `303`, `/reservations` `200`, `GET /api/rooms` `200`, `GET /api/rooms/{id}` `200`, missing `X-CSRF-Token` `403`, invalid payload `422`, `POST /api/reservations` `201`, rule limit `422`, `GET /api/reservations?scope=dorm` as student `403`, `GET /api/reservations?scope=mine` `200`, and `DELETE /api/reservations/{id}` `204`.
- Next conversation needs to know: `RES-01`–`RES-03` are complete on `feat/res-01-backend-reservations`. Commit and merge via **Create a merge commit** before starting the next section.

### 2026-12-19 · RES-02.1
- Done: Implemented `src/Model/CommonRoom.php` and `src/Model/Reservation.php`, `src/Repository/CommonRoomRepository.php` (`findAllFiltered`, `findById`, `findByIdForUpdate`, `findByCode`, `findEffectiveRulesForRoom`) and `src/Repository/ReservationRepository.php` (`findById`, `findByIdForUpdate`, `findFiltered`, batch `findConfirmedForRoomsInRange`, `hasOverlappingConfirmedBooking`, `sumUserConfirmedMinutesInRange`, `countUserConfirmedBookingsInRange`, `create`, `cancel`), and `src/Service/ReservationService.php` (live per-day availability computation across `available`/`full`/`maintenance`, `Europe/Warsaw` 08:00–22:00 slot generation, `room_booking_rules` enforcement including `restrict_to_resident_dormitory`, `max_duration_hours`, `max_daily_hours`, `max_weekly_bookings`, `min_advance_minutes`, `max_advance_days`, and `SELECT ... FOR UPDATE` transactional booking/cancellation with `409`/`422` `HttpException` mapping). Registered repositories and service in `src/Container.php` and added PL/EN error keys to `lang/pl.php` and `lang/en.php`.
- Verified: `php -l` passed on all 8 touched PHP files; live PDO integration check in the `php` container verified `listRooms()` (`47` rooms: `42` available, `2` full, `3` maintenance; `10` DS-4 laundry rooms), cross-dorm laundry `422`, maintenance `409`, max-duration `422`, valid booking creation with 4-digit PIN, overlap conflict `409`, cancellation, and cleanup.
- Next conversation needs to know: `RES-03.1` (`/api/rooms`, `/api/reservations`, `/api/reservations/{id}` + `reservations.js` wiring) is now unblocked.

### 2026-12-19 · RES-01.1
- Done: Added PostgreSQL 18 migrations `database/migrations/0007_init_common_rooms.sql` (`common_rooms`, `room_booking_rules`, `set_updated_at()` triggers, partial unique rule indexes) and `database/migrations/0008_init_reservations.sql` (`btree_gist` extension, `reservations` with `excl_reservations_no_overlap` exclusion constraint on `(room_id, tstzrange(starts_at, ends_at, '[)')) WHERE (status = 'confirmed')`, and `v_active_reservations` reporting view). Extended `database/seed.sql` idempotently with 47 common rooms (7 recreation/study + 10 laundry rooms per DS-1..DS-4, 3 in `maintenance`), 15 category `room_booking_rules` (including `restrict_to_resident_dormitory` for `laundry`), and 15 sample confirmed reservations (full-day today slots for `ds4-laundry-4` and `ds1-laundry-2` + 1 upcoming student booking). Verified repeated `bin/migrate.php --seed` idempotency, PDO counts (`47` rooms, `15` rules, `15` reservations), `SQLSTATE 23P01` exclusion rejection on overlapping confirmed slots, exported UTF-8 `database/dump.sql`, and synced `docs/database/schema.md`.
- Next conversation needs to know: Create branch `feat/res-01-backend-reservations` from `main` before committing (or continue `RES-02.1` on it). `RES-02.1` (`CommonRoom`, `Reservation`, repositories, and transactional `ReservationService`) is now unblocked.
- Fragile / not covered: `database/dump.sql` was exported from the live DB via `pg_dump` but not re-imported into a separate ephemeral DB in this step (destructive `DROP` commands are gated).

### 2026-12-19 · UI-04 (reservations mock-up)
- Done: Built interactive `/reservations` UI mock-up (`ReservationController`, `reservations.html.php`, `reservations.css`, `reservations.js`, `lang/{pl,en}.php`) including 10 mock laundry rooms per DS and `available`/`full`/`maintenance` room states in `#res-matching-rooms`.
- Next conversation needs to know: Replace the mock `$initialCatalog` in `reservations.html.php` with live DB-backed `/api/rooms` and `/api/reservations` once `RES-01`–`RES-03` are implemented, and include the overflow/availability seeder in `RES-01.1`.
