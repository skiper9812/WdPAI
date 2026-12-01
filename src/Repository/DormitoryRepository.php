<?php

declare(strict_types=1);

namespace App\Repository;

use PDO;

final class DormitoryRepository extends Repository
{
    public function findAll(): array
    {
        $statement = $this->connection->prepare(
            'SELECT id, code, name, campus, address, description
             FROM dormitories
             ORDER BY code ASC',
        );
        $statement->execute();

        return $statement->fetchAll();
    }

    public function findById(int $id): ?array
    {
        $statement = $this->connection->prepare(
            'SELECT id, code, name, campus, address, description
             FROM dormitories
             WHERE id = :id',
        );
        $statement->bindValue(':id', $id, PDO::PARAM_INT);
        $statement->execute();

        $dormitory = $statement->fetch();

        return $dormitory === false ? null : $dormitory;
    }
}
