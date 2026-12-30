# Portal Mieszkańca Domów Studenckich PK

Skonteneryzowana aplikacja webowa (modularny monolit) dla mieszkańców oraz personelu Domów Studenckich Politechniki Krakowskiej (**DS-1 Rumcajs**, **DS-2 Leon**, **DS-3 Bartek**, **DS-4 Balon** — kampus Czyżyny), realizowana w ramach przedmiotu **WdPAI 26/27**.

Aplikacja została zbudowana w czystym, obiektowym **PHP 8.3 (OOP MVC)**, **vanilla JavaScript (ES6+)**, **własnym CSS** (bez frameworków), **Nginx** oraz **PostgreSQL 18 (PDO)** z wykorzystaniem Docker Compose.

> **Status projektu:** Aktywny rozwój (MVP w trakcie realizacji). Poniższa dokumentacja rzetelnie rozróżnia funkcjonalności **już zaimplementowane i zweryfikowane w kodzie** od elementów **planowanych** w kolejnych sekcjach (`docs/sections/`). Szczegółowa inwentaryzacja znajduje się w [`docs/project-status.md`](./docs/project-status.md).

---

## Autorzy i zakres odpowiedzialności

Projekt realizowany indywidualnie (solo developer):

| Autor | Zakres odpowiedzialności |
| --- | --- |
| **Piotr Kątniak** | Architektura systemu, infrastruktura Docker Compose (Nginx, PHP-FPM, PostgreSQL 18, CRON, Mailpit), obiektowy backend PHP 8.3 (DI, routing, RBAC, autoryzacja, rezerwacje, SMTP, migracje), projekt i warstwa frontendowa (HTML5, CSS `tokens.css`, tryb jasny/ciemny, vanilla JS / Fetch API, tłumaczenia PL/EN, WCAG), dokumentacja i testy. |

---

## Opis problemu i główne funkcje

### Problem
Życie w domach studenckich PK opiera się na rozproszonych, często papierowych kanałach: zeszytach zapisów na pralki i sale wspólne w portierni, drukowanych grafikach dyżurów sprzątania na korytarzach, tablicach ogłoszeń oraz telefonicznym lub ustnym zgłaszaniu usterek. Brakuje jednego, spójnego systemu umożliwiającego mieszkańcom rezerwację przestrzeni wspólnych online, a personelowi (portierni, administracji i administratorom) sprawne zarządzanie zasobami i kontami.

### Zaimplementowane funkcje (zweryfikowane w kodzie)
- **Uwierzytelnianie, rejestracja i bezpieczeństwo sesji (`AUTH-01`–`AUTH-05`):**
  - Logowanie po `(akademik, identyfikator, hasło)` z haszowaniem **`PASSWORD_ARGON2ID`**, przezroczystym rehaszowaniem (`password_needs_rehash()`), limitami długości i walidacją UTF-8/NUL na `/login` (`422` przed Argon2id), *timing-safe* weryfikacją fikcyjnego hasha Argon2id, blokadą czasową opartą o PostgreSQL (`RateLimiter`: `429 Too Many Requests` + `Retry-After`) oraz audytem zdarzeń bez haseł w `auth_audit_logs` (`AuditLogRepository`).
  - Rejestracja mieszkańca (`/register`) z jednorazową weryfikacją e-maila przez **Mailpit** (`/register/verify`, token SHA-256 ważny 24h, ochrona przed enumeracją kont).
  - Reset hasła (`/forgot-password`, `/reset-password`) oraz logowanie linkiem jednorazowym (*magic login* `/login/magic-link`, `/login/magic`) z inwalidacją sesji przez `users.session_version`.
  - Bezpieczne wylogowanie `POST /logout` (CSRF + bezwarunkowe unieważnienie sesji i wygaszenie ciasteczka `PHPSESSID` przed audytem + `Cache-Control: no-store, private`).
  - Blokowanie kont (`users.is_blocked`) z natychmiastowym unieważnieniem aktywnej sesji przy kolejnym żądaniu (`403 account_blocked` na `/api/*`, `303 /login` na SSR).
- **System ról i uprawnień RBAC (`Authorization` + `Caller`):**
  - 4 role w bazie danych: `student`, `porter`, `administration`, `admin`.
  - Domyślnie blokująca (*default-deny*) macierz **25 akcji × 4 role** sprawdzana wyłącznie po stronie serwera wraz z weryfikacją właściciela zasobu i przynależności do akademika.
- **Ustawienia profilu i zarządzanie własnym kontem (`PROF-01`–`PROF-02`):**
  - Podstrona `/profile-settings` rozwijana z menu awatara (`#profile-menu`) z przeglądem danych konta (tylko odczyt), zmianą hasła (`POST /profile-settings/password` z re-autoryzacją, polityką `8–128` znaków, podbiciem `session_version`, rotacją sesji/CSRF i alertem Mailpit), bezpiecznym usunięciem własnego konta (`POST /profile-settings/delete` z transakcyjną ochroną ostatniego aktywnego `admin` i obsługą `SQLSTATE 23503` -> `409`), bazodanowym limitem prób ponownej weryfikacji hasła (`RateLimiter::checkReauthAttempt()`, `429` + `Retry-After` + audyt `profile_reauth_failed`) oraz rozszerzalną sekcją preferencji.
