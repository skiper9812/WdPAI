<?php

declare(strict_types=1);

namespace App\Repository;

use App\Model\User;
use PDO;
use PDOException;

final class UserRepository extends Repository
{
    /**
     * Fetch the minimal credential projection needed for login verification only.
     */
    public function findForAuthentication(int $dormitoryId, string $identifier): ?User
    {
        $statement = $this->connection->prepare(
            'SELECT
                users.id,
                users.dormitory_id,
                users.identifier,
                users.password_hash,
                users.full_name,
                users.room_number,
                users.role,
                users.is_blocked,
                users.email_verified_at,
                users.session_version,
                dormitories.code AS dormitory_code,
                dormitories.name AS dormitory_name,
                dormitories.campus AS dormitory_campus
             FROM users
             INNER JOIN dormitories ON dormitories.id = users.dormitory_id
             WHERE users.dormitory_id = :dormitory_id
               AND users.identifier = :identifier
             LIMIT 1',
        );
        $statement->bindValue(':dormitory_id', $dormitoryId, PDO::PARAM_INT);
        $statement->bindValue(':identifier', $identifier, PDO::PARAM_STR);
        $statement->execute();

        $row = $statement->fetch();

        return $row === false ? null : $this->mapUser($row, includePasswordHash: true);
    }

    /**
     * Fetch the minimal credential projection by primary key for authenticated
     * password re-verification (e.g., password change or account self-deletion).
     */
    public function findForAuthenticationById(int $id): ?User
    {
        $statement = $this->connection->prepare(
            'SELECT
                users.id,
                users.dormitory_id,
                users.identifier,
                users.email,
                users.password_hash,
                users.full_name,
                users.room_number,
                users.role,
                users.is_blocked,
                users.email_verified_at,
                users.session_version,
                dormitories.code AS dormitory_code,
                dormitories.name AS dormitory_name,
                dormitories.campus AS dormitory_campus
             FROM users
             INNER JOIN dormitories ON dormitories.id = users.dormitory_id
             WHERE users.id = :id
             LIMIT 1',
        );
        $statement->bindValue(':id', $id, PDO::PARAM_INT);
        $statement->execute();

        $row = $statement->fetch();

        return $row === false ? null : $this->mapUser($row, includePasswordHash: true);
    }

    /**
     * Fetch the minimal active session principal for per-request revalidation.
     * Strictly omits password_hash and unrelated profile/audit columns (Security Bingo C5).
     */
    public function findAuthPrincipalById(int $id): ?User
    {
        $statement = $this->connection->prepare(
            'SELECT
                users.id,
                users.dormitory_id,
                users.identifier,
                users.email,
                users.full_name,
                users.room_number,
                users.role,
                users.is_blocked,
                users.email_verified_at,
                users.session_version,
                dormitories.code AS dormitory_code,
                dormitories.name AS dormitory_name,
                dormitories.campus AS dormitory_campus
             FROM users
             INNER JOIN dormitories ON dormitories.id = users.dormitory_id
             WHERE users.id = :id
             LIMIT 1',
        );
        $statement->bindValue(':id', $id, PDO::PARAM_INT);
        $statement->execute();

        $row = $statement->fetch();

        return $row === false ? null : $this->mapUser($row, includePasswordHash: false);
    }

    /**
     * Check whether an account already exists with the given e-mail (case-insensitive)
     * or (dormitory_id, identifier) pair.
     */
    public function existsByEmailOrDormitoryIdentifier(string $email, int $dormitoryId, string $identifier): bool
    {
        $statement = $this->connection->prepare(
            'SELECT 1
             FROM users
             WHERE LOWER(email) = LOWER(:email)
                OR (dormitory_id = :dormitory_id AND identifier = :identifier)
             LIMIT 1',
        );
        $statement->bindValue(':email', $email, PDO::PARAM_STR);
        $statement->bindValue(':dormitory_id', $dormitoryId, PDO::PARAM_INT);
        $statement->bindValue(':identifier', $identifier, PDO::PARAM_STR);
        $statement->execute();

        return $statement->fetchColumn() !== false;
    }

