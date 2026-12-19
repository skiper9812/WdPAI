# Reservations Architecture (`RES`)

## Overview
Implements WdPAI Criteria 4, 8, 15, 22, 23, 25, 26, and 30 for common-room and laundry bookings across `DS-1 Rumcajs`, `DS-2 Leon`, `DS-3 Bartek`, and `DS-4 Balon`.

## Layering & Components
- **Models (`src/Model/`):** `CommonRoom` (immutable entity with `computedAvailability`, `freeSlotsCount`, `totalSlotsCount`) and `Reservation` (immutable entity with `status`, `keyPin`, `roomCode`, `userFullName`).
- **Repositories (`src/Repository/`):**
  - `CommonRoomRepository`: `findAllFiltered()`, `findById()`, `findByIdForUpdate()`, `findByCode()`, `findEffectiveRulesForRoom()` (precedence: room-specific > dormitory+category > campus-wide category).
  - `ReservationRepository`: `findById()`, `findByIdForUpdate()`, `findFiltered()`, `findConfirmedForRoomsInRange()`, `hasOverlappingConfirmedBooking()`, `sumUserConfirmedMinutesInRange()`, `countUserConfirmedBookingsInRange()`, `create()`, `cancel()`.
- **Service (`src/Service/ReservationService.php`):**
  - Campus timezone `Europe/Warsaw` (`08:00`–`22:00`), computing per-day slots (`available`, `booked`, `past`, `maintenance`) consistent with `createReservation()` (`$cursor < $now` -> `past`).
  - Evaluates `room_booking_rules` and enforces `Authorization::can()` for `ACTION_RESERVATION_READ`, `ACTION_RESERVATION_CREATE`, and `ACTION_RESERVATION_CANCEL`.
  - Uses `SELECT ... FOR UPDATE` + PostgreSQL `btree_gist` exclusion constraint `excl_reservations_no_overlap` to prevent double-booking races.
- **Controllers (`src/controllers/`):**
  - `ReservationController`: SSR `/reservations` (supporting `?dormitory=`, `?category=`, `?room=`, loading real `DormitoryRepository` list, `initialRoomDetails`, `myReservations`, and staff `dormReservations`) and `/rooms/{id}` (`303 /reservations?room={id}` or `404`).
  - `ApiReservationController`: REST JSON `/api/rooms`, `/api/rooms/{id}`, `/api/reservations` (`GET`/`POST`), and `/api/reservations/{id}` (`DELETE`).
- **Frontend:** `public/views/reservations.html.php` + `public/css/reservations.css` + `public/scripts/reservations.js` (Fetch API with `X-CSRF-Token`, `AbortController`, `aria-busy` loading states, dynamic live spotlight, and role-aware `mine`/`dorm` scope tabs).

## Database Objects
- `common_rooms` (`0007_init_common_rooms.sql`): room catalog with `availability_status` (`available`/`maintenance`), `slot_minutes`, `capacity`, `photo_path`.
- `room_booking_rules` (`0007_init_common_rooms.sql`): configurable per-room or per-category limits and dormitory restrictions.
- `reservations` & `v_active_reservations` (`0008_init_reservations.sql`): bookings with `excl_reservations_no_overlap` (`EXCLUDE USING gist`) and `reminder_sent_at` for `INFRA-06.2` CRON.