- **Moduł rezerwacji sal wspólnych i pralni (`RES-01`–`RES-05` — SSR + Fetch API):**
  - Katalog **47 sal** across `DS-1`–`DS-4` (sale rekreacyjne/nauki + 10 pralni w każdym DS) z wyliczaniem dostępności na dany dzień (`available`, `full`, `maintenance`).
  - Konfigurowalne reguły rezerwacji (`room_booking_rules`), w tym limity czasowe oraz ograniczenie pralni do własnego akademika (`restrict_to_resident_dormitory`).
  - Asynchroniczne przeglądanie, rezerwacja (`POST /api/reservations`) i anulowanie (`DELETE /api/reservations/{id}`) przez **Fetch API** z nagłówkiem `X-CSRF-Token`, `AbortController` i stanami `aria-busy`.
  - Ochrona przed podwójną rezerwacją na poziomie transakcji (`SELECT ... FOR UPDATE`) oraz ograniczenia PostgreSQL `EXCLUDE USING gist` (`excl_reservations_no_overlap`).
  - Widok pracowniczy (`scope=dorm`) dla ról `porter`, `administration` i `admin`.
- **Dwujęzyczny interfejs (`PL` / `EN`) i tryb ciemny/jasny (`INFRA-05`, `UI-01`–`UI-04`):**
  - Centralny katalog tłumaczeń (`lang/pl.php`, `lang/en.php` — 912 kluczy w parytecie 1:1) obejmujący widoki, komunikaty walidacji, e-maile i błędy API, przełączany przez `POST /locale`.
  - Tryb ciemny i jasny oparty o `public/css/tokens.css`, `<html data-theme>`, `localStorage`, `prefers-color-scheme` oraz skrypt anty-FOUC (`theme-init.js`) ładowany przed CSS.
  - Stylowane strony błędów `403` / `404` oraz reużywalne partiale stanów (`flash`, `state-loading`, `state-empty`, `state-error`).
- **Panel administracyjny (`ADM-01`–`ADM-02`):**
  - Zarządzanie użytkownikami przez Fetch API (`/admin/users`, `/api/admin/users/*`): paginowana lista z filtrami, blokowanie kont z podbiciem `session_version`, zmiana ról i usuwanie kont (z zakresem akademika dla `administration`, ochroną przed samomoderacją / usunięciem ostatniego `admin` oraz audytem `admin_user_*` w `auth_audit_logs`).
  - Zarządzanie salami wspólnymi i regułami rezerwacji (`/admin/rooms`): przełączanie statusu dostępności (`available`/`maintenance`), edycja metadanych, bezpieczny upload/podmiana zdjęć sal (`UploadService('rooms')`), CRUD reguł `room_booking_rules` oraz transakcyjne wyłączanie i reaktywacja sal (`POST /admin/rooms/{id}/status` z obsługą `409` dla nadchodzących rezerwacji i powiadomieniami e-mail przez `MailService`).
- **Wysyłka e-mail (SMTP / Mailpit), idempotentny CRON, bezpieczny upload i współdzielone narzędzia (`INFRA-06`–`INFRA-07`):**
  - Własny klient SMTP (`MailService`) z obsługą UTF-8, współdzielony harness CRON (`CronJobRunner`, `bin/cron-reservations.php`, `cron_runs`, `pg_try_advisory_lock`), bezpieczny serwis uploadu zdjęć (`UploadService` + wolumen `uploads-data` + utwardzony allowlist `/uploads/` w Nginx), `CampusClock`, `LogSanitizer` oraz klient Fetch/DOM `public/scripts/api-client.js` (`window.PortalApi`).

### Planowane w kolejnych etapach MVP (`docs/sections/`)
- **Harmonogram, ogłoszenia, usterki i żywy Dashboard (`SCH-01`–`SCH-05`):** katalog akademików (`/dormitories`), ogłoszenia (`/announcements`), dyżury sprzątania (`cleaning_duties`), zgłoszenia usterek ze zdjęciem (`/reports`) oraz dwuetapowe zasilenie głównego widoku `main.html.php` przez `DashboardService`.
- **Powiadomienia i komunikacja personelu (`NOTIF-01`–`NOTIF-03`):** skrzynka powiadomień (`/notifications`), komunikacja zmianowa personelu (`/staff/messages`) i przypomnienia CRON o dyżurach.

### Poza zakresem MVP
Finanse i opłaty (*Finanse i Opłaty*), wnioski mieszkaniowe (*Wnioski i Formularze*), zewnętrzne SSO (Microsoft 365 PK / `login.gov.pl`) oraz WebSockety — istniejące elementy z makiety Figma pozostają nieaktywnymi placeholderami (`disabled`, `aria-disabled="true"`).

---

## Zrzuty ekranu

> **Status (`UI-06.1` — w trakcie realizacji):** Finalny zestaw **minimum 5 zrzutów mobilnych (`375px`) oraz 5 zrzutów desktopowych (`1280px+`)** z działającej aplikacji (m.in. `/login`, `/register`, `/`, `/reservations`, `/admin/users`, `/reports`, `/profile-settings` w trybie jasnym i ciemnym) zostanie dołączony w katalogu `docs/screenshots/` po zakończeniu wdrożenia pozostałych widoków domenowych i końcowego audytu WCAG (`UI-05.1`–`UI-06.1`).

---

## Architektura

Aplikacja działa jako skonteneryzowany modularny monolit z wyraźnym podziałem warstw (MVC + warstwa serwisów + DI Composition Root):

