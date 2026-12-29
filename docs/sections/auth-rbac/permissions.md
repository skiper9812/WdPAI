# Auth and RBAC: permission matrix

Contract for the server-side authorization module (`App\Auth\Authorization` + `App\Auth\Caller`, implemented in `AUTH-03.1`) covering all 4 verified roles in `docker/db/init/002_create_users.sql`: `student`, `porter`, `administration`, and `admin`. Each row maps to one `Authorization::ACTION_*` constant in code and one set of PHPUnit test cases (`AUTH-06.1`).

---

## 1. Core rules

- **Default deny:** Any action ID not listed in the matrix, any unauthenticated caller on a protected route, any blocked account (`caller.isBlocked === true`), or any missing ownership/scope fact is **denied** (`401` if unauthenticated, `403` if authenticated).
- **Cell values:**
  - `allow`: the role is always authorized for the action.
  - `deny`: the role is never authorized.
  - `allow-if-owner`: authorized only when the resource ownership predicate evaluates to `true`.
  - `allow-if-dorm`: authorized only when the resource belongs to `caller.dormitoryId` (or is campus-wide where explicitly noted).
- **Per-request truth:** `caller.role`, `caller.dormitoryId`, and `caller.isBlocked` are loaded from PostgreSQL on every authenticated request — never trusted from client input or stale session caches. Blocking an account or changing its role takes effect immediately.
- **Pure policy module:** `Authorization::can(Caller $caller, string $action, array $resource = []): bool` never queries PostgreSQL. The route guard / controller loads facts first and passes them in.
- **Fail closed on missing facts:** `null`, `0`, or empty strings never satisfy equality checks (`a === b` requires both values to be valid non-empty IDs).

---

## 2. Facts

### Caller facts (loaded per request)
- `caller.userId` (`int`): authenticated user's `users.id`.
- `caller.role` (`string`): one of `'student' | 'porter' | 'administration' | 'admin'`.
- `caller.dormitoryId` (`int`): user's assigned `users.dormitory_id`.
- `caller.isBlocked` (`bool`): `users.is_blocked` (any `true` fails closed immediately before policy evaluation).

### Resource facts (loaded by endpoint/guard)
Pass flat associative arrays into `Authorization::can($caller, $action, $resource)` / `$this->authorize($action, $resource)` using these exact canonical keys (strict `int > 0` IDs; non-int, `0`, negative, `null`, or typoed keys fail closed):
- `room.manage`: `['dormitoryId' => int]`
- `reservation.read`, `reservation.cancel`: `['userId' => int, 'dormitoryId' => int]` (`dormitoryId` via `common_rooms.dormitory_id`)
- `reservation.create`: `['dormitoryId' => int]` (required for `administration`)
- `duty.read`, `duty.complete`: `['assignedUserId' => int, 'dormitoryId' => int]`
- `duty.manage`: `['dormitoryId' => int]`
- `announcement.read`: `[]` (unscoped route/feed guard) or `['dormitoryId' => int|null]` (`null` = campus-wide)
- `announcement.publish`: `['dormitoryId' => int|null]` (`null` allowed for `admin` only)
- `report.create`: `[]` (unscoped route guard) or `['dormitoryId' => int]`
- `report.read`: `['reporterId' => int, 'dormitoryId' => int]`
- `report.update-status`: `['dormitoryId' => int]`
- `notification.read`: `['userId' => int]`
- `profile.manage`: `['userId' => int]`
- `staff-message.use`: `['dormitoryId' => int]`
- `admin.users.list`: `['dormitoryId' => int]` (required for `administration`)
- `admin.users.block`: `['id' => int, 'role' => string, 'dormitoryId' => int]`
- `admin.users.delete`, `admin.users.change-role`: `['id' => int]`

> **Route vs Controller usage:** Route-level `'action'` in `Routing` evaluates `Authorization::can($caller, $action, [])`. Use route-level `'action'` for unscoped actions (`dashboard.view`, `auth.logout`, `dormitory.read`, `room.read`), and pair route-level `'roles'` with controller `$this->authorize($action, $resource)` for resource-scoped `allow-if-owner` / `allow-if-dorm` / target-user actions.

---

## 3. Role × Action Permission Matrix

