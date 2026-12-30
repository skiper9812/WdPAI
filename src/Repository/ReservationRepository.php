<?php

declare(strict_types=1);

namespace App\Repository;

use App\Model\Reservation;
use PDO;

final class ReservationRepository extends Repository
{
    private const BASE_SELECT = <<<'SQL'
        SELECT
            r.id,
            r.room_id,
            r.user_id,
            r.starts_at,
            r.ends_at,
            r.status,
            r.key_pin,
            r.notes,
            r.cancelled_at,
            r.cancelled_by,
            r.reminder_sent_at,
            r.created_at,
            r.updated_at,
            cr.code AS room_code,
            cr.room_number,
            cr.name AS room_name,
            cr.category AS room_category,
            cr.dormitory_id,
            d.code AS dormitory_code,
            d.name AS dormitory_name,
            u.identifier AS user_identifier,
            u.full_name AS user_full_name,
            u.room_number AS user_room_number
        FROM reservations r
        INNER JOIN common_rooms cr ON cr.id = r.room_id
        INNER JOIN dormitories d ON d.id = cr.dormitory_id
        INNER JOIN users u ON u.id = r.user_id
    SQL;

    public function findById(int $id): ?Reservation
    {
        $statement = $this->connection->prepare(
            self::BASE_SELECT . "\nWHERE r.id = :id",
        );
        $statement->bindValue(':id', $id, PDO::PARAM_INT);
        $statement->execute();

        $row = $statement->fetch();

        return $row === false ? null : $this->mapReservation($row);
    }

    /**
     * Lock a reservation row for update inside an active transaction.
     */
    public function findByIdForUpdate(int $id): ?Reservation
    {
        $statement = $this->connection->prepare(
            self::BASE_SELECT . "\nWHERE r.id = :id\nFOR UPDATE OF r",
        );
        $statement->bindValue(':id', $id, PDO::PARAM_INT);
        $statement->execute();

        $row = $statement->fetch();

        return $row === false ? null : $this->mapReservation($row);
    }

    /**
     * @return list<Reservation>
     */
    public function findFiltered(
        ?int $userId = null,
        ?int $dormitoryId = null,
        ?int $roomId = null,
        ?string $rangeStartIso = null,
        ?string $rangeEndIso = null,
        ?string $status = null,
    ): array {
        $conditions = [];
        $params = [];

        if ($userId !== null) {
            $conditions[] = 'r.user_id = :user_id';
            $params[':user_id'] = [$userId, PDO::PARAM_INT];
        }

        if ($dormitoryId !== null) {
            $conditions[] = 'cr.dormitory_id = :dormitory_id';
            $params[':dormitory_id'] = [$dormitoryId, PDO::PARAM_INT];
        }

        if ($roomId !== null) {
            $conditions[] = 'r.room_id = :room_id';
            $params[':room_id'] = [$roomId, PDO::PARAM_INT];
        }

        if ($rangeStartIso !== null && $rangeEndIso !== null) {
            $conditions[] = 'r.starts_at < :range_end AND r.ends_at > :range_start';
            $params[':range_start'] = [$rangeStartIso, PDO::PARAM_STR];
            $params[':range_end'] = [$rangeEndIso, PDO::PARAM_STR];
        }

        if ($status !== null && $status !== '') {
            $conditions[] = 'r.status = :status';
            $params[':status'] = [$status, PDO::PARAM_STR];
        }

        $sql = self::BASE_SELECT;
        if ($conditions !== []) {
            $sql .= "\nWHERE " . implode("\n  AND ", $conditions);
        }
        $sql .= "\nORDER BY r.starts_at ASC, r.id ASC";

        $statement = $this->connection->prepare($sql);
        foreach ($params as $name => [$value, $type]) {
            $statement->bindValue($name, $value, $type);
        }
        $statement->execute();

        return array_map(
            fn (array $row): Reservation => $this->mapReservation($row),
            $statement->fetchAll(),
        );
    }