```text
Przeglądarka (HTML5 SSR + Custom CSS tokens.css + Vanilla ES6+ JS / Fetch API)
        │ HTTP (:8080 w dev / HTTPS przez Caddy w prod)
        ▼
Nginx (docker/nginx/nginx.conf — pliki statyczne, blokada /views i /uploads/*.php)
        │ FastCGI (php:9000 w sieci pg-network)
        ▼
PHP 8.3-FPM (public/index.php — Front Controller, sesja, obsługa błędów)
  ├─ src/Container.php          Composition Root (współdzielone singletony DI)
  ├─ src/Routing.php            Router (GET/POST/PATCH/DELETE/HEAD, regex, {id}, strażnik RBAC & CSRF)
  ├─ src/Auth/                  Caller + Authorization (czysta polityka default-deny 25×4)
  ├─ src/Http/                  HttpException + ErrorHandler (Dual HTTP: SSR HTML vs JSON /api/*)
  ├─ src/controllers/           Cienkie kontrolery SSR i REST /api/* (dziedziczące po AppController)
  ├─ src/Service/               Logika domenowa (AuthService, ReservationService, MailService, Translator, CRON)
  ├─ src/Model/                 Niemutowalne encje/DTO (Dormitory, User, CommonRoom, Reservation)
  └─ src/Repository/            Warstwa dostępu do danych (PDO prepared statements, brak SQL w widokach)
        │                                │
        ▼ PDO (pg-network)               ▼ SMTP :1025
PostgreSQL 18 (serwis db)          Mailpit (dev :8025) / SMTP relay (prod)
        ▲
        └──── Serwis cron (php bin/cron-reservations.php co 5 min, tabela cron_runs)
```

### Kierunek zależności i zasady projektowe
- `public/index.php` -> `Routing` -> `Controller` -> `Service` -> `Repository` -> `Database (PDO)`.
- Modele (`src/Model/`) nie korzystają z PDO ani zmiennych globalnych HTTP; widoki (`public/views/`) renderują wyłącznie escapowane dane (`htmlspecialchars(..., ENT_QUOTES, 'UTF-8')`) bez logiki biznesowej ani zapytań SQL.
- Kontrolery otrzymują wszystkie zależności przez wstrzykiwanie do konstruktora z [`src/Container.php`](src/Container.php) (brak `new Repository()` wewnątrz akcji).
- Pełna dokumentacja architektoniczna i decyzje ADR: [`docs/architecture.md`](./docs/architecture.md), [`docs/decisions.md`](./docs/decisions.md) oraz foldery sekcji w [`docs/sections/`](./docs/sections/).

---

## Diagram ERD bazy danych

Diagram odzwierciedla **aktualny, zweryfikowany schemat PostgreSQL 18** (`database/migrations/0001..0012` + widok `v_active_reservations` + wyzwalacze `set_updated_at()` + ograniczenie wykluczające `excl_reservations_no_overlap` na `btree_gist`). Rozszerzenia planowane dla `SCH`/`NOTIF` są udokumentowane w [`docs/database/schema.md`](./docs/database/schema.md).

```mermaid
erDiagram
    dormitories ||--o{ users : houses
    dormitories ||--o{ common_rooms : contains
    dormitories |o--o{ room_booking_rules : scopes
    dormitories |o--o{ auth_audit_logs : scopes
    users |o--o{ users : blocks
    users |o--o{ auth_audit_logs : subject_of
    users |o--o{ auth_audit_logs : acts_in
    common_rooms |o--o{ room_booking_rules : configures
    common_rooms ||--o{ reservations : booked_in
    users ||--o{ reservations : makes

    dormitories {
        bigserial id PK
        varchar code UK
        varchar name
        varchar campus
        varchar address
        text description
        timestamptz created_at
    }

    users {
        bigserial id PK
        bigint dormitory_id FK
        varchar identifier UK
        varchar email UK
        text password_hash
        varchar full_name
        varchar room_number
        varchar role
        boolean is_blocked
        timestamptz blocked_at
        bigint blocked_by FK
        varchar blocked_reason
        timestamptz email_verified_at
        varchar email_verification_token_hash
        timestamptz email_verification_expires_at
        varchar password_reset_token_hash
        timestamptz password_reset_expires_at
        varchar magic_login_token_hash
        timestamptz magic_login_expires_at
        integer session_version
        timestamptz created_at
        timestamptz updated_at
    }

    common_rooms {
        bigserial id PK
        bigint dormitory_id FK
        varchar code UK
        varchar room_number
        varchar name
        varchar category
        varchar location
        text description
        integer capacity
        integer slot_minutes
        varchar availability_status
        boolean is_active
        varchar photo_path
        timestamptz created_at
        timestamptz updated_at
    }

    room_booking_rules {
        bigserial id PK
        bigint dormitory_id FK
        bigint room_id FK
        varchar category
        varchar rule_key
        varchar rule_value
        varchar description
        boolean is_active
        timestamptz created_at
        timestamptz updated_at
    }

    reservations {
        bigserial id PK
        bigint room_id FK
        bigint user_id FK
        timestamptz starts_at
        timestamptz ends_at
        varchar status
        varchar key_pin
        varchar notes
        timestamptz cancelled_at
        bigint cancelled_by FK
        timestamptz reminder_sent_at
        timestamptz created_at
        timestamptz updated_at
    }

    schema_migrations {
        varchar version PK
        timestamptz applied_at
    }

    cron_runs {
        bigint id PK
        varchar job_name
        timestamptz started_at
        timestamptz finished_at
        varchar status
        int expired_count
        int reminders_sent
        varchar error_summary
    }

    auth_audit_logs {
        bigserial id PK
        bigint user_id FK
        bigint actor_user_id FK
        bigint dormitory_id FK
        varchar event_type
        varchar identifier_attempted
        varchar ip_address
        varchar user_agent
        varchar details
        timestamptz created_at
    }
```

### Kluczowe obiekty bazodanowe (Kryteria 25 i 26)
- **Polityki `ON DELETE`:** m.in. `users.dormitory_id -> RESTRICT`, `common_rooms.dormitory_id -> RESTRICT`, `reservations.room_id -> RESTRICT`, `reservations.user_id -> CASCADE`, `users.blocked_by -> SET NULL`, `reservations.cancelled_by -> SET NULL`.
- **Wyzwalacz `set_updated_at()`:** automatycznie aktualizuje `updated_at` w tabelach `users`, `common_rooms`, `room_booking_rules` i `reservations`.
- **Widok `v_active_reservations`:** złączenie `reservations`, `common_rooms`, `dormitories` i `users` dla aktywnych nadchodzących rezerwacji i przypomnień CRON.
- **Transakcje i `btree_gist`:** rezerwacja wykonuje `SELECT ... FOR UPDATE` na `common_rooms` w transakcji PDO wspartej ograniczeniem `excl_reservations_no_overlap`.

