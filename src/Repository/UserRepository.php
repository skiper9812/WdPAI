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
                users.full_name,
                users.room_number,
                users.role,
                users.is_blocked,
                users.email_verified_at,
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