| Action ID | Description | `student` | `porter` | `administration` | `admin` | Ownership / scope predicate |
| --- | --- | --- | --- | --- | --- | --- |
| `auth.login` | Sign in | allow | allow | allow | allow | Public route (`GET`/`POST /login`) |
| `auth.register` | Resident self-registration | allow | allow | allow | allow | Public route; server always forces role = `student` |
| `auth.logout` | Sign out own session | allow | allow | allow | allow | Authenticated `POST /logout` + CSRF |
| `dashboard.view` | View resident/staff dashboard | allow | allow | allow | allow | Authenticated; data scoped by caller role & dormitory |
| `dormitory.read` | View OSPK dormitory directory | allow | allow | allow | allow | Authenticated |
| `room.read` | Browse common rooms & availability | allow | allow | allow | allow | Authenticated |
| `room.manage` | Create/edit/deactivate common rooms & upload room photos | deny | deny | allow-if-dorm | allow | `room.dormitoryId === caller.dormitoryId` (admin: any dorm) |
| `reservation.read` | Read reservations (own or dormitory schedule) | allow-if-owner | allow-if-dorm | allow-if-dorm | allow | `student`: `reservation.userId === caller.userId`; `porter`/`administration`: `reservation.dormitoryId === caller.dormitoryId` |
| `reservation.create` | Book a common room / laundry slot | allow | deny | allow-if-dorm | allow | `student`: any active OSPK bookable room; `administration`: own dorm (e.g., maintenance block) |
| `reservation.cancel` | Cancel an active reservation | allow-if-owner | allow-if-dorm | allow-if-dorm | allow | `student`: `reservation.userId === caller.userId`; `porter`/`administration`: `reservation.dormitoryId === caller.dormitoryId` |
| `duty.read` | View cleaning duties | allow-if-owner | allow-if-dorm | allow-if-dorm | allow | `student`: `duty.assignedUserId === caller.userId` (or own segment); staff: own dorm |
| `duty.complete` | Mark cleaning duty completed | allow-if-owner | deny | allow-if-dorm | allow | `student`: `duty.assignedUserId === caller.userId`; `administration`: own dorm |
| `duty.manage` | Assign or verify cleaning duties | deny | deny | allow-if-dorm | allow | `duty.dormitoryId === caller.dormitoryId` |
| `announcement.read` | Read announcements | allow | allow | allow | allow | Campus-wide (`dormitoryId === null`) or caller's dormitory |
| `announcement.publish` | Publish or edit announcements | deny | deny | allow-if-dorm | allow | `administration`: `announcement.dormitoryId === caller.dormitoryId`; `admin`: any dorm or campus-wide (`null`) |
| `report.create` | Submit maintenance fault report (with optional photo) | allow | allow | allow | allow | Scoped to caller's dormitory (or selected dorm for `admin`) |
| `report.read` | View maintenance reports | allow-if-owner | allow-if-dorm | allow-if-dorm | allow | `student`: `report.reporterId === caller.userId`; `porter`/`administration`: own dorm |
| `report.update-status` | Update fault report status (`in_progress`/`resolved`/`rejected`) | deny | allow-if-dorm | allow-if-dorm | allow | `report.dormitoryId === caller.dormitoryId` |
| `notification.read` | Read and mark own notifications as read | allow-if-owner | allow-if-owner | allow-if-owner | allow-if-owner | `notification.userId === caller.userId` |
| `profile.manage` | View and manage own profile settings, password, and self-deletion | allow-if-owner | allow-if-owner | allow-if-owner | allow-if-owner | `profile.userId === caller.userId` (strictly self-only) |
| `staff-message.use` | Read & send staff-to-staff operational messages | deny | allow-if-dorm | allow-if-dorm | allow | `porter`/`administration`: `message.dormitoryId === caller.dormitoryId`; `admin`: any dorm |
| `admin.users.list` | List users in admin panel (`GET /api/admin/users`) | deny | deny | allow-if-dorm | allow | `administration`: filtered strictly to `caller.dormitoryId`; `admin`: all dorms |
| `admin.users.block` | Block or unblock an account (`PATCH /api/admin/users/{id}/block`) | deny | deny | allow-if-dorm | allow | Never self (`targetUser.id !== caller.userId`); `administration`: only `targetUser.role === 'student'` AND `targetUser.dormitoryId === caller.dormitoryId`; `admin`: any non-self account |
| `admin.users.delete` | Permanently delete an account (`DELETE /api/admin/users/{id}`) | deny | deny | deny | allow | `admin` only and `targetUser.id !== caller.userId` |
| `admin.users.change-role` | Change a user's role | deny | deny | deny | allow | `admin` only and `targetUser.id !== caller.userId` |

---

## 4. Assumptions & open items

| # | Assumption | Default applied above | Status |
| --- | --- | --- | --- |
| 1 | Cross-dormitory room booking by students (e.g., DS-4 resident booking billiards in DS-2 as shown in Figma `schedule.php` / `rooms.php`) | Allowed for `student` on any active room (`reservation.create: allow`) | Default — confirm if certain rooms (e.g., laundry) should be restricted to own dormitory only |
| 2 | Scope of `administration` account moderation | Restricted to `student` accounts inside `caller.dormitoryId` (cannot block staff or other dormitories) | Open question in [`auth-rbac_todo.md`](./auth-rbac_todo.md) |
| 3 | Porter access to resident user list | Denied (`admin.users.list: deny`); porters see reservation/report names within their dormitory only | Default (least privilege) |
| 4 | Non-existent resource IDs on ownership-checked routes | Return `404` on clearly missing public/catalog items or `403` when preventing ID enumeration on private resources (documented per endpoint in `http-contract.md`) | Default |