    /**
     * Create a new unverified resident (student) account.
     * Returns null on unique-constraint race conditions (SQLSTATE 23505).
     */
    public function createStudent(
        int $dormitoryId,
        string $identifier,
        string $email,
        string $passwordHash,
        string $fullName,
        string $verificationTokenHash,
        string $verificationExpiresAt,
    ): ?User {
        $statement = $this->connection->prepare(
            'INSERT INTO users (
                dormitory_id,
                identifier,
                email,
                password_hash,
                full_name,
                role,
                email_verified_at,
                email_verification_token_hash,
                email_verification_expires_at
             ) VALUES (
                :dormitory_id,
                :identifier,
                :email,
                :password_hash,
                :full_name,
                :role,
                NULL,
                :verification_token_hash,
                :verification_expires_at
             )
             RETURNING id',
        );
        $statement->bindValue(':dormitory_id', $dormitoryId, PDO::PARAM_INT);
        $statement->bindValue(':identifier', $identifier, PDO::PARAM_STR);
        $statement->bindValue(':email', $email, PDO::PARAM_STR);
        $statement->bindValue(':password_hash', $passwordHash, PDO::PARAM_STR);
        $statement->bindValue(':full_name', $fullName, PDO::PARAM_STR);
        $statement->bindValue(':role', 'student', PDO::PARAM_STR);
        $statement->bindValue(':verification_token_hash', $verificationTokenHash, PDO::PARAM_STR);
        $statement->bindValue(':verification_expires_at', $verificationExpiresAt, PDO::PARAM_STR);

        try {
            $statement->execute();
        } catch (PDOException $exception) {
            if ($exception->getCode() === '23505') {
                return null;
            }

            throw $exception;
        }

        $createdId = $statement->fetchColumn();
        if ($createdId === false) {
            return null;
        }