---

## Routing / endpointy

Aplikacja realizuje kontrakt **Dual HTTP** ([`docs/contracts/http-contract.md`](./docs/contracts/http-contract.md)): widoki SSR stosują wzorzec PRG (`303 See Other`) z ukrytym `csrf_token`, a endpointy `/api/*` zwracają `application/json; charset=utf-8` w kopercie `{ "data": ..., "meta"?: ... }` lub `{ "error": { "code", "message", "fields"?: ... } }` i wymagają nagłówka `X-CSRF-Token`.

### Aktywne trasy (zweryfikowane w `public/index.php`)

| Metoda | Ścieżka | Dostęp | Opis |
| --- | --- | --- | --- |
| `GET` (`HEAD`) | `/`, `/main` | Zalogowany (`dashboard.view`) | Główny widok portalu (`Cache-Control: no-store, private`) |
| `GET` (`HEAD`) | `/profile-settings` | Zalogowany (`profile.manage`, self-only) | Ustawienia konta z przeglądem profilu, formularzem zmiany hasła, sekcją preferencji i strefą niebezpieczną (`Cache-Control: no-store, private`) |
| `POST` | `/profile-settings/password` | Zalogowany (`profile.manage`, self-only) + CSRF | Zmiana hasła z re-autoryzacją, rate limitingiem (`429` + `Retry-After`), audytem (`profile_reauth_failed` / `password_changed`), podbiciem `session_version` i rotacją sesji/CSRF (`303 /profile-settings`) |
| `POST` | `/profile-settings/delete` | Zalogowany (`profile.manage`, self-only) + CSRF | Trwałe usunięcie własnego konta z re-autoryzacją, rate limitingiem (`429` + `Retry-After`), ochroną ostatniego `admin` i `SQLSTATE 23503` (`409`), audytem i zniszczeniem sesji (`303 /login`) |
| `GET` (`HEAD`) | `/reservations` | Zalogowany (`room.read`) | Panel rezerwacji sal i pralni (parametry `?dormitory=&category=&room=`) |
| `GET` (`HEAD`) | `/rooms/{id}` | Zalogowany (`room.read`) | Walidacja numerycznego `{id}` (`400`/`404`) i przekierowanie `303 /reservations?room={id}` |
| `GET` (`HEAD`) | `/api/rooms` | Zalogowany (`room.read`) | Katalog sal JSON (`?dormitory=&category=&search=&date=&availability=`) |
| `GET` (`HEAD`) | `/api/rooms/{id}` | Zalogowany (`room.read`) | Szczegóły sali, sloty `08:00–22:00` (`?date=YYYY-MM-DD`) i aktywne reguły |
| `GET` (`HEAD`) | `/api/reservations` | Zalogowany (`reservation.read`) | Lista rezerwacji JSON (`?scope=mine\|dorm&date=&room_id=&status=`) |
| `POST` | `/api/reservations` | Zalogowany (`reservation.create`) + `X-CSRF-Token` | Transakcyjne utworzenie rezerwacji (`201` / `403` / `409` / `422`) |
| `DELETE` | `/api/reservations/{id}` | Właściciel lub personel (`reservation.cancel`) + `X-CSRF-Token` | Anulowanie rezerwacji (`204` / `403` / `404` / `409`) |
| `GET` (`HEAD`) | `/admin/users` | `administration`, `admin` (`admin.users.list`) | Panel zarządzania użytkownikami (zakres własnego DS dla `administration`, cały kampus dla `admin`) |
| `GET` (`HEAD`) | `/api/admin/users` | `administration`, `admin` (`admin.users.list`) | Paginowana lista użytkowników JSON (`?q=&dormitory=&role=&status=&page=&per_page=`) |
| `PATCH` | `/api/admin/users/{id}/block` | `administration` (studenci własnego DS), `admin` (nie siebie) + `X-CSRF-Token` | Blokowanie/odblokowanie konta z podbiciem `session_version` i audytem (`200` / `403` / `404` / `409` / `422`) |
| `PATCH` | `/api/admin/users/{id}/role` | `admin` (nie siebie) + `X-CSRF-Token` | Zmiana roli użytkownika z podbiciem `session_version` i audytem (`200` / `403` / `404` / `409` / `422`) |
| `DELETE` | `/api/admin/users/{id}` | `admin` (nie siebie) + `X-CSRF-Token` | Trwałe usunięcie konta z ochroną ostatniego `admin` i FK `23503` (`204` / `403` / `404` / `409`) |
| `GET` (`HEAD`) | `/admin/rooms` | `administration`, `admin` (`room.manage`) | Panel zarządzania salami, zdjęciami i regułami rezerwacji |
| `POST` | `/admin/rooms/{id}/availability` | `administration` (własny DS), `admin` (`room.manage`) + CSRF | Zmiana dostępności sali (`available` / `maintenance`) (`303` / `403` / `404` / `422`) |
| `POST` | `/admin/rooms/{id}/metadata` | `administration` (własny DS), `admin` (`room.manage`) + CSRF | Aktualizacja nazwy, lokalizacji, opisu, pojemności i długości slotu (`303` / `403` / `404` / `422`) |
| `POST` | `/admin/rooms/{id}/photo` | `administration` (własny DS), `admin` (`room.manage`) + CSRF | Upload/podmiana zdjęcia sali przez `UploadService('rooms')` (`303` / `403` / `404` / `422`) |
| `POST` | `/admin/rooms/{id}/status` | `administration` (własny DS), `admin` (`room.manage`) + CSRF | Miękkie wyłączenie lub reaktywacja sali (`409` dla aktywnych rezerwacji bez potwierdzenia + e-mail `MailService`) |
| `POST` | `/admin/rooms/rules` | `administration` (własny DS), `admin` (`room.manage`) + CSRF | Utworzenie lub edycja reguły `room_booking_rules` (`303` / `403` / `409` / `422`) |
| `POST` | `/admin/rooms/rules/{id}/toggle` | `administration` (własny DS), `admin` (`room.manage`) + CSRF | Włączenie/wyłączenie reguły `room_booking_rules` (`303` / `403` / `404`) |
| `POST` | `/admin/rooms/rules/{id}/delete` | `administration` (własny DS), `admin` (`room.manage`) + CSRF | Usunięcie reguły `room_booking_rules` (`303` / `403` / `404`) |
| `GET`, `POST` | `/login` | Publiczny (+ inline CSRF na `POST`) | Logowanie z Argon2id, limitami długości/UTF-8 (`422`), rate limitingiem (`429` + `Retry-After`), timing-safe dummy verify i audytem (`401`/`403`/`303`) |
| `GET`, `POST` | `/register` | Publiczny (+ inline CSRF na `POST`) | Rejestracja mieszkańca + wysyłka linku weryfikacyjnego do Mailpit |
| `GET` | `/register/verify` | Publiczny | Jednorazowa aktywacja konta po tokenie `?token=...` |
| `GET`, `POST` | `/forgot-password`, `/reset-password` | Publiczny (+ inline CSRF na `POST`) | Procedura resetu hasła tokenem SHA-256 (60 min) |
| `POST`, `GET` | `/login/magic-link`, `/login/magic` | Publiczny (+ CSRF) | Jednorazowe logowanie linkiem e-mail (15 min; `GET` nigdy nie loguje) |
| `POST` | `/logout` | Zalogowany (`auth.logout`) + CSRF | Zniszczenie sesji, wygaszenie ciasteczka, `303 /login` (`GET` -> `405`) |
| `POST` | `/locale` | Publiczny + CSRF | Zmiana języka interfejsu (`pl`/`en`) i bezpieczny powrót `303` (`GET` -> `405`) |