    /**
     * Batch-load confirmed reservations for multiple rooms in a time window.
     *
     * @param list<int> $roomIds
     * @return array<int, list<Reservation>>
     */
    public function findConfirmedForRoomsInRange(
        array $roomIds,
        string $rangeStartIso,
        string $rangeEndIso,
    ): array {
        if ($roomIds === []) {
            return [];
        }

        $placeholders = [];
        foreach ($roomIds as $index => $roomId) {
            $placeholders[] = ':room_' . $index;
        }

        $sql = self::BASE_SELECT
            . "\nWHERE r.status = :status"
            . "\n  AND r.room_id IN (" . implode(', ', $placeholders) . ')'
            . "\n  AND r.starts_at < :range_end"
            . "\n  AND r.ends_at > :range_start"
            . "\nORDER BY r.starts_at ASC, r.id ASC";

        $statement = $this->connection->prepare($sql);
        $statement->bindValue(':status', Reservation::STATUS_CONFIRMED, PDO::PARAM_STR);
        $statement->bindValue(':range_start', $rangeStartIso, PDO::PARAM_STR);
        $statement->bindValue(':range_end', $rangeEndIso, PDO::PARAM_STR);
        foreach ($roomIds as $index => $roomId) {
            $statement->bindValue(':room_' . $index, $roomId, PDO::PARAM_INT);
        }
        $statement->execute();

        $grouped = [];
        foreach ($statement->fetchAll() as $row) {
            $reservation = $this->mapReservation($row);
            $grouped[$reservation->roomId()][] = $reservation;
        }

        return $grouped;
    }

    public function hasOverlappingConfirmedBooking(
        int $roomId,
        string $startsAtIso,
        string $endsAtIso,
    ): bool {
        $statement = $this->connection->prepare(
            <<<'SQL'
                SELECT 1
                FROM reservations
                WHERE room_id = :room_id
                  AND status = :status
                  AND tstzrange(starts_at, ends_at, '[)') && tstzrange(:starts_at, :ends_at, '[)')
                LIMIT 1
            SQL,
        );
        $statement->bindValue(':room_id', $roomId, PDO::PARAM_INT);
        $statement->bindValue(':status', Reservation::STATUS_CONFIRMED, PDO::PARAM_STR);
        $statement->bindValue(':starts_at', $startsAtIso, PDO::PARAM_STR);
        $statement->bindValue(':ends_at', $endsAtIso, PDO::PARAM_STR);
        $statement->execute();

        return $statement->fetchColumn() !== false;
    }

    public function sumUserConfirmedMinutesInRange(
        int $userId,
        string $rangeStartIso,
        string $rangeEndIso,
        ?string $category = null,
    ): int {
        $sql = <<<'SQL'
            SELECT COALESCE(
                SUM(
                    EXTRACT(
                        EPOCH FROM (
                            LEAST(r.ends_at, :range_end::timestamptz)
                            - GREATEST(r.starts_at, :range_start::timestamptz)
                        )
                    ) / 60
                ),
                0
            )::int AS total_minutes
            FROM reservations r
            INNER JOIN common_rooms cr ON cr.id = r.room_id
            WHERE r.user_id = :user_id
              AND r.status = :status
              AND r.starts_at < :range_end::timestamptz
              AND r.ends_at > :range_start::timestamptz
        SQL;

        if ($category !== null) {
            $sql .= "\n  AND cr.category = :category";
        }

        $statement = $this->connection->prepare($sql);
        $statement->bindValue(':user_id', $userId, PDO::PARAM_INT);
        $statement->bindValue(':status', Reservation::STATUS_CONFIRMED, PDO::PARAM_STR);
        $statement->bindValue(':range_start', $rangeStartIso, PDO::PARAM_STR);
        $statement->bindValue(':range_end', $rangeEndIso, PDO::PARAM_STR);
        if ($category !== null) {
            $statement->bindValue(':category', $category, PDO::PARAM_STR);
        }
        $statement->execute();

        return (int) $statement->fetchColumn();
    }

    public function countUserConfirmedBookingsInRange(
        int $userId,
        string $rangeStartIso,
        string $rangeEndIso,
        ?string $category = null,
    ): int {
        $sql = <<<'SQL'
            SELECT COUNT(*)::int
            FROM reservations r
            INNER JOIN common_rooms cr ON cr.id = r.room_id
            WHERE r.user_id = :user_id
              AND r.status = :status
              AND r.starts_at >= :range_start::timestamptz
              AND r.starts_at < :range_end::timestamptz
        SQL;

        if ($category !== null) {
            $sql .= "\n  AND cr.category = :category";
        }

        $statement = $this->connection->prepare($sql);
        $statement->bindValue(':user_id', $userId, PDO::PARAM_INT);
        $statement->bindValue(':status', Reservation::STATUS_CONFIRMED, PDO::PARAM_STR);
        $statement->bindValue(':range_start', $rangeStartIso, PDO::PARAM_STR);
        $statement->bindValue(':range_end', $rangeEndIso, PDO::PARAM_STR);
        if ($category !== null) {
            $statement->bindValue(':category', $category, PDO::PARAM_STR);
        }
        $statement->execute();

        return (int) $statement->fetchColumn();
    }

