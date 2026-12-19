-- Synthetic development seed for Portal Mieszkańca Domów Studenckich PK.
-- Idempotent: safe to re-run via `php bin/migrate.php --seed`.
-- Contains fictional demo records only (no real personal data or production credentials).

INSERT INTO dormitories (code, name, campus, address, description)
VALUES
    ('DS-1', 'Rumcajs', 'Czyżyny', 'ul. Skarżyńskiego 3', 'Siłownia • Sala bilardowa • Sala telewizyjna'),
    ('DS-2', 'Leon', 'Czyżyny', 'ul. Skarżyńskiego 5', 'Siłownia • Sala bilardowa • Sala telewizyjna'),
    ('DS-3', 'Bartek', 'Czyżyny', 'ul. Skarżyńskiego 7', 'Strefa chillout • Sala gier planszowych i konsol'),
    ('DS-4', 'Balon', 'Czyżyny', 'ul. Skarżyńskiego 9', 'Nowoczesna pralnia automatyczna • Ping-pong • Sala wielofunkcyjna')
ON CONFLICT (code) DO NOTHING;

-- Demo passwords (PASSWORD_ARGON2ID):
--   student (123456)       -> student123
--   porter (portier1)      -> portier123
--   administration (adm1)  -> admin123
--   admin (root)           -> root1234
INSERT INTO users (dormitory_id, identifier, email, password_hash, full_name, room_number, role, email_verified_at)
VALUES
    (
        (SELECT id FROM dormitories WHERE code = 'DS-4'),
        '123456',
        'piotr.katniak@student.pk.edu.pl',
        '$argon2id$v=19$m=65536,t=4,p=1$UnVvYjhLVVNsTW1vbWUwNw$Y0XHHrV4LzDq1lok3VF8Ti857hpyOMoodb4JWfzOGcY',
        'Piotr Kątniak',
        '330',
        'student',
        CURRENT_TIMESTAMP
    ),
    (
        (SELECT id FROM dormitories WHERE code = 'DS-4'),
        'portier1',
        'portiernia.ds4@pk.edu.pl',
        '$argon2id$v=19$m=65536,t=4,p=1$L0tPdHFTNEYwSmJja2FoZA$Hdrsb0WariuORS67VZBcLZhh5klnCSHF0NB1C5D2QFY',
        'Marek Nowak',
        'Portiernia',
        'porter',
        CURRENT_TIMESTAMP
    ),
    (
        (SELECT id FROM dormitories WHERE code = 'DS-1'),
        'adm1',
        'administracja.osiedle@pk.edu.pl',
        '$argon2id$v=19$m=65536,t=4,p=1$NmVEWFhxSThyNlNmdXFQRQ$cPCLYu7NnwyNA2cGIdlTz/1mQrcoD3PmAFB6lOypAmE',
        'Anna Kowalska',
        'Biuro 101',
        'administration',
        CURRENT_TIMESTAMP
    ),
    (
        (SELECT id FROM dormitories WHERE code = 'DS-4'),
        'root',
        'admin.osiedle@pk.edu.pl',
        '$argon2id$v=19$m=65536,t=4,p=1$QmtObzNOcTZXWGcyT3cwWQ$Jdq44z8I8JoG/2i1FEPybN2LldAzYcv8bKrAByXq4X0',
        'Administrator Systemu',
        NULL,
        'admin',
        CURRENT_TIMESTAMP
    )
ON CONFLICT DO NOTHING;

