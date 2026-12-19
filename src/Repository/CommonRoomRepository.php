<?php

declare(strict_types=1);

namespace App\Repository;

use App\Model\CommonRoom;
use PDO;

final class CommonRoomRepository extends Repository
{
    private const BASE_SELECT = <<<'SQL'
        SELECT
            cr.id,
            cr.dormitory_id,
            d.code AS dormitory_code,
            d.name AS dormitory_name,
            d.campus AS dormitory_campus,
            cr.code,
            cr.room_number,
            cr.name,
            cr.category,
            cr.location,
            cr.description,
            cr.capacity,
            cr.slot_minutes,
            cr.availability_status,
            cr.is_active,
            cr.photo_path
        FROM common_rooms cr
        INNER JOIN dormitories d ON d.id = cr.dormitory_id
    SQL;

    /**
     * @return list<CommonRoom>
     */
    public function findAllFiltered(
        ?string $dormitoryFilter = null,
        ?string $category = null,
        ?string $search = null,
        bool $onlyActive = true,
    ): array {
        $conditions = [];
        $params = [];

        if ($onlyActive) {
            $conditions[] = 'cr.is_active = TRUE';
        }

        if ($dormitoryFilter !== null) {
            $trimmedDorm = trim($dormitoryFilter);
            if ($trimmedDorm !== '' && strtolower($trimmedDorm) !== 'all') {
                if (ctype_digit($trimmedDorm)) {
                    $conditions[] = 'cr.dormitory_id = :dormitory_id';
                    $params[':dormitory_id'] = [(int) $trimmedDorm, PDO::PARAM_INT];
                } else {
                    $normalizedCode = strtoupper(str_replace('-', '', $trimmedDorm));
                    $conditions[] = "UPPER(REPLACE(d.code, '-', '')) = :dormitory_code";
                    $params[':dormitory_code'] = [$normalizedCode, PDO::PARAM_STR];
                }
            }
        }

        if ($category !== null) {
            $trimmedCategory = strtolower(trim($category));
            if ($trimmedCategory !== '' && $trimmedCategory !== 'all') {
                $conditions[] = 'cr.category = :category';
                $params[':category'] = [$trimmedCategory, PDO::PARAM_STR];
            }
        }

        if ($search !== null) {
            $trimmedSearch = trim($search);
            if ($trimmedSearch !== '') {
                $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $trimmedSearch);
                $conditions[] = <<<'SQL'
                    (
                        cr.name ILIKE :search ESCAPE '\'
                        OR cr.room_number ILIKE :search ESCAPE '\'
                        OR cr.location ILIKE :search ESCAPE '\'
                        OR cr.description ILIKE :search ESCAPE '\'
                        OR d.code ILIKE :search ESCAPE '\'
                        OR d.name ILIKE :search ESCAPE '\'
                    )
                SQL;
                $params[':search'] = ['%' . $escaped . '%', PDO::PARAM_STR];
            }
        }

        $sql = self::BASE_SELECT;
        if ($conditions !== []) {
            $sql .= "\nWHERE " . implode("\n  AND ", $conditions);
        }
        $sql .= "\nORDER BY d.code ASC, cr.category ASC, cr.room_number ASC, cr.id ASC";

        $statement = $this->connection->prepare($sql);
        foreach ($params as $name => [$value, $type]) {
            $statement->bindValue($name, $value, $type);
        }
        $statement->execute();

        return array_map(
            fn (array $row): CommonRoom => $this->mapRoom($row),
            $statement->fetchAll(),
        );
    }

    public function findById(int $id): ?CommonRoom
    {
        $statement = $this->connection->prepare(
            self::BASE_SELECT . "\nWHERE cr.id = :id",
        );
        $statement->bindValue(':id', $id, PDO::PARAM_INT);
        $statement->execute();

        $row = $statement->fetch();

        return $row === false ? null : $this->mapRoom($row);
    }

    /**
     * Lock the room row for update inside an active transaction to serialize
     * concurrent booking attempts for the same room.
     */
    public function findByIdForUpdate(int $id): ?CommonRoom
    {
        $statement = $this->connection->prepare(
            self::BASE_SELECT . "\nWHERE cr.id = :id\nFOR UPDATE OF cr",
        );
        $statement->bindValue(':id', $id, PDO::PARAM_INT);
        $statement->execute();

        $row = $statement->fetch();

        return $row === false ? null : $this->mapRoom($row);
    }

    public function findByCode(string $code): ?CommonRoom
    {
        $statement = $this->connection->prepare(
            self::BASE_SELECT . "\nWHERE cr.code = :code",
        );
        $statement->bindValue(':code', trim($code), PDO::PARAM_STR);
        $statement->execute();

        $row = $statement->fetch();

        return $row === false ? null : $this->mapRoom($row);
    }

    /**
     * Resolve effective active booking rules for a room, with more specific scopes
     * (room-level > dormitory+category > campus-wide category) overriding general ones.
     *
     * @return array<string, array{rule_key: string, rule_value: string, description: string}>
     */
    public function findEffectiveRulesForRoom(CommonRoom $room): array
    {
        $statement = $this->connection->prepare(
            <<<'SQL'
                SELECT
                    rule_key,
                    rule_value,
                    description
                FROM room_booking_rules
                WHERE is_active = TRUE
                  AND (
                      room_id = :room_id
                      OR (
                          room_id IS NULL
                          AND category = :category
                          AND (dormitory_id = :dormitory_id OR dormitory_id IS NULL)
                      )
                  )
                ORDER BY
                    CASE
                        WHEN room_id IS NOT NULL THEN 1
                        WHEN dormitory_id IS NOT NULL THEN 2
                        ELSE 3
                    END ASC,
                    id ASC
            SQL,
        );
        $statement->bindValue(':room_id', $room->id(), PDO::PARAM_INT);
        $statement->bindValue(':category', $room->category(), PDO::PARAM_STR);
        $statement->bindValue(':dormitory_id', $room->dormitoryId(), PDO::PARAM_INT);
        $statement->execute();

        $effective = [];
        foreach ($statement->fetchAll() as $row) {
            $key = (string) $row['rule_key'];
            if (!isset($effective[$key])) {
                $effective[$key] = [
                    'rule_key' => $key,
                    'rule_value' => (string) $row['rule_value'],
                    'description' => (string) $row['description'],
                ];
            }
        }

        return $effective;
    }

    /**
     * @param array<string, mixed> $row
     */
    private function mapRoom(array $row): CommonRoom
    {
        return new CommonRoom(
            id: (int) $row['id'],
            dormitoryId: (int) $row['dormitory_id'],
            dormitoryCode: (string) $row['dormitory_code'],
            dormitoryName: (string) $row['dormitory_name'],
            dormitoryCampus: (string) $row['dormitory_campus'],
            code: (string) $row['code'],
            roomNumber: (string) $row['room_number'],
            name: (string) $row['name'],
            category: (string) $row['category'],
            location: (string) $row['location'],
            description: (string) $row['description'],
            capacity: (int) $row['capacity'],
            slotMinutes: (int) $row['slot_minutes'],
            availabilityStatus: (string) $row['availability_status'],
            isActive: (bool) $row['is_active'],
            photoPath: $row['photo_path'] !== null ? (string) $row['photo_path'] : null,
        );
    }
}