    public function create(
        int $roomId,
        int $userId,
        string $startsAtIso,
        string $endsAtIso,
        string $keyPin,
        string $notes = '',
    ): Reservation {
        $statement = $this->connection->prepare(
            <<<'SQL'
                INSERT INTO reservations (room_id, user_id, starts_at, ends_at, status, key_pin, notes)
                VALUES (:room_id, :user_id, :starts_at, :ends_at, :status, :key_pin, :notes)
                RETURNING id
            SQL,
        );
        $statement->bindValue(':room_id', $roomId, PDO::PARAM_INT);
        $statement->bindValue(':user_id', $userId, PDO::PARAM_INT);
        $statement->bindValue(':starts_at', $startsAtIso, PDO::PARAM_STR);
        $statement->bindValue(':ends_at', $endsAtIso, PDO::PARAM_STR);
        $statement->bindValue(':status', Reservation::STATUS_CONFIRMED, PDO::PARAM_STR);
        $statement->bindValue(':key_pin', $keyPin, PDO::PARAM_STR);
        $statement->bindValue(':notes', $notes, PDO::PARAM_STR);
        $statement->execute();

        $id = (int) $statement->fetchColumn();

        return $this->findById($id) ?? throw new \RuntimeException('Created reservation could not be reloaded.');
    }

    public function cancel(int $reservationId, int $cancelledByUserId): ?Reservation
    {
        $statement = $this->connection->prepare(
            <<<'SQL'
                UPDATE reservations
                SET status = :cancelled_status,
                    cancelled_at = CURRENT_TIMESTAMP,
                    cancelled_by = :cancelled_by
                WHERE id = :id
                  AND status = :confirmed_status
                RETURNING id
            SQL,
        );
        $statement->bindValue(':cancelled_status', Reservation::STATUS_CANCELLED, PDO::PARAM_STR);
        $statement->bindValue(':confirmed_status', Reservation::STATUS_CONFIRMED, PDO::PARAM_STR);
        $statement->bindValue(':cancelled_by', $cancelledByUserId, PDO::PARAM_INT);
        $statement->bindValue(':id', $reservationId, PDO::PARAM_INT);
        $statement->execute();

        $updatedId = $statement->fetchColumn();
        if ($updatedId === false) {
            return null;
        }

        return $this->findById((int) $updatedId);
    }

    /**
     * Batch-count upcoming confirmed reservations (ends_at > $nowIso) per room ID.
     *
     * @param list<int> $roomIds
     * @return array<int, int>
     */
    public function countUpcomingConfirmedByRoomIds(array $roomIds, string $nowIso): array
    {
        if ($roomIds === []) {
            return [];
        }

        $placeholders = [];
        foreach ($roomIds as $index => $roomId) {
            $placeholders[] = ':room_' . $index;
        }

        $sql = 'SELECT room_id, COUNT(*)::int AS upcoming_count'
            . "\nFROM reservations"
            . "\nWHERE status = :status"
            . "\n  AND ends_at > :now::timestamptz"
            . "\n  AND room_id IN (" . implode(', ', $placeholders) . ')'
            . "\nGROUP BY room_id";

        $statement = $this->connection->prepare($sql);
        $statement->bindValue(':status', Reservation::STATUS_CONFIRMED, PDO::PARAM_STR);
        $statement->bindValue(':now', $nowIso, PDO::PARAM_STR);
        foreach ($roomIds as $index => $roomId) {
            $statement->bindValue(':room_' . $index, $roomId, PDO::PARAM_INT);
        }
        $statement->execute();

        $counts = [];
        foreach ($statement->fetchAll() as $row) {
            $counts[(int) $row['room_id']] = (int) $row['upcoming_count'];
        }

        return $counts;
    }

    public function countUpcomingConfirmedByRoom(int $roomId, string $nowIso): int
    {
        $statement = $this->connection->prepare(
            <<<'SQL'
                SELECT COUNT(*)::int
                FROM reservations
                WHERE room_id = :room_id
                  AND status = :status
                  AND ends_at > :now::timestamptz
            SQL,
        );
        $statement->bindValue(':room_id', $roomId, PDO::PARAM_INT);
        $statement->bindValue(':status', Reservation::STATUS_CONFIRMED, PDO::PARAM_STR);
        $statement->bindValue(':now', $nowIso, PDO::PARAM_STR);
        $statement->execute();

        return (int) $statement->fetchColumn();
    }

