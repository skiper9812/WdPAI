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
