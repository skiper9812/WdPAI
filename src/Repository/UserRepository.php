<?php

declare(strict_types=1);

namespace App\Repository;

use App\Model\User;
use PDO;

final class UserRepository extends Repository
{
    public function findByDormitoryAndIdentifier(int $dormitoryId, string $identifier): ?User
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

        return $row === false ? null : $this->mapUser($row);
    }

    public function findById(int $id): ?User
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

        return $row === false ? null : $this->mapUser($row);
    }

    private function mapUser(array $row): User
    {
        return new User(
            id: (int) $row['id'],
            dormitoryId: (int) $row['dormitory_id'],
            identifier: (string) $row['identifier'],
            email: $row['email'] !== null ? (string) $row['email'] : null,
            passwordHash: (string) $row['password_hash'],
            fullName: (string) $row['full_name'],
            roomNumber: $row['room_number'] !== null ? (string) $row['room_number'] : null,
            role: (string) $row['role'],
            dormitoryCode: (string) $row['dormitory_code'],
            dormitoryName: (string) $row['dormitory_name'],
            dormitoryCampus: (string) $row['dormitory_campus'],
        );
    }
}
