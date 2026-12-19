# reservations todo

Section: `reservations` (`RES`) · Archive: `history.md` *(created when completed tasks are archived)*.

## Current state
Task completed: RES-03.1 · Branch: `feat/res-01-backend-reservations` (ready to commit and merge via **Create a merge commit** into `main`) · Next step: `SCH-01` or `RES` follow-up review (`review-and-handoff`).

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

## Handoff log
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
