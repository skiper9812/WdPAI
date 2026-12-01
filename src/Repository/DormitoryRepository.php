<?php

declare(strict_types=1);

namespace App\Repository;

use App\Model\Dormitory;
use PDO;

final class DormitoryRepository extends Repository
{
    /** @return list<Dormitory> */
    public function findAll(): array
    {
        $statement = $this->connection->prepare(
            'SELECT id, code, name, campus, address, description
             FROM dormitories
             ORDER BY code ASC',
        );
        $statement->execute();

        return array_map(
            fn (array $row): Dormitory => $this->mapDormitory($row),
            $statement->fetchAll(),
        );
    }

    public function findById(int $id): ?Dormitory
    {
        $statement = $this->connection->prepare(
            'SELECT id, code, name, campus, address, description
             FROM dormitories
             WHERE id = :id',
        );
        $statement->bindValue(':id', $id, PDO::PARAM_INT);
        $statement->execute();

        $row = $statement->fetch();

        return $row === false ? null : $this->mapDormitory($row);
    }

    private function mapDormitory(array $row): Dormitory
    {
        return new Dormitory(
            id: (int) $row['id'],
            code: (string) $row['code'],
            name: (string) $row['name'],
            campus: (string) $row['campus'],
            address: (string) $row['address'],
            description: (string) $row['description'],
        );
    }
}
