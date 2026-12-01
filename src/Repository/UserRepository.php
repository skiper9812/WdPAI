<?php

declare(strict_types=1);

namespace App\Repository;

use PDO;

final class UserRepository extends Repository
{
    public function findByDormitoryAndIdentifier(int $dormitoryId, string $identifier): ?array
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

        $user = $statement->fetch();

        return $user === false ? null : $user;
    }

    public function findById(int $id): ?array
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

        $user = $statement->fetch();

        return $user === false ? null : $user;
    }
}