*(Planowane trasy `/dormitories`, `/announcements`, `/duties/{id}/complete`, `/reports`, `/notifications` oraz `/staff/messages` są opisane w [`docs/contracts/http-contract.md`](./docs/contracts/http-contract.md).)*

---

## Uruchomienie przez Docker

### Wymagania
- **Docker** i **Docker Compose v2** (`docker compose`).
- Brak wymaganej lokalnej instalacji PHP, Composera ani PostgreSQL na hoście — wszystko uruchamiane jest wewnątrz kontenerów.

### Szybki start (czyste środowisko)

1. Sklonuj repozytorium i utwórz plik `.env` na podstawie szablonu:
   ```sh
   cp .env.example .env
   ```
   *(W Windows PowerShell: `Copy-Item .env.example .env`)*
2. Zbuduj i uruchom wszystkie usługi w tle:
   ```sh
   docker compose up -d --build
   ```
3. Zastosuj migracje bazodanowe i załaduj syntetyczne dane demonstracyjne:
   ```sh
   docker compose exec -T php php bin/migrate.php --seed
   ```

### Usługi i porty (środowisko lokalne)

| Usługa (`docker-compose.yaml`) | Rola | Domyślny adres / port na hoście |
| --- | --- | --- |
| `server` (`nginx:stable-alpine`) | Serwer HTTP i pliki statyczne | `http://localhost:8080` (`${APP_PORT:-8080}`) |
| `php` (`php:8.3-fpm-alpine`) | Backend PHP 8.3 + Composer | Wewnętrzny `php:9000` (`pg-network`) |
| `db` (`postgres:18-alpine`) | Baza PostgreSQL 18 (wolumen `pg-data`) | `localhost:5433` (`${POSTGRES_PORT:-5433}`) |
| `cron` (`php:8.3-fpm-alpine`) | Cykliczne zadania (`crond -f`, co 5 min) | Brak ekspozycji portu |
| `mailpit` (`axllent/mailpit`) | Lokalny serwer SMTP (`:1025`) i panel poczty | `http://localhost:8025` (`${MAILPIT_PORT:-8025}`) |
| `pgadmin-wdpai` (`dpage/pgadmin4`) | Panel administracyjny PostgreSQL (dev) | `http://localhost:5050` (`${PGADMIN_PORT:-5050}`) |

---

## Zmienne środowiskowe

Wszystkie sekrety i parametry środowiska są przekazywane przez zmienne środowiskowe (`.env` jest wykluczony w `.gitignore`). W repozytorium śledzony jest wyłącznie bezpieczny plik [`./.env.example`](./.env.example):

