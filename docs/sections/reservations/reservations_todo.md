# reservations todo

Section: `reservations` (`RES`) · Archive: `history.md` *(created when completed tasks are archived)*.

## Current state
Task completed: none (UI mock-up ready via `UI-04`) · Branch: `feat/res-01-backend-reservations` (create branch from `main` before starting) · Next step: `RES-01.1` (database migrations for `common_rooms` and `reservations` + rich overflow/availability test seeder).

## Steps

### RES-01 Database schema, migrations & test seeder
- [ ] RES-01.1 Create PostgreSQL 18 migrations for `common_rooms` (including `availability_status` / maintenance state, `capacity`, `category`, `dormitory_id`), `room_booking_rules` (supporting simple numeric limits such as `max_duration_hours <= X`, `max_daily_hours <= Y` as well as policy rules such as `restrict_to_resident_dormitory` — e.g. blocking laundry bookings from other dorms), and `reservations` (with exclusion/conflict constraints and `status`), plus a realistic sample seeder (`database/seed.sql` or dedicated dev seeder) that populates multiple rooms per dormitory (including 10+ laundry rooms per DS, fully-booked-for-today rooms, out-of-service/maintenance rooms, and sample booking rules) so card overflow, availability filtering, rule enforcement, and disabled room states can be tested end-to-end
  - Files: `database/migrations/000X_init_common_rooms.sql`, `database/migrations/000X_init_reservations.sql`, `database/seed.sql`, `database/dump.sql`, `docs/database/schema.md`
  - Done when: `bin/migrate.php --seed` runs idempotently and populates rooms with mixed availability (`available`, `full`, `maintenance`), booking rules, and 10+ rooms per dorm for overflow verification
  - Depends on: `INFRA-04.1`

### RES-02 Domain models, repositories & transactional booking service
- [ ] RES-02.1 Implement `CommonRoom`, `Reservation`, `CommonRoomRepository`, `ReservationRepository`, and `ReservationService` (evaluating configurable `room_booking_rules` — max duration/daily limits and cross-dormitory restrictions like own-dorm-only laundry — plus per-slot availability filtering and `SELECT ... FOR UPDATE` conflict transactions returning `409` / `422`)
  - Files: `src/Model/CommonRoom.php`, `src/Model/Reservation.php`, `src/Repository/CommonRoomRepository.php`, `src/Repository/ReservationRepository.php`, `src/Service/ReservationService.php`, `src/Container.php`
  - Done when: room queries compute live per-day availability (`available`, `full`, `maintenance`), booking creation enforces all active room/category rules, and concurrent bookings are transactionally safe against double-booking
  - Depends on: RES-01.1

### RES-03 REST `/api/rooms` & `/api/reservations` + live `reservations.js` wiring
- [ ] RES-03.1 Implement `/api/rooms`, `/api/reservations` (`GET`/`POST`), and `/api/reservations/{id}` (`DELETE`) with `X-CSRF-Token`, default-deny RBAC (`Authorization::ACTION_RESERVATION_*`), and wire `public/scripts/reservations.js` to live Fetch API endpoints
  - Files: `src/controllers/ReservationController.php`, `src/controllers/ApiReservationController.php`, `public/index.php`, `public/views/reservations.html.php`, `public/scripts/reservations.js`, `docs/contracts/http-contract.md`
  - Done when: `/reservations` loads live DB rooms & availability, books and cancels slots via Fetch API without page reload, and passes `401`/`403`/`409`/`422` checks
  - Depends on: RES-02.1

## Handoff log
### 2026-12-19 · UI-04 (reservations mock-up)
- Done: Built interactive `/reservations` UI mock-up (`ReservationController`, `reservations.html.php`, `reservations.css`, `reservations.js`, `lang/{pl,en}.php`) including 10 mock laundry rooms per DS and `available`/`full`/`maintenance` room states in `#res-matching-rooms`.
- Next conversation needs to know: Replace the mock `$initialCatalog` in `reservations.html.php` with live DB-backed `/api/rooms` and `/api/reservations` once `RES-01`–`RES-03` are implemented, and include the overflow/availability seeder in `RES-01.1`.
