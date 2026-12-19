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

-- Demo passwords (bcrypt; scheduled for Argon2id upgrade in AUTH-02):
--   student (123456)       -> student123
--   porter (portier1)      -> portier123
--   administration (adm1)  -> admin123
--   admin (root)           -> root1234
INSERT INTO users (dormitory_id, identifier, email, password_hash, full_name, room_number, role)
VALUES
    (
        (SELECT id FROM dormitories WHERE code = 'DS-4'),
        '123456',
        'piotr.katniak@student.pk.edu.pl',
        '$2y$10$ApmfOVVotRZHCPgedwayee9jUERHOqvsfoR2w4YVXS8zbDLBqYiLm',
        'Piotr Kątniak',
        '330',
        'student'
    ),
    (
        (SELECT id FROM dormitories WHERE code = 'DS-4'),
        'portier1',
        'portiernia.ds4@pk.edu.pl',
        '$2y$10$zrGBSQuAbCtDxssmMccSRuQ2Wo0ob802psqv5nt3GA45.Y.zIwfGG',
        'Marek Nowak',
        'Portiernia',
        'porter'
    ),
    (
        (SELECT id FROM dormitories WHERE code = 'DS-1'),
        'adm1',
        'administracja.osiedle@pk.edu.pl',
        '$2y$10$dtaeiVYaVH3GkR5qfoSXfeJ/Dga/fOJIC6MkWJ0jF8uRk8VJ8aSb6',
        'Anna Kowalska',
        'Biuro 101',
        'administration'
    ),
    (
        (SELECT id FROM dormitories WHERE code = 'DS-4'),
        'root',
        'admin.osiedle@pk.edu.pl',
        '$2y$10$iQgL.c0QRnykH90Ihyjb0.3UV5sl.7qLAGiyF9HebyHi1OM5p8HKy',
        'Administrator Systemu',
        NULL,
        'admin'
    )
ON CONFLICT DO NOTHING;