| Zmienna | Domyślna / przykład (`.env.example`) | Opis |
| --- | --- | --- |
| `APP_ENV` | `development` | Tryb aplikacji (`development` / `production`; w produkcji wymusza `display_errors=0` i `Secure` cookie) |
| `APP_PORT` | `8080` | Port HTTP aplikacji wystawiany przez kontener `server` |
| `POSTGRES_PORT` | `5433` | Port PostgreSQL wystawiany na hoście (wewnątrz sieci zawsze `5432`) |
| `POSTGRES_DB` | `mydatabase` | Nazwa bazy danych PostgreSQL |
| `POSTGRES_USER` | `postgres` | Użytkownik bazy danych (`Database.php` nie posiada haseł domyślnych) |
| `POSTGRES_PASSWORD` | `mypassword` | Hasło użytkownika PostgreSQL (wymień na własne w `.env`) |
| `MAILPIT_PORT` | `8025` | Port interfejsu webowego Mailpit |
| `MAIL_HOST` | `mailpit` | Host serwera SMTP (w produkcji zewnętrzny relay SMTP) |
| `MAIL_PORT` | `1025` | Port SMTP |
| `MAIL_FROM` | `noreply@osiedle.pk.local` | Adres nadawcy wiadomości e-mail |
| `MAIL_FROM_NAME` | `"Portal Mieszkanca PK"` | Wyświetlana nazwa nadawcy |
| `PGADMIN_CONTAINER_NAME` | `pg-admin` | Nazwa kontenera pgAdmin |
| `PGADMIN_PORT` | `5050` | Port panelu pgAdmin |
| `PGADMIN_DEFAULT_EMAIL` | `admin@example.com` | Login do lokalnego pgAdmin |
| `PGADMIN_DEFAULT_PASSWORD` | `change-me-pgadmin-password` | Hasło do lokalnego pgAdmin |
| `DOMAIN` | `portal.example.com` | Docelowa domena produkcyjna (dla `Caddyfile` w `INFRA-09.1`) |

---

## Import bazy i dane demonstracyjne

### Migracje i seed (zalecane podczas developmentu)
```sh
# Sprawdzenie statusu migracji (tryb read-only)
docker compose exec -T php php bin/migrate.php --status

# Wykonanie brakujących migracji + idempotentne zasilenie danymi demo
docker compose exec -T php php bin/migrate.php --seed
```

### Czysty import z pliku eksportu `database/dump.sql` (Kryterium 12)
Repozytorium zawiera aktualny, bezpieczny zrzut UTF-8 LF [`database/dump.sql`](./database/dump.sql) (`--clean --if-exists --no-owner --no-privileges`) odtwarzający schemat, wyzwalacze, widok `v_active_reservations` i fikcyjne dane demonstracyjne na pustej bazie:
```sh
docker compose exec -T db psql -v ON_ERROR_STOP=1 -U "$POSTGRES_USER" -d "$POSTGRES_DB" < database/dump.sql
```

### Syntetyczne konta demonstracyjne (`database/seed.sql`)
Wszystkie hasła w bazie są haszowane algorytmem `PASSWORD_ARGON2ID` i dotyczą wyłącznie fikcyjnych kont testowych:

| Rola | Akademik | Identyfikator | Hasło demo | E-mail testowy |
| --- | --- | --- | --- | --- |
| `student` | `DS-4 Balon` | `123456` | `student123` | `piotr.katniak@student.pk.edu.pl` |
| `porter` | `DS-4 Balon` | `portier1` | `portier123` | `portiernia.ds4@pk.edu.pl` |
| `administration` | `DS-1 Rumcajs` | `adm1` | `admin123` | `administracja.osiedle@pk.edu.pl` |
| `admin` | `DS-4 Balon` | `root` | `root1234` | `admin.osiedle@pk.edu.pl` |

---

## Testy

### Aktualne sprawdzenia weryfikacyjne (DoD)
Po każdej zmianie uruchamiane są w kontenerze Docker kontrole składni, konfiguracji i spójności:
```sh
# Walidacja konfiguracji Docker Compose
docker compose config --quiet

# Kontrola składni PHP 8.3 (przykładowo dla zmienionego pliku)
docker compose exec -T php php -l src/Routing.php

# Kontrola składni modułów JavaScript (na hoście)
node --check public/scripts/reservations.js

# Weryfikacja migracji i CRON
docker compose exec -T php php bin/migrate.php --status
docker compose exec -T php php bin/cron-reservations.php --window-hours=24
```

### Testy jednostkowe PHPUnit (Planowane — Faza 4, `INFRA-08.1` & `AUTH-06.1`)
> **Status:** Zgodnie z ADR-007 pakiet `phpunit/phpunit` (`require-dev`) oraz katalog `tests/` (testy jednostkowe macierzy RBAC `Authorization`, `AuthService`, `ReservationService`, `RateLimiter`, `ErrorHandler`, CSRF i SQLi) zostaną dodane w kroku **`INFRA-08.1`**. Docelowa komenda uruchomienia:
> ```sh
> docker compose exec -T php vendor/bin/phpunit
> ```

---

## Raport WCAG

### Zaimplementowane elementy dostępności (WCAG 2.1 AA)
- Semantyczne punkty orientacyjne HTML5 (`<header>`, `<nav>`, `<main id="main-content">`, `<footer>` poza `<main>`), poprawna hierarchia nagłówków (`h1` -> `h2` -> `h3`) i dynamiczny atrybut `<html lang="pl|en">`.
- Jawne etykiety `<label for="...">`, klasa `.sr-only` zamiast `hidden` na interaktywnych polach wyboru, atrybuty `aria-invalid`, `aria-describedby`, `aria-pressed`, `aria-busy` i bezpieczna obsługa klawiatury (`Escape` w `#profile-menu` i dialogach rezerwacji).
- Skrypt anty-FOUC (`public/scripts/theme-init.js`) ładowany przed arkuszami CSS oraz spójne tokeny kontrastu w `public/css/tokens.css` (m.in. skorygowany kontrast `--status-success-text` i etykiet rezerwacji).

### Formalny audyt końcowy (Planowane — `UI-05.1` & `UI-06.1`)
> **Status:** W kroku **`UI-05.1`** zaplanowano przekrojowe dopracowanie dostępności (link *skip-to-content*, globalne `:focus-visible` dla `a`/`input`/`select`, `prefers-reduced-motion`, zastąpienie zewnętrznego `meyer-reset` lokalnym resetem oraz podniesienie kontrastu `--text-muted` w trybie jasnym). W kroku **`UI-06.1`** zostanie przeprowadzony końcowy audyt (Lighthouse / axe / WAVE) i wklejona pełna tabela z datą, wynikiem, zrzutem ekranu oraz listą naprawionych błędów.

