CREATE TABLE IF NOT EXISTS users (
    id BIGSERIAL PRIMARY KEY,
    dormitory_id BIGINT NOT NULL REFERENCES dormitories(id) ON DELETE RESTRICT,
    identifier VARCHAR(64) NOT NULL,
    email VARCHAR(255) UNIQUE,
    password_hash TEXT NOT NULL,
    full_name VARCHAR(120) NOT NULL,
    room_number VARCHAR(20),
    role VARCHAR(20) NOT NULL DEFAULT 'student'
        CHECK (role IN ('student', 'porter', 'administration', 'admin')),
    created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (dormitory_id, identifier)
);

CREATE INDEX IF NOT EXISTS idx_users_dormitory_id ON users(dormitory_id);