        return $this->findAuthPrincipalById((int) $createdId);
    }

    /**
     * Atomically verify an account using a single-use SHA-256 verification token hash.
     */
    public function verifyEmailByTokenHash(string $tokenHash): bool
    {
        $statement = $this->connection->prepare(
            'UPDATE users
             SET email_verified_at = CURRENT_TIMESTAMP,
                 email_verification_token_hash = NULL,
                 email_verification_expires_at = NULL
             WHERE email_verification_token_hash = :token_hash
               AND email_verified_at IS NULL
               AND email_verification_expires_at > CURRENT_TIMESTAMP',
        );
        $statement->bindValue(':token_hash', $tokenHash, PDO::PARAM_STR);
        $statement->execute();

        return $statement->rowCount() > 0;
    }

    /**
     * Persist an upgraded password hash (e.g. bcrypt -> PASSWORD_ARGON2ID rehash on login).
     */
    public function updatePasswordHash(int $id, string $passwordHash): bool
    {
        $statement = $this->connection->prepare(
            'UPDATE users
             SET password_hash = :password_hash
             WHERE id = :id',
        );
        $statement->bindValue(':password_hash', $passwordHash, PDO::PARAM_STR);
        $statement->bindValue(':id', $id, PDO::PARAM_INT);
        $statement->execute();

        return $statement->rowCount() > 0;
    }

    /**
     * Update an active user's password hash, clear any pending reset/magic tokens,
     * and increment session_version so all other sessions are immediately invalidated.
     */
    public function updatePasswordAndBumpSessionVersion(int $id, string $passwordHash): ?int
    {
        $statement = $this->connection->prepare(
            'UPDATE users
             SET password_hash = :password_hash,
                 password_reset_token_hash = NULL,
                 password_reset_expires_at = NULL,
                 magic_login_token_hash = NULL,
                 magic_login_expires_at = NULL,
                 session_version = session_version + 1
             WHERE id = :id
               AND is_blocked = FALSE
               AND email_verified_at IS NOT NULL
             RETURNING session_version',
        );
        $statement->bindValue(':password_hash', $passwordHash, PDO::PARAM_STR);
        $statement->bindValue(':id', $id, PDO::PARAM_INT);
        $statement->execute();

        $version = $statement->fetchColumn();

        return $version === false ? null : (int) $version;
    }

    /**
     * Find an active, verified account by e-mail for password reset requests.
     * Strictly omits password_hash (Security Bingo C5).
     */
    public function findActiveAccountByEmail(string $email): ?User
    {
        $statement = $this->connection->prepare(
            'SELECT
                users.id,
                users.dormitory_id,
                users.identifier,
                users.email,
                users.full_name,
                users.room_number,
                users.role,
                users.is_blocked,
                users.email_verified_at,
                users.session_version,
                dormitories.code AS dormitory_code,
                dormitories.name AS dormitory_name,
                dormitories.campus AS dormitory_campus
             FROM users
             INNER JOIN dormitories ON dormitories.id = users.dormitory_id
             WHERE LOWER(users.email) = LOWER(:email)
               AND users.is_blocked = FALSE
               AND users.email_verified_at IS NOT NULL
             LIMIT 1',
        );
        $statement->bindValue(':email', $email, PDO::PARAM_STR);
        $statement->execute();

        $row = $statement->fetch();

        return $row === false ? null : $this->mapUser($row, includePasswordHash: false);
    }

    /**
     * Find an active, verified account by dormitory + identifier for magic-link login.
     * Strictly omits password_hash (Security Bingo C5).
     */
    public function findActiveAccountForMagicLogin(int $dormitoryId, string $identifier): ?User
    {
        $statement = $this->connection->prepare(
            'SELECT
                users.id,
                users.dormitory_id,
                users.identifier,
                users.email,
                users.full_name,
                users.room_number,
                users.role,
                users.is_blocked,
                users.email_verified_at,
                users.session_version,
                dormitories.code AS dormitory_code,
                dormitories.name AS dormitory_name,
                dormitories.campus AS dormitory_campus
             FROM users
             INNER JOIN dormitories ON dormitories.id = users.dormitory_id
             WHERE users.dormitory_id = :dormitory_id
               AND users.identifier = :identifier
               AND users.email IS NOT NULL
               AND users.is_blocked = FALSE
               AND users.email_verified_at IS NOT NULL
             LIMIT 1',
        );
        $statement->bindValue(':dormitory_id', $dormitoryId, PDO::PARAM_INT);
        $statement->bindValue(':identifier', $identifier, PDO::PARAM_STR);
        $statement->execute();

        $row = $statement->fetch();

        return $row === false ? null : $this->mapUser($row, includePasswordHash: false);
    }

    public function setPasswordResetToken(int $userId, string $tokenHash, string $expiresAt): bool
    {
        $statement = $this->connection->prepare(
            'UPDATE users
             SET password_reset_token_hash = :token_hash,
                 password_reset_expires_at = :expires_at
             WHERE id = :id
               AND is_blocked = FALSE
               AND email_verified_at IS NOT NULL',
        );
        $statement->bindValue(':token_hash', $tokenHash, PDO::PARAM_STR);
        $statement->bindValue(':expires_at', $expiresAt, PDO::PARAM_STR);
        $statement->bindValue(':id', $userId, PDO::PARAM_INT);
        $statement->execute();

        return $statement->rowCount() > 0;
    }

    public function hasValidPasswordResetToken(string $tokenHash): bool
    {
        $statement = $this->connection->prepare(
            'SELECT 1
             FROM users
             WHERE password_reset_token_hash = :token_hash
               AND password_reset_expires_at > CURRENT_TIMESTAMP
               AND is_blocked = FALSE
               AND email_verified_at IS NOT NULL
             LIMIT 1',
        );
        $statement->bindValue(':token_hash', $tokenHash, PDO::PARAM_STR);
        $statement->execute();

        return $statement->fetchColumn() !== false;
    }

    public function resetPasswordByTokenHash(string $tokenHash, string $passwordHash): bool
    {
        $statement = $this->connection->prepare(
            'UPDATE users
             SET password_hash = :password_hash,
                 password_reset_token_hash = NULL,
                 password_reset_expires_at = NULL,
                 magic_login_token_hash = NULL,
                 magic_login_expires_at = NULL,
                 session_version = session_version + 1
             WHERE password_reset_token_hash = :token_hash
               AND password_reset_expires_at > CURRENT_TIMESTAMP
               AND is_blocked = FALSE
               AND email_verified_at IS NOT NULL',
        );
        $statement->bindValue(':password_hash', $passwordHash, PDO::PARAM_STR);
        $statement->bindValue(':token_hash', $tokenHash, PDO::PARAM_STR);
        $statement->execute();

        return $statement->rowCount() > 0;
    }

    public function setMagicLoginToken(int $userId, string $tokenHash, string $expiresAt): bool
    {
        $statement = $this->connection->prepare(
            'UPDATE users
             SET magic_login_token_hash = :token_hash,
                 magic_login_expires_at = :expires_at
             WHERE id = :id
               AND is_blocked = FALSE
               AND email_verified_at IS NOT NULL
               AND email IS NOT NULL',
        );
        $statement->bindValue(':token_hash', $tokenHash, PDO::PARAM_STR);
        $statement->bindValue(':expires_at', $expiresAt, PDO::PARAM_STR);
        $statement->bindValue(':id', $userId, PDO::PARAM_INT);
        $statement->execute();

        return $statement->rowCount() > 0;
    }

    public function hasValidMagicLoginToken(string $tokenHash): bool
    {
        $statement = $this->connection->prepare(
            'SELECT 1
             FROM users
             WHERE magic_login_token_hash = :token_hash
               AND magic_login_expires_at > CURRENT_TIMESTAMP
               AND is_blocked = FALSE
               AND email_verified_at IS NOT NULL
             LIMIT 1',
        );
        $statement->bindValue(':token_hash', $tokenHash, PDO::PARAM_STR);
        $statement->execute();

        return $statement->fetchColumn() !== false;
    }

    /**
     * Atomically consume a single-use magic-link token and return the hash-free principal.
     */
    public function consumeMagicLoginToken(string $tokenHash): ?User
    {
        $statement = $this->connection->prepare(
            'UPDATE users
             SET magic_login_token_hash = NULL,
                 magic_login_expires_at = NULL
             WHERE magic_login_token_hash = :token_hash
               AND magic_login_expires_at > CURRENT_TIMESTAMP
               AND is_blocked = FALSE
               AND email_verified_at IS NOT NULL
             RETURNING id',
        );
        $statement->bindValue(':token_hash', $tokenHash, PDO::PARAM_STR);
        $statement->execute();

        $userId = $statement->fetchColumn();
        if ($userId === false) {
            return null;
        }

        return $this->findAuthPrincipalById((int) $userId);
    }

    /**
     * Lock and return IDs of all active, verified administrator accounts inside an open transaction.
     *
     * @return list<int>
     */
    public function lockActiveAdminIds(): array
    {
        $statement = $this->connection->prepare(
            "SELECT id
             FROM users
             WHERE role = 'admin'
               AND is_blocked = FALSE
               AND email_verified_at IS NOT NULL
             ORDER BY id ASC
             FOR UPDATE",
        );
        $statement->execute();

        $ids = [];
        foreach ($statement->fetchAll(PDO::FETCH_COLUMN) as $rawId) {
            $id = (int) $rawId;
            if ($id > 0) {
                $ids[] = $id;
            }
        }

        return $ids;
    }

    /**
     * Permanently delete a user account by primary key.
     * Dependent rows are handled via PostgreSQL ON DELETE CASCADE / SET NULL policies.
     */
    public function deleteById(int $id): bool
    {
        $statement = $this->connection->prepare(
            'DELETE FROM users
             WHERE id = :id',
        );
        $statement->bindValue(':id', $id, PDO::PARAM_INT);
        $statement->execute();

        return $statement->rowCount() > 0;
    }

    /**
     * List users for the administration panel with optional filters and pagination.
     * Strictly omits password_hash and all auth token hashes (Security Bingo C5).
     *
     * @return list<User>
     */
    public function listForAdmin(
        ?int $dormitoryId,
        ?string $role,
        ?bool $isBlocked,
        ?string $search,
        int $limit,
        int $offset,
    ): array {
        [$whereSql, $bindings] = $this->buildAdminFilterClause($dormitoryId, $role, $isBlocked, $search);

        $statement = $this->connection->prepare(
            'SELECT
                users.id,
                users.dormitory_id,
                users.identifier,
                users.email,
                users.full_name,
                users.room_number,
                users.role,
                users.is_blocked,
                users.blocked_at,
                users.blocked_by,
                users.blocked_reason,
                users.email_verified_at,
                dormitories.code AS dormitory_code,
                dormitories.name AS dormitory_name,
                dormitories.campus AS dormitory_campus
             FROM users
             INNER JOIN dormitories ON dormitories.id = users.dormitory_id'
            . $whereSql
            . ' ORDER BY users.id DESC
                LIMIT :limit OFFSET :offset',
        );

        foreach ($bindings as $placeholder => [$value, $type]) {
            $statement->bindValue($placeholder, $value, $type);
        }
        $statement->bindValue(':limit', max(1, $limit), PDO::PARAM_INT);
        $statement->bindValue(':offset', max(0, $offset), PDO::PARAM_INT);
        $statement->execute();

        $users = [];
        foreach ($statement->fetchAll() as $row) {
            $users[] = $this->mapUser($row, includePasswordHash: false);
        }

        return $users;
    }

    /**
     * Count users matching the given administration filter criteria.
     */
    public function countFilteredForAdmin(
        ?int $dormitoryId,
        ?string $role,
        ?bool $isBlocked,
        ?string $search,
    ): int {
        [$whereSql, $bindings] = $this->buildAdminFilterClause($dormitoryId, $role, $isBlocked, $search);

        $statement = $this->connection->prepare(
            'SELECT COUNT(*)::INT
             FROM users
             INNER JOIN dormitories ON dormitories.id = users.dormitory_id'
            . $whereSql,
        );

        foreach ($bindings as $placeholder => [$value, $type]) {
            $statement->bindValue($placeholder, $value, $type);
        }
        $statement->execute();

        return (int) $statement->fetchColumn();
    }

    /**
     * Return scoped summary counts (total, active, blocked) for the admin hero counters.
     *
     * @return array{total: int, active: int, blocked: int}
     */
    public function getAdminSummaryCounts(?int $dormitoryId, ?string $role): array
    {
        [$whereSql, $bindings] = $this->buildAdminFilterClause($dormitoryId, $role, null, null);

        $statement = $this->connection->prepare(
            'SELECT
                COUNT(*)::INT AS total_count,
                COUNT(*) FILTER (WHERE users.is_blocked = FALSE)::INT AS active_count,
                COUNT(*) FILTER (WHERE users.is_blocked = TRUE)::INT AS blocked_count
             FROM users
             INNER JOIN dormitories ON dormitories.id = users.dormitory_id'
            . $whereSql,
        );

        foreach ($bindings as $placeholder => [$value, $type]) {
            $statement->bindValue($placeholder, $value, $type);
        }
        $statement->execute();

        $row = $statement->fetch();
        if (!is_array($row)) {
            return ['total' => 0, 'active' => 0, 'blocked' => 0];
        }

        return [
            'total' => (int) ($row['total_count'] ?? 0),
            'active' => (int) ($row['active_count'] ?? 0),
            'blocked' => (int) ($row['blocked_count'] ?? 0),
        ];
    }

    /**
     * Fetch a single user projection for admin moderation without password_hash or token hashes.
     */
    public function findForAdminById(int $id, bool $forUpdate = false): ?User
    {
        $lockClause = $forUpdate ? ' FOR UPDATE OF users' : '';

        $statement = $this->connection->prepare(
            'SELECT
                users.id,
                users.dormitory_id,
                users.identifier,
                users.email,
                users.full_name,
                users.room_number,
                users.role,
                users.is_blocked,
                users.blocked_at,
                users.blocked_by,
                users.blocked_reason,
                users.email_verified_at,
                users.session_version,
                dormitories.code AS dormitory_code,
                dormitories.name AS dormitory_name,
                dormitories.campus AS dormitory_campus
             FROM users
             INNER JOIN dormitories ON dormitories.id = users.dormitory_id
             WHERE users.id = :id
             LIMIT 1' . $lockClause,
        );
        $statement->bindValue(':id', $id, PDO::PARAM_INT);
        $statement->execute();

        $row = $statement->fetch();

        return $row === false ? null : $this->mapUser($row, includePasswordHash: false);
    }

    /**
     * Block or unblock an account and bump session_version so active sessions revoke immediately.
     */
    public function setBlockedState(
        int $id,
        bool $isBlocked,
        ?int $blockedBy,
        ?string $blockedReason,
    ): ?User {
        if ($isBlocked) {
            $statement = $this->connection->prepare(
                'UPDATE users
                 SET is_blocked = TRUE,
                     blocked_at = CURRENT_TIMESTAMP,
                     blocked_by = :blocked_by,
                     blocked_reason = :blocked_reason,
                     session_version = session_version + 1
                 WHERE id = :id',
            );
            $statement->bindValue(
                ':blocked_by',
                $blockedBy,
                $blockedBy === null ? PDO::PARAM_NULL : PDO::PARAM_INT,
            );
            $statement->bindValue(
                ':blocked_reason',
                $blockedReason,
                $blockedReason === null ? PDO::PARAM_NULL : PDO::PARAM_STR,
            );
        } else {
            $statement = $this->connection->prepare(
                'UPDATE users
                 SET is_blocked = FALSE,
                     blocked_at = NULL,
                     blocked_by = NULL,
                     blocked_reason = NULL,
                     session_version = session_version + 1
                 WHERE id = :id',
            );
        }

        $statement->bindValue(':id', $id, PDO::PARAM_INT);
        $statement->execute();

        if ($statement->rowCount() === 0) {
            return null;
        }

        return $this->findForAdminById($id);
    }

    /**
     * Update a user's canonical role and increment session_version to force clean session revalidation.
     */
    public function updateRoleById(int $id, string $role): ?User
    {
        $statement = $this->connection->prepare(
            'UPDATE users
             SET role = :role,
                 session_version = session_version + 1
             WHERE id = :id',
        );
        $statement->bindValue(':role', $role, PDO::PARAM_STR);
        $statement->bindValue(':id', $id, PDO::PARAM_INT);
        $statement->execute();

        if ($statement->rowCount() === 0) {
            return null;
        }

        return $this->findForAdminById($id);
    }

    /**
     * @return array{0: string, 1: array<string, array{0: mixed, 1: int}>}
     */
    private function buildAdminFilterClause(
        ?int $dormitoryId,
        ?string $role,
        ?bool $isBlocked,
        ?string $search,
    ): array {
        $conditions = [];
        $bindings = [];

        if ($dormitoryId !== null && $dormitoryId > 0) {
            $conditions[] = 'users.dormitory_id = :dormitory_id';
            $bindings[':dormitory_id'] = [$dormitoryId, PDO::PARAM_INT];
        }

        if ($role !== null && $role !== '') {
            $conditions[] = 'users.role = :role';
            $bindings[':role'] = [$role, PDO::PARAM_STR];
        }

        if ($isBlocked !== null) {
            $conditions[] = 'users.is_blocked = :is_blocked';
            $bindings[':is_blocked'] = [$isBlocked, PDO::PARAM_BOOL];
        }

        if ($search !== null && trim($search) !== '') {
            $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], trim($search));
            $pattern = '%' . $escaped . '%';
            $conditions[] = "(
                users.full_name ILIKE :search_name ESCAPE '!'
                OR COALESCE(users.email, '') ILIKE :search_email ESCAPE '!'
                OR users.identifier ILIKE :search_identifier ESCAPE '!'
                OR CAST(users.id AS TEXT) ILIKE :search_id ESCAPE '!'
            )";
            $bindings[':search_name'] = [$pattern, PDO::PARAM_STR];
            $bindings[':search_email'] = [$pattern, PDO::PARAM_STR];
            $bindings[':search_identifier'] = [$pattern, PDO::PARAM_STR];
            $bindings[':search_id'] = [$pattern, PDO::PARAM_STR];
        }

        $whereSql = $conditions === [] ? '' : (' WHERE ' . implode(' AND ', $conditions));

        return [$whereSql, $bindings];
    }

    /**
     * @param array<string, mixed> $row
     */
    private function mapUser(array $row, bool $includePasswordHash): User
    {
        return new User(
            id: (int) $row['id'],
            dormitoryId: (int) $row['dormitory_id'],
            identifier: (string) $row['identifier'],
            email: isset($row['email']) && $row['email'] !== null ? (string) $row['email'] : null,
            passwordHash: $includePasswordHash ? (string) ($row['password_hash'] ?? '') : null,
            fullName: (string) $row['full_name'],
            roomNumber: $row['room_number'] !== null ? (string) $row['room_number'] : null,
            role: (string) $row['role'],
            dormitoryCode: (string) $row['dormitory_code'],
            dormitoryName: (string) $row['dormitory_name'],
            dormitoryCampus: (string) $row['dormitory_campus'],
            isBlocked: $this->toBool($row['is_blocked'] ?? false),
            blockedAt: isset($row['blocked_at']) && $row['blocked_at'] !== null ? (string) $row['blocked_at'] : null,
            blockedBy: isset($row['blocked_by']) && $row['blocked_by'] !== null ? (int) $row['blocked_by'] : null,
            blockedReason: isset($row['blocked_reason']) && $row['blocked_reason'] !== null
                ? (string) $row['blocked_reason']
                : null,
            emailVerifiedAt: isset($row['email_verified_at']) && $row['email_verified_at'] !== null
                ? (string) $row['email_verified_at']
                : null,
            sessionVersion: isset($row['session_version']) ? max(1, (int) $row['session_version']) : 1,
        );
    }

    private function toBool(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        if (is_int($value)) {
            return $value !== 0;
        }

        if (is_string($value)) {
            $normalized = strtolower(trim($value));

            return in_array($normalized, ['1', 't', 'true', 'yes', 'on'], true);
        }

        return false;
    }
}