    /**
     * Atomically cancel all upcoming confirmed reservations for a deactivated room
     * inside an active transaction and return affected resident/slot records.
     *
     * @return list<array{
     *   id: int,
     *   user_id: int,
     *   starts_at: string,
     *   ends_at: string,
     *   user_full_name: string,
     *   user_email: ?string
     * }>
     */
    public function cancelUpcomingConfirmedForRoom(
        int $roomId,
        int $cancelledByUserId,
        string $nowIso,
    ): array {
        $statement = $this->connection->prepare(
            <<<'SQL'
                WITH cancelled AS (
                    UPDATE reservations
                    SET status = :cancelled_status,
                        cancelled_at = CURRENT_TIMESTAMP,
                        cancelled_by = :cancelled_by
                    WHERE room_id = :room_id
                      AND status = :confirmed_status
                      AND ends_at > :now::timestamptz
                    RETURNING id, user_id, starts_at, ends_at
                )
                SELECT
                    c.id,
                    c.user_id,
                    c.starts_at,
                    c.ends_at,
                    u.full_name AS user_full_name,
                    u.email AS user_email
                FROM cancelled c
                INNER JOIN users u ON u.id = c.user_id
                ORDER BY c.starts_at ASC, c.id ASC
            SQL,
        );
        $statement->bindValue(':cancelled_status', Reservation::STATUS_CANCELLED, PDO::PARAM_STR);
        $statement->bindValue(':confirmed_status', Reservation::STATUS_CONFIRMED, PDO::PARAM_STR);
        $statement->bindValue(':cancelled_by', $cancelledByUserId, PDO::PARAM_INT);
        $statement->bindValue(':room_id', $roomId, PDO::PARAM_INT);
        $statement->bindValue(':now', $nowIso, PDO::PARAM_STR);
        $statement->execute();

        $rows = [];
        foreach ($statement->fetchAll() as $row) {
            $rows[] = [
                'id' => (int) $row['id'],
                'user_id' => (int) $row['user_id'],
                'starts_at' => (string) $row['starts_at'],
                'ends_at' => (string) $row['ends_at'],
                'user_full_name' => (string) $row['user_full_name'],
                'user_email' => $row['user_email'] !== null ? (string) $row['user_email'] : null,
            ];
        }

        return $rows;
    }

    /**
     * @param array<string, mixed> $row
     */
    private function mapReservation(array $row): Reservation
    {
        return new Reservation(
            id: (int) $row['id'],
            roomId: (int) $row['room_id'],
            userId: (int) $row['user_id'],
            startsAt: (string) $row['starts_at'],
            endsAt: (string) $row['ends_at'],
            status: (string) $row['status'],
            keyPin: $row['key_pin'] !== null ? (string) $row['key_pin'] : null,
            notes: (string) ($row['notes'] ?? ''),
            cancelledAt: $row['cancelled_at'] !== null ? (string) $row['cancelled_at'] : null,
            cancelledBy: $row['cancelled_by'] !== null ? (int) $row['cancelled_by'] : null,
            reminderSentAt: $row['reminder_sent_at'] !== null ? (string) $row['reminder_sent_at'] : null,
            createdAt: $row['created_at'] !== null ? (string) $row['created_at'] : null,
            updatedAt: $row['updated_at'] !== null ? (string) $row['updated_at'] : null,
            roomCode: isset($row['room_code']) ? (string) $row['room_code'] : null,
            roomNumber: isset($row['room_number']) ? (string) $row['room_number'] : null,
            roomName: isset($row['room_name']) ? (string) $row['room_name'] : null,
            roomCategory: isset($row['room_category']) ? (string) $row['room_category'] : null,
            dormitoryId: isset($row['dormitory_id']) ? (int) $row['dormitory_id'] : null,
            dormitoryCode: isset($row['dormitory_code']) ? (string) $row['dormitory_code'] : null,
            dormitoryName: isset($row['dormitory_name']) ? (string) $row['dormitory_name'] : null,
            userIdentifier: isset($row['user_identifier']) ? (string) $row['user_identifier'] : null,
            userFullName: isset($row['user_full_name']) ? (string) $row['user_full_name'] : null,
            userRoomNumber: $row['user_room_number'] !== null ? (string) $row['user_room_number'] : null,
        );
    }
}
