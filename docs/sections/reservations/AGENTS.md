# AGENTS.md — `reservations` (`RES`)

Local rules for the common-room and laundry reservation section. Inherits all rules from root [`AGENTS.md`](../../../AGENTS.md), [`docs/contracts/http-contract.md`](../../contracts/http-contract.md), and [`docs/sections/auth-rbac/permissions.md`](../auth-rbac/permissions.md).

## Owned paths
- `database/migrations/0007_init_common_rooms.sql`, `database/migrations/0008_init_reservations.sql`
- `src/Model/CommonRoom.php`, `src/Model/Reservation.php`
- `src/Repository/CommonRoomRepository.php`, `src/Repository/ReservationRepository.php`
- `src/Service/ReservationService.php`
- `src/controllers/ReservationController.php`, `src/controllers/ApiReservationController.php`
- `public/views/reservations.html.php`, `public/css/reservations.css`, `public/scripts/reservations.js`

## Section rules
1. **Transactional conflict safety:** All booking creations and cancellations MUST run inside PDO transactions with `SELECT ... FOR UPDATE` (`CommonRoomRepository::findByIdForUpdate()` / `ReservationRepository::findByIdForUpdate()`) backed by PostgreSQL `excl_reservations_no_overlap` (`SQLSTATE 23P01` -> HTTP `409 reservation_conflict`).
2. **Default-deny RBAC:** Route and controller access checks MUST use `App\Auth\Authorization` (`ACTION_ROOM_READ`, `ACTION_RESERVATION_READ`, `ACTION_RESERVATION_CREATE`, `ACTION_RESERVATION_CANCEL`) and `X-CSRF-Token` on `POST`/`DELETE`. Never expose `reservation_id` in slot payloads to callers lacking `ACTION_RESERVATION_READ`.
3. **Configurable rules:** All booking limits (`restrict_to_resident_dormitory`, `max_duration_hours`, `max_daily_hours`, `max_weekly_bookings`, `min_advance_minutes`, `max_advance_days`) are stored in `room_booking_rules` and evaluated server-side in `ReservationService`.
4. **Fetch API & XSS:** `public/scripts/reservations.js` stays external `defer` vanilla ES6+ using `document.createElement` + `textContent` only (never `innerHTML`), with `AbortController` and `aria-busy` loading states.
5. **Room photo uploads:** Delegated to `ADM-02.1` (`/admin/rooms`) and `INFRA-07.1` (`UploadService`).