---

## Security Bingo

Zestawienie wszystkich 25 pól oficjalnego **Lab 12 Security Bingo (`A1–E5`)**, zsynchronizowane ze stanem kodu w [`docs/sections/auth-rbac/security.md`](./docs/sections/auth-rbac/security.md):

| Pole | Wymaganie | Status | Dowód w kodzie / plan domknięcia |
| --- | --- | --- | --- |
| **A1** | Ochrona przed SQL Injection (prepared statements) | **Zrobione** | `PDO::ATTR_EMULATE_PREPARES => false` w `src/Database.php`; wszystkie zapytania w repozytoriach używają bindowanych parametrów. |
| **B1** | Brak ujawniania istnienia konta przy logowaniu | **Zrobione** | Jednolity zlokalizowany komunikat w `SecurityController::login()`, *timing-safe* weryfikacja fikcyjnego hasha Argon2id (`m=65536,t=4,p=1`) przy braku konta oraz sprawdzanie `is_blocked` dopiero po weryfikacji hasła (`AUTH-05.1`). |
| **C1** | Walidacja formatu e-mail po stronie serwera | **Zrobione** | `FILTER_VALIDATE_EMAIL`, limit `<= 255` znaków i odrzucanie bajtu NUL w `AuthService::registerStudent()` (`AUTH-04.1`). |
| **D1** | Repozytoria zarządzane jako singleton / DI | **Zrobione** | Wspólny Composition Root w `src/Container.php` (`Container::createDefault()`); zero `new Repository()` w akcjach kontrolerów. |
| **E1** | Logowanie i rejestracja tylko przez HTTPS | **Planowane** | Wymuszenie TLS i przekierowania HTTP->HTTPS przez `Caddyfile` w `compose.production.yaml` (`INFRA-09.1`). |
| **A2** | Login/rejestracja przyjmują dane tylko na `POST`, `GET` renderuje widok | **Zrobione** | Rozdział `GET` vs `POST` w `SecurityController`; nieobsługiwane metody zwracają `405 Method Not Allowed` z nagłówkiem `Allow` (`src/Routing.php`). |
| **B2** | Token CSRF w formularzu logowania | **Zrobione** | Ukryte pole `csrf_token` w `login.html.php`, weryfikacja `hash_equals` (`403`) i rotacja tokenu po zalogowaniu. |
| **C2** | Token CSRF w formularzu rejestracji | **Zrobione** | Ukryte pole `csrf_token` w `register.html.php` i walidacja serwerowa (`403`) w `SecurityController::register()`. |
| **D2** | Limity długości danych wejściowych | **Zrobione** | Limity aktywne na `/login` (`<=64`/`<=128` + NUL/UTF-8 przed Argon2id, `AUTH-05.1`), `/register` (`2–120`, `<=255`, `3–64`, `8–128`), `/profile-settings/*` (`<=128` + NUL/UTF-8), `queryString()` (`255`), JSON body (`64 KiB` -> `413`) i uploadach zdjęć (`UploadService`: `<=5 MiB`, `<=4096×4096 px`, `INFRA-07.1`). |
| **E2** | Silne haszowanie haseł (`password_hash`) | **Zrobione** | `PASSWORD_ARGON2ID` (`AuthService::hashPassword()`), `password_verify()` oraz przezroczyste `password_needs_rehash()` we wszystkich kontach i seedach. |
| **A3** | Hasła nigdy nie trafiają do logów i błędów | **Zrobione** | `zend.exception_ignore_args = On` w `docker/php/portal.ini`, współdzielony `LogSanitizer` (redakcja DSN, `Bearer`/`Basic`, hashy Argon2/bcrypt, par JSON/cytowanych i kluczy złożonych w `ErrorHandler`, `CronJobRunner`, `AuditLogRepository`, `AuthService`), usunięty `$debugPayload`. |
| **B3** | Regeneracja ID sesji po zalogowaniu | **Zrobione** | `session_regenerate_id(true)` i rotacja `csrf_token` w `AuthService::establishSession()`. |
| **C3** | Flaga `HttpOnly` w ciasteczku sesyjnym | **Zrobione** | `'httponly' => true` w `public/index.php` oraz `session.cookie_httponly = 1`, `use_strict_mode = 1` w `docker/php/portal.ini`. |
| **D3** | Flaga `Secure` w ciasteczku sesyjnym | **Zrobione** | Dynamiczne `AppController::isHttpsRequest()` w `public/index.php` (obsługa bezpośredniego HTTPS, zaufanego proxy `X-Forwarded-Proto` i fail-closed dla `APP_ENV=production`). |
| **E3** | Atrybut `SameSite` w ciasteczku sesyjnym | **Zrobione** | `'samesite' => 'Lax'` w `public/index.php` i `docker/php/portal.ini`. |
| **A4** | Limit prób logowania / blokada czasowa | **Zrobione** | `RateLimiter` oparty o PostgreSQL `auth_audit_logs` (5 prób/konto lub user, 20 prób/IP w oknie 15 min -> `429 Too Many Requests` + `Retry-After` na `/login` oraz ponownej weryfikacji hasła w `/profile-settings/*`, `AUTH-05.1`, `PROF-02.3`). |
| **B4** | Walidacja złożoności hasła | **Zrobione** | Polityka `8–128` znaków (litera + cyfra) w `AuthService::validateNewPasswordPolicy()` dla rejestracji, resetu hasła oraz `/profile-settings/password` (`PROF-02.1`). |
| **C4** | Sprawdzanie unikalności e-mail bez zdradzania istnienia konta | **Zrobione** | Haszowanie Argon2id przed sprawdzeniem duplikatu, obsługa wyścigu `23505` i identyczny komunikat PRG `303 /register`. |
| **D4** | Escapowanie danych w widokach (ochrona XSS) | **Zrobione** | `htmlspecialchars(..., ENT_QUOTES, 'UTF-8')` w widokach PHP, zewnętrzne skrypty `defer` i bezpieczne budowanie DOM przez `textContent`/`createElement` (bez surowego `innerHTML`). |
| **E4** | Brak stack trace i surowych błędów w produkcji | **Zrobione** | `display_errors = Off`, `expose_php = Off`, centralny `ErrorHandler` + `register_shutdown_function`, ogólne odpowiedzi `500` bez ścieżek ani SQL. |
| **A5** | Sensowne kody HTTP błędów | **Zrobione** | Zaimplementowane i zweryfikowane `400`, `401`, `403`, `404`, `405`, `409`, `413`, `422`, `429` (`Retry-After`, `AUTH-05.1`), `500`. |
| **B5** | Hasło nigdy nie trafia do widoków / `echo` / `var_dump` | **Zrobione** | Brak przekazywania hasła w `$oldInput`, brak gettera dla `passwordHash`, zredagowane `User::__debugInfo()`, brak `password_hash` w sesji. |
| **C5** | Pobieranie minimalnego zestawu kolumn użytkownika | **Zrobione** | Rozdzielone `UserRepository::findForAuthentication()` (tylko logowanie) i `findAuthPrincipalById()` (bez `password_hash` dla każdego żądania). |
| **D5** | Poprawne wylogowanie (zniszczenie sesji i wygaszenie cookie) | **Zrobione** | `POST /logout` + CSRF -> bezwarunkowe `AuthService::destroySession()` przed audytem + `Cache-Control: no-store, private` + `303 /login`. |
| **E5** | Audyt nieudanych logowań bez haseł | **Zrobione** | Tabela `auth_audit_logs` (`0010`–`0012`), `AuditLogRepository` i `error_log` bez haseł/sekretów (logowanie, wylogowanie, `password_changed`, `account_self_deleted`, `profile_reauth_failed`, `AUTH-05.1`, `PROF-02.1`–`PROF-02.3`). |