-- Common rooms across DS-1..DS-4 (recreation/study + 10 laundry rooms per dormitory)
INSERT INTO common_rooms (
    dormitory_id,
    code,
    room_number,
    name,
    category,
    location,
    description,
    capacity,
    slot_minutes,
    availability_status,
    is_active,
    photo_path
)
VALUES
    (
        (SELECT id FROM dormitories WHERE code = 'DS-4'),
        'ds4-tabletennis',
        '0.14',
        'Sala do tenisa stołowego (Ping-Pong)',
        'tabletennis',
        'Parter (skrzydło B)',
        'Profesjonalny stół do tenisa stołowego, komplet rakietek i piłeczek dostępny na portierni.',
        8,
        120,
        'available',
        TRUE,
        '/img/room-tabletennis.jpg'
    ),
    (
        (SELECT id FROM dormitories WHERE code = 'DS-4'),
        'ds4-study',
        '1.12',
        'Sala cichej nauki',
        'study',
        'I piętro',
        'Przestrzeń do cichej nauki indywidualnej z gniazdkami zasilania i szybkim Wi-Fi.',
        12,
        120,
        'available',
        TRUE,
        '/img/room-coworking.jpg'
    ),
    (
        (SELECT id FROM dormitories WHERE code = 'DS-2'),
        'ds2-billiards',
        '008',
        'Sala bilardowa',
        'billiards',
        'Parter',
        'Dwa pełnowymiarowe stoły bilardowe, kije i komplet bil.',
        10,
        120,
        'available',
        TRUE,
        '/img/room-billiards.jpg'
    ),
    (
        (SELECT id FROM dormitories WHERE code = 'DS-3'),
        'ds3-boardgames',
        '102',
        'Sala gier planszowych',
        'boardgames',
        'I piętro',
        'Duże stoły do gier planszowych oraz biblioteczka tytułów integracyjnych.',
        12,
        120,
        'available',
        TRUE,
        '/img/room-boardgames.jpg'
    ),
    (
        (SELECT id FROM dormitories WHERE code = 'DS-1'),
        'ds1-cinema',
        '0.11',
        'Sala kinowa i TV',
        'cinema',
        'Parter',
        'Projektor 4K, nagłośnienie oraz wygodne fotele do seansów filmowych.',
        16,
        120,
        'available',
        TRUE,
        '/img/room-cinema.jpg'
    ),
    (
        (SELECT id FROM dormitories WHERE code = 'DS-1'),
        'ds1-study',
        '2.04',
        'Sala cichej nauki',
        'study',
        'II piętro',
        'Cicha przestrzeń coworkingowa z biurkami do pracy grupowej i indywidualnej.',
        14,
        120,
        'available',
        TRUE,
        '/img/room-coworking.jpg'
    ),
    (
        (SELECT id FROM dormitories WHERE code = 'DS-2'),
        'ds2-chillout',
        '1.08',
        'Strefa chillout',
        'chillout',
        'I piętro',
        'Strefa relaksu z pufami, telewizorem i konsolą.',
        10,
        120,
        'available',
        TRUE,
        '/img/room-cinema.jpg'
    )
ON CONFLICT (code) DO NOTHING;

-- 10 laundry rooms per dormitory (40 total) for card overflow, maintenance, and full-day availability testing
INSERT INTO common_rooms (
    dormitory_id,
    code,
    room_number,
    name,
    category,
    location,
    description,
    capacity,
    slot_minutes,
    availability_status,
    is_active,
    photo_path
)
SELECT
    d.id,
    lower(replace(d.code, '-', '')) || '-laundry-' || gs.n,
    '-1.' || lpad(gs.n::text, 2, '0'),
    'Pralnia automatyczna nr ' || gs.n || ' (' || d.code || ' ' || d.name || ')',
    'laundry',
    'Przyziemie',
    'Pralnia wyposażona w pralki i suszarki automatyczne na żetony lub kartę.',
    4,
    120,
    CASE
        WHEN (d.code = 'DS-4' AND gs.n = 2)
          OR (d.code = 'DS-2' AND gs.n = 3)
          OR (d.code = 'DS-3' AND gs.n = 5) THEN 'maintenance'
        ELSE 'available'
    END,
    TRUE,
    '/img/room-laundry.jpg'
FROM dormitories d
CROSS JOIN generate_series(1, 10) AS gs(n)
WHERE d.code IN ('DS-1', 'DS-2', 'DS-3', 'DS-4')
ON CONFLICT (code) DO NOTHING;

