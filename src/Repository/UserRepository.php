<?php

declare(strict_types=1);

namespace App\Repository;

use App\Model\User;
use PDO;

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
