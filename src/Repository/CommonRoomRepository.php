<?php

declare(strict_types=1);

namespace App\Repository;

use App\Model\CommonRoom;
use App\Model\RoomBookingRule;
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
     * @return array{total: int, available: int, maintenance: int, inactive: int}
     */
    public function countAndSummaryForAdmin(?int $dormitoryId = null): array
    {
        $sql = <<<'SQL'
            SELECT
                COUNT(*)::INT AS total_count,
                COUNT(*) FILTER (WHERE is_active = TRUE AND availability_status = 'available')::INT AS available_count,
                COUNT(*) FILTER (WHERE is_active = TRUE AND availability_status = 'maintenance')::INT AS maintenance_count,
                COUNT(*) FILTER (WHERE is_active = FALSE)::INT AS inactive_count
            FROM common_rooms
        SQL;

        if ($dormitoryId !== null) {
            $sql .= "\nWHERE dormitory_id = :dormitory_id";
        }

        $statement = $this->connection->prepare($sql);
        if ($dormitoryId !== null) {
            $statement->bindValue(':dormitory_id', $dormitoryId, PDO::PARAM_INT);
        }
        $statement->execute();

        $row = $statement->fetch();
        if (!is_array($row)) {
            return ['total' => 0, 'available' => 0, 'maintenance' => 0, 'inactive' => 0];
        }

        return [
            'total' => (int) ($row['total_count'] ?? 0),
            'available' => (int) ($row['available_count'] ?? 0),
            'maintenance' => (int) ($row['maintenance_count'] ?? 0),
            'inactive' => (int) ($row['inactive_count'] ?? 0),
        ];
    }

    public function countFilteredForAdmin(
        ?int $dormitoryId = null,
        ?string $category = null,
        ?string $availabilityStatus = null,
        ?string $search = null,
    ): int {
        [$whereSql, $params] = $this->buildAdminWhereClause(
            $dormitoryId,
            $category,
            $availabilityStatus,
            $search,
        );

        $statement = $this->connection->prepare(
            "SELECT COUNT(*)::INT
             FROM common_rooms cr
             INNER JOIN dormitories d ON d.id = cr.dormitory_id
             {$whereSql}",
        );
        $this->bindParams($statement, $params);
        $statement->execute();

        return (int) $statement->fetchColumn();
    }

    /**
     * @return list<CommonRoom>
     */
    public function findFilteredForAdmin(
        ?int $dormitoryId = null,
        ?string $category = null,
        ?string $availabilityStatus = null,
        ?string $search = null,
        int $limit = 10,
        int $offset = 0,
    ): array {
        [$whereSql, $params] = $this->buildAdminWhereClause(
            $dormitoryId,
            $category,
            $availabilityStatus,
            $search,
        );

        $sql = self::BASE_SELECT
            . ($whereSql !== '' ? "\n{$whereSql}" : '')
            . "\nORDER BY d.code ASC, cr.is_active DESC, cr.category ASC, cr.room_number ASC, cr.id ASC"
            . "\nLIMIT :limit OFFSET :offset";

        $statement = $this->connection->prepare($sql);
        $this->bindParams($statement, $params);
        $statement->bindValue(':limit', max(1, $limit), PDO::PARAM_INT);
        $statement->bindValue(':offset', max(0, $offset), PDO::PARAM_INT);
        $statement->execute();

        return array_map(
            fn (array $row): CommonRoom => $this->mapRoom($row),
            $statement->fetchAll(),
        );
    }

    /**
     * @return list<CommonRoom>
     */
    public function findAllActiveForSelect(?int $dormitoryId = null): array
    {
        $sql = self::BASE_SELECT . "\nWHERE cr.is_active = TRUE";
        if ($dormitoryId !== null) {
            $sql .= "\n  AND cr.dormitory_id = :dormitory_id";
        }
        $sql .= "\nORDER BY d.code ASC, cr.name ASC, cr.room_number ASC, cr.id ASC";

        $statement = $this->connection->prepare($sql);
        if ($dormitoryId !== null) {
            $statement->bindValue(':dormitory_id', $dormitoryId, PDO::PARAM_INT);
        }
        $statement->execute();

        return array_map(
            fn (array $row): CommonRoom => $this->mapRoom($row),
            $statement->fetchAll(),
        );
    }

    public function updateAvailabilityStatus(int $roomId, string $availabilityStatus): ?CommonRoom
    {
        $statement = $this->connection->prepare(
            'UPDATE common_rooms
             SET availability_status = :availability_status
             WHERE id = :id',
        );
        $statement->bindValue(':availability_status', $availabilityStatus, PDO::PARAM_STR);
        $statement->bindValue(':id', $roomId, PDO::PARAM_INT);
        $statement->execute();

        return $this->findById($roomId);
    }

    public function updateIsActive(int $roomId, bool $isActive): ?CommonRoom
    {
        $statement = $this->connection->prepare(
            'UPDATE common_rooms
             SET is_active = :is_active
             WHERE id = :id',
        );
        $statement->bindValue(':is_active', $isActive, PDO::PARAM_BOOL);
        $statement->bindValue(':id', $roomId, PDO::PARAM_INT);
        $statement->execute();

        return $this->findById($roomId);
    }

    public function updateMetadata(
        int $roomId,
        string $name,
        string $location,
        string $description,
        int $capacity,
        int $slotMinutes,
    ): ?CommonRoom {
        $statement = $this->connection->prepare(
            'UPDATE common_rooms
             SET name = :name,
                 location = :location,
                 description = :description,
                 capacity = :capacity,
                 slot_minutes = :slot_minutes
             WHERE id = :id',
        );
        $statement->bindValue(':name', $name, PDO::PARAM_STR);
        $statement->bindValue(':location', $location, PDO::PARAM_STR);
        $statement->bindValue(':description', $description, PDO::PARAM_STR);
        $statement->bindValue(':capacity', $capacity, PDO::PARAM_INT);
        $statement->bindValue(':slot_minutes', $slotMinutes, PDO::PARAM_INT);
        $statement->bindValue(':id', $roomId, PDO::PARAM_INT);
        $statement->execute();

        return $this->findById($roomId);
    }

    public function updatePhotoPath(int $roomId, ?string $photoPath): ?CommonRoom
    {
        $statement = $this->connection->prepare(
            'UPDATE common_rooms
             SET photo_path = :photo_path
             WHERE id = :id',
        );
        $statement->bindValue(
            ':photo_path',
            $photoPath,
            $photoPath === null ? PDO::PARAM_NULL : PDO::PARAM_STR,
        );
        $statement->bindValue(':id', $roomId, PDO::PARAM_INT);
        $statement->execute();

        return $this->findById($roomId);
    }

    /**
     * List booking rules visible to administration/admin staff.
     * When $scopedDormitoryId is set, returns own-dormitory rules plus read-only campus defaults.
     *
     * @return list<RoomBookingRule>
     */
    public function findAllRulesForAdmin(?int $scopedDormitoryId = null): array
    {
        $sql = $this->baseRuleSelect();
        if ($scopedDormitoryId !== null) {
            $sql .= "\nWHERE COALESCE(rbr.dormitory_id, cr.dormitory_id) = :dormitory_id"
                . "\n   OR (rbr.dormitory_id IS NULL AND rbr.room_id IS NULL)";
        }

        $sql .= <<<'SQL'

            ORDER BY
                CASE
                    WHEN rbr.room_id IS NOT NULL THEN 1
                    WHEN COALESCE(rbr.dormitory_id, cr.dormitory_id) IS NOT NULL THEN 2
                    ELSE 3
                END ASC,
                d.code ASC NULLS LAST,
                rbr.category ASC NULLS LAST,
                cr.name ASC NULLS LAST,
                rbr.rule_key ASC,
                rbr.id ASC
        SQL;

        $statement = $this->connection->prepare($sql);
        if ($scopedDormitoryId !== null) {
            $statement->bindValue(':dormitory_id', $scopedDormitoryId, PDO::PARAM_INT);
        }
        $statement->execute();

        return array_map(
            fn (array $row): RoomBookingRule => $this->mapRule($row),
            $statement->fetchAll(),
        );
    }

    public function findRuleById(int $ruleId, bool $forUpdate = false): ?RoomBookingRule
    {
        $sql = $this->baseRuleSelect() . "\nWHERE rbr.id = :id";
        if ($forUpdate) {
            $sql .= "\nFOR UPDATE OF rbr";
        }

        $statement = $this->connection->prepare($sql);
        $statement->bindValue(':id', $ruleId, PDO::PARAM_INT);
        $statement->execute();

        $row = $statement->fetch();

        return $row === false ? null : $this->mapRule($row);
    }

    public function createRule(
        ?int $dormitoryId,
        ?int $roomId,
        ?string $category,
        string $ruleKey,
        string $ruleValue,
        string $description,
        bool $isActive,
    ): RoomBookingRule {
        $statement = $this->connection->prepare(
            'INSERT INTO room_booking_rules (
                dormitory_id,
                room_id,
                category,
                rule_key,
                rule_value,
                description,
                is_active
            ) VALUES (
                :dormitory_id,
                :room_id,
                :category,
                :rule_key,
                :rule_value,
                :description,
                :is_active
            )
            RETURNING id',
        );
        $statement->bindValue(':dormitory_id', $dormitoryId, $dormitoryId === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
        $statement->bindValue(':room_id', $roomId, $roomId === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
        $statement->bindValue(':category', $category, $category === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $statement->bindValue(':rule_key', $ruleKey, PDO::PARAM_STR);
        $statement->bindValue(':rule_value', $ruleValue, PDO::PARAM_STR);
        $statement->bindValue(':description', $description, PDO::PARAM_STR);
        $statement->bindValue(':is_active', $isActive, PDO::PARAM_BOOL);
        $statement->execute();

        $newId = (int) $statement->fetchColumn();

        return $this->findRuleById($newId) ?? throw new \RuntimeException('Created rule could not be reloaded.');
    }

    public function updateRule(
        int $ruleId,
        ?int $dormitoryId,
        ?int $roomId,
        ?string $category,
        string $ruleKey,
        string $ruleValue,
        string $description,
        bool $isActive,
    ): ?RoomBookingRule {
        $statement = $this->connection->prepare(
            'UPDATE room_booking_rules
             SET dormitory_id = :dormitory_id,
                 room_id = :room_id,
                 category = :category,
                 rule_key = :rule_key,
                 rule_value = :rule_value,
                 description = :description,
                 is_active = :is_active
             WHERE id = :id',
        );
        $statement->bindValue(':dormitory_id', $dormitoryId, $dormitoryId === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
        $statement->bindValue(':room_id', $roomId, $roomId === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
        $statement->bindValue(':category', $category, $category === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $statement->bindValue(':rule_key', $ruleKey, PDO::PARAM_STR);
        $statement->bindValue(':rule_value', $ruleValue, PDO::PARAM_STR);
        $statement->bindValue(':description', $description, PDO::PARAM_STR);
        $statement->bindValue(':is_active', $isActive, PDO::PARAM_BOOL);
        $statement->bindValue(':id', $ruleId, PDO::PARAM_INT);
        $statement->execute();

        return $this->findRuleById($ruleId);
    }

    public function setRuleActive(int $ruleId, bool $isActive): ?RoomBookingRule
    {
        $statement = $this->connection->prepare(
            'UPDATE room_booking_rules
             SET is_active = :is_active
             WHERE id = :id',
        );
        $statement->bindValue(':is_active', $isActive, PDO::PARAM_BOOL);
        $statement->bindValue(':id', $ruleId, PDO::PARAM_INT);
        $statement->execute();

        return $this->findRuleById($ruleId);
    }

    public function deleteRule(int $ruleId): bool
    {
        $statement = $this->connection->prepare(
            'DELETE FROM room_booking_rules WHERE id = :id',
        );
        $statement->bindValue(':id', $ruleId, PDO::PARAM_INT);
        $statement->execute();

        return $statement->rowCount() > 0;
    }

    /**
     * @return array{0: string, 1: array<string, array{0: mixed, 1: int}>}
     */
    private function buildAdminWhereClause(
        ?int $dormitoryId,
        ?string $category,
        ?string $availabilityStatus,
        ?string $search,
    ): array {
        $conditions = [];
        $params = [];

        if ($dormitoryId !== null) {
            $conditions[] = 'cr.dormitory_id = :dormitory_id';
            $params[':dormitory_id'] = [$dormitoryId, PDO::PARAM_INT];
        }

        if ($category !== null && $category !== '' && $category !== 'all') {
            $conditions[] = 'cr.category = :category';
            $params[':category'] = [strtolower($category), PDO::PARAM_STR];
        }

        if ($availabilityStatus !== null && $availabilityStatus !== '' && $availabilityStatus !== 'all') {
            $normalizedStatus = strtolower($availabilityStatus);
            if ($normalizedStatus === 'inactive') {
                $conditions[] = 'cr.is_active = FALSE';
            } else {
                $conditions[] = 'cr.is_active = TRUE';
                $conditions[] = 'cr.availability_status = :availability_status';
                $params[':availability_status'] = [$normalizedStatus, PDO::PARAM_STR];
            }
        }

        if ($search !== null && trim($search) !== '') {
            $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], trim($search));
            $conditions[] = <<<'SQL'
                (
                    cr.name ILIKE :search ESCAPE '\'
                    OR cr.code ILIKE :search ESCAPE '\'
                    OR cr.room_number ILIKE :search ESCAPE '\'
                    OR cr.location ILIKE :search ESCAPE '\'
                    OR cr.description ILIKE :search ESCAPE '\'
                    OR d.code ILIKE :search ESCAPE '\'
                    OR d.name ILIKE :search ESCAPE '\'
                )
            SQL;
            $params[':search'] = ['%' . $escaped . '%', PDO::PARAM_STR];
        }

        $whereSql = $conditions !== [] ? 'WHERE ' . implode("\n  AND ", $conditions) : '';

        return [$whereSql, $params];
    }

    /**
     * @param array<string, array{0: mixed, 1: int}> $params
     */
    private function bindParams(\PDOStatement $statement, array $params): void
    {
        foreach ($params as $name => [$value, $type]) {
            $statement->bindValue($name, $value, $type);
        }
    }

    private function baseRuleSelect(): string
    {
        return <<<'SQL'
            SELECT
                rbr.id,
                COALESCE(rbr.dormitory_id, cr.dormitory_id) AS effective_dormitory_id,
                d.code AS dormitory_code,
                d.name AS dormitory_name,
                rbr.room_id,
                cr.code AS room_code,
                cr.room_number,
                cr.name AS room_name,
                rbr.category,
                rbr.rule_key,
                rbr.rule_value,
                rbr.description,
                rbr.is_active,
                rbr.created_at,
                rbr.updated_at
            FROM room_booking_rules rbr
            LEFT JOIN common_rooms cr ON cr.id = rbr.room_id
            LEFT JOIN dormitories d ON d.id = COALESCE(rbr.dormitory_id, cr.dormitory_id)
        SQL;
    }

    /**
     * @param array<string, mixed> $row
     */
    private function mapRule(array $row): RoomBookingRule
    {
        return new RoomBookingRule(
            id: (int) $row['id'],
            dormitoryId: $row['effective_dormitory_id'] !== null ? (int) $row['effective_dormitory_id'] : null,
            dormitoryCode: $row['dormitory_code'] !== null ? (string) $row['dormitory_code'] : null,
            dormitoryName: $row['dormitory_name'] !== null ? (string) $row['dormitory_name'] : null,
            roomId: $row['room_id'] !== null ? (int) $row['room_id'] : null,
            roomCode: $row['room_code'] !== null ? (string) $row['room_code'] : null,
            roomNumber: $row['room_number'] !== null ? (string) $row['room_number'] : null,
            roomName: $row['room_name'] !== null ? (string) $row['room_name'] : null,
            category: $row['category'] !== null ? (string) $row['category'] : null,
            ruleKey: (string) $row['rule_key'],
            ruleValue: (string) $row['rule_value'],
            description: (string) $row['description'],
            isActive: (bool) $row['is_active'],
            createdAt: (string) ($row['created_at'] ?? ''),
            updatedAt: (string) ($row['updated_at'] ?? ''),
        );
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