-- Category-level booking rules (campus-wide defaults)
INSERT INTO room_booking_rules (dormitory_id, room_id, category, rule_key, rule_value, description)
VALUES
    (NULL, NULL, 'laundry', 'restrict_to_resident_dormitory', 'true', 'Pralnia dostępna wyłącznie dla mieszkańców danego akademika.'),
    (NULL, NULL, 'laundry', 'max_duration_hours', '2', 'Maksymalny czas jednej rezerwacji pralni to 2 godziny.'),
    (NULL, NULL, 'laundry', 'max_daily_hours', '4', 'Maksymalny dzienny limit rezerwacji pralni to 4 godziny.'),
    (NULL, NULL, 'billiards', 'max_duration_hours', '2', 'Maksymalny czas jednej rezerwacji sali bilardowej to 2 godziny.'),
    (NULL, NULL, 'billiards', 'max_daily_hours', '4', 'Maksymalny dzienny limit rezerwacji sali bilardowej to 4 godziny.'),
    (NULL, NULL, 'tabletennis', 'max_duration_hours', '2', 'Maksymalny czas jednej rezerwacji tenisa stołowego to 2 godziny.'),
    (NULL, NULL, 'tabletennis', 'max_daily_hours', '4', 'Maksymalny dzienny limit rezerwacji tenisa stołowego to 4 godziny.'),
    (NULL, NULL, 'cinema', 'max_duration_hours', '4', 'Maksymalny czas jednej rezerwacji sali kinowej to 4 godziny.'),
    (NULL, NULL, 'cinema', 'max_daily_hours', '4', 'Maksymalny dzienny limit rezerwacji sali kinowej to 4 godziny.'),
    (NULL, NULL, 'boardgames', 'max_duration_hours', '4', 'Maksymalny czas jednej rezerwacji sali gier to 4 godziny.'),
    (NULL, NULL, 'boardgames', 'max_daily_hours', '4', 'Maksymalny dzienny limit rezerwacji sali gier to 4 godziny.'),
    (NULL, NULL, 'chillout', 'max_duration_hours', '4', 'Maksymalny czas jednej rezerwacji strefy chillout to 4 godziny.'),
    (NULL, NULL, 'chillout', 'max_daily_hours', '4', 'Maksymalny dzienny limit rezerwacji strefy chillout to 4 godziny.'),
    (NULL, NULL, 'study', 'max_duration_hours', '4', 'Maksymalny czas jednej rezerwacji sali cichej nauki to 4 godziny.'),
    (NULL, NULL, 'study', 'max_daily_hours', '6', 'Maksymalny dzienny limit rezerwacji sali cichej nauki to 6 godzin.')
ON CONFLICT DO NOTHING;

-- Sample confirmed reservations:
-- 1) Fill all 7 today's slots (08:00..22:00 Europe/Warsaw) for ds4-laundry-4 and ds1-laundry-2
--    so availability filtering can test "full for today" rooms against live DB data.
INSERT INTO reservations (room_id, user_id, starts_at, ends_at, status, key_pin, notes)
SELECT
    cr.id,
    u.id,
    ((CURRENT_TIMESTAMP AT TIME ZONE 'Europe/Warsaw')::date + make_interval(hours => slot.start_hour)) AT TIME ZONE 'Europe/Warsaw',
    ((CURRENT_TIMESTAMP AT TIME ZONE 'Europe/Warsaw')::date + make_interval(hours => slot.start_hour + 2)) AT TIME ZONE 'Europe/Warsaw',
    'confirmed',
    lpad(((cr.id * 100 + slot.start_hour) % 10000)::text, 4, '0'),
    'Rezerwacja demonstracyjna (pełne obłożenie dnia)'
FROM common_rooms cr
CROSS JOIN (VALUES (8), (10), (12), (14), (16), (18), (20)) AS slot(start_hour)
INNER JOIN users u ON u.identifier = 'portier1'
WHERE cr.code IN ('ds4-laundry-4', 'ds1-laundry-2')
  AND NOT EXISTS (
      SELECT 1
      FROM reservations existing
      WHERE existing.room_id = cr.id
        AND existing.status = 'confirmed'
        AND existing.starts_at = ((CURRENT_TIMESTAMP AT TIME ZONE 'Europe/Warsaw')::date + make_interval(hours => slot.start_hour)) AT TIME ZONE 'Europe/Warsaw'
  );

-- 2) Sample upcoming reservation for demo student (123456) in DS-4 Ping-Pong
INSERT INTO reservations (room_id, user_id, starts_at, ends_at, status, key_pin, notes)
SELECT
    cr.id,
    u.id,
    (((CURRENT_TIMESTAMP AT TIME ZONE 'Europe/Warsaw')::date + 1) + interval '16 hours') AT TIME ZONE 'Europe/Warsaw',
    (((CURRENT_TIMESTAMP AT TIME ZONE 'Europe/Warsaw')::date + 1) + interval '18 hours') AT TIME ZONE 'Europe/Warsaw',
    'confirmed',
    '4821',
    'Trening po zajęciach'
FROM common_rooms cr
INNER JOIN users u ON u.identifier = '123456'
WHERE cr.code = 'ds4-tabletennis'
  AND NOT EXISTS (
      SELECT 1
      FROM reservations existing
      WHERE existing.room_id = cr.id
        AND existing.user_id = u.id
        AND existing.status = 'confirmed'
        AND existing.starts_at = (((CURRENT_TIMESTAMP AT TIME ZONE 'Europe/Warsaw')::date + 1) + interval '16 hours') AT TIME ZONE 'Europe/Warsaw'
  );