---

## Zadanie CRON i wysyłka e-mail

### Wysyłka e-mail (`MailService` + Mailpit)
- [`src/Service/MailService.php`](./src/Service/MailService.php) to własny, bezframeworkowy klient SMTP oparty o gniazda PHP (`stream_socket_client`), konfigurowany przez zmienne `MAIL_*` z `.env`.
- Obsługuje kodowanie UTF-8 (`RFC 2047` w nagłówkach, `base64` w treści PL/EN, wariant tekstowy + HTML `multipart/alternative`), ochronę przed wstrzykiwaniem nagłówków oraz bezpieczne logowanie błędów bez zawieszania żądania.
- W środowisku lokalnym wszystkie wiadomości (linki weryfikacyjne rejestracji, reset hasła, magic login, przypomnienia o rezerwacjach) trafiają do **Mailpit** pod adresem `http://localhost:8025`.

### Zadanie CRON (`bin/cron-reservations.php` + serwis `cron`)
- W [`docker-compose.yaml`](./docker-compose.yaml) działa dedykowany kontener `cron`, uruchamiający co 5 minut (`*/5 * * * *`):
  ```sh
  php /app/bin/cron-reservations.php
  ```
- Klasa [`src/Service/ReservationCronService.php`](./src/Service/ReservationCronService.php) realizuje idempotentny przebieg:
  1. Pobiera sesyjną blokadę PostgreSQL `pg_try_advisory_lock` (zwalnianą w `finally`), dzięki czemu równoległe uruchomienia bezpiecznie kończą się statusem `skipped_locked`.
  2. Oznacza przeterminowane rezerwacje (`confirmed` -> `expired`).
  3. Wyszukuje nadchodzące rezerwacje (domyślnie okno `24h`, konfigurowalne przez `--window-hours=N`) dla niezablokowanych kont z `reminder_sent_at IS NULL`, blokuje pojedynczy rekord przez `FOR UPDATE SKIP LOCKED`, wysyła zlokalizowany e-mail przez `MailService` i dopiero po sukcesie zapisuje `reminder_sent_at`.
  4. Zapisuje pełne podsumowanie przebiegu (`status`, `expired_count`, `reminders_sent`, `error_summary`) w tabeli `cron_runs`.

### Ręczna weryfikacja CRON i poczty
```sh
# Ręczne uruchomienie zadania CRON (okno 24h)
docker compose exec -T php php bin/cron-reservations.php --window-hours=24

# Podgląd logów cyklicznego kontenera cron
docker compose logs --tail=50 cron
```
Ponowne natychmiastowe wywołanie komendy nie wysyła duplikatów (`reminders_sent = 0`), a dostarczone wiadomości można obejrzeć w Mailpit (`http://localhost:8025`).

---

## Deploy

> **Status (`INFRA-09.1` — planowane):** Publiczne wdrożenie produkcyjne z konfiguracją `compose.production.yaml` oraz `Caddyfile` (automatyczny HTTPS Let's Encrypt, `APP_ENV=production`, `display_errors=0`, `--no-dev`, brak wystawionego pgAdmin i Mailpit, trwałe wolumeny `pg-data` i `uploads-data`) zostanie dodane w Fazie 4 po zakończeniu testów jednostkowych (`INFRA-08.1`). Po wdrożeniu w tej sekcji pojawi się publiczny adres URL aplikacji oraz instrukcja aktualizacji serwera.
