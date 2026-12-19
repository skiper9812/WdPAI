<?php

declare(strict_types=1);

namespace App\Service;

use App\Auth\Authorization;
use App\Auth\Caller;
use App\Http\HttpException;
use App\Model\CommonRoom;
use App\Model\Reservation;
use App\Repository\CommonRoomRepository;
use App\Repository\ReservationRepository;
use DateInterval;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use PDO;
use PDOException;
use Throwable;

/**
 * Coordinates common-room availability computation, configurable booking-rule
 * evaluation, and transactionally safe reservation creation/cancellation.
 */
final class ReservationService
{
    public const CAMPUS_TIMEZONE = 'Europe/Warsaw';
    public const OPEN_HOUR = 8;
    public const CLOSE_HOUR = 22;
    private const MAX_NOTES_LENGTH = 500;

    public function __construct(
        private readonly PDO $connection,
        private readonly CommonRoomRepository $roomRepository,
        private readonly ReservationRepository $reservationRepository,
        private readonly Authorization $authorization,
        private readonly Translator $translator,
    ) {
    }

    /**
     * List active common rooms with live per-day availability computed from
     * confirmed reservations and maintenance status.
     *
     * @return list<CommonRoom>
     */
    public function listRooms(
        ?string $dormitoryFilter = null,
        ?string $category = null,
        ?string $search = null,
        ?string $date = null,
        ?string $availabilityFilter = null,
    ): array {
        $tz = new DateTimeZone(self::CAMPUS_TIMEZONE);
        $targetDate = $this->parseDateOrToday($date, $tz);
        [$dayStart, $dayEnd] = $this->dayBounds($targetDate);

        $rooms = $this->roomRepository->findAllFiltered($dormitoryFilter, $category, $search, true);
        if ($rooms === []) {
            return [];
        }

        $roomIds = array_map(static fn (CommonRoom $r): int => $r->id(), $rooms);
        $reservationsByRoom = $this->reservationRepository->findConfirmedForRoomsInRange(
            $roomIds,
            $dayStart->format(DateTimeInterface::ATOM),
            $dayEnd->format(DateTimeInterface::ATOM),
        );

        $now = new DateTimeImmutable('now', $tz);
        $normalizedAvailability = $availabilityFilter !== null ? strtolower(trim($availabilityFilter)) : null;
        if ($normalizedAvailability === '' || $normalizedAvailability === 'all') {
            $normalizedAvailability = null;
        }

        $result = [];
        foreach ($rooms as $room) {
            $slots = $this->buildDaySlots(
                $room,
                $targetDate,
                $reservationsByRoom[$room->id()] ?? [],
                $now,
                null,
            );

            $totalSlots = count($slots);
            $freeSlots = 0;
            foreach ($slots as $slot) {
                if ($slot['status'] === 'available') {
                    $freeSlots++;
                }
            }

            if ($room->availabilityStatus() === CommonRoom::STATUS_MAINTENANCE) {
                $status = CommonRoom::STATUS_MAINTENANCE;
                $freeSlots = 0;
            } elseif ($freeSlots === 0) {
                $status = CommonRoom::STATUS_FULL;
            } else {
                $status = CommonRoom::STATUS_AVAILABLE;
            }

            $enriched = $room->withAvailability($status, $freeSlots, $totalSlots);

            if ($normalizedAvailability !== null && $enriched->computedAvailability() !== $normalizedAvailability) {
                continue;
            }

            $result[] = $this->localizeRoom($enriched);
        }

        return $result;
    }

    /**
     * Load a single room with its computed availability and slot schedule for a given date.
     *
     * @return array{
     *     room: CommonRoom,
     *     date: string,
     *     slots: list<array{
     *         starts_at: string,
     *         ends_at: string,
     *         label: string,
     *         status: string,
     *         reservation_id: ?int,
     *         is_own: bool
     *     }>,
     *     rules: array<string, array{rule_key: string, rule_value: string, description: string}>
     * }
     */
    public function getRoomDetails(int $roomId, ?string $date = null, ?Caller $caller = null): array
    {
        $room = $this->roomRepository->findById($roomId);
        if ($room === null || !$room->isActive()) {
            throw HttpException::notFound(
                $this->translator->trans('error.room_not_found'),
                'error.room_not_found',
            );
        }

        $tz = new DateTimeZone(self::CAMPUS_TIMEZONE);
        $targetDate = $this->parseDateOrToday($date, $tz);
        [$dayStart, $dayEnd] = $this->dayBounds($targetDate);

        $reservationsByRoom = $this->reservationRepository->findConfirmedForRoomsInRange(
            [$room->id()],
            $dayStart->format(DateTimeInterface::ATOM),
            $dayEnd->format(DateTimeInterface::ATOM),
        );

        $now = new DateTimeImmutable('now', $tz);
        $slots = $this->buildDaySlots(
            $room,
            $targetDate,
            $reservationsByRoom[$room->id()] ?? [],
            $now,
            $caller,
        );

        $freeSlots = 0;
        foreach ($slots as $slot) {
            if ($slot['status'] === 'available') {
                $freeSlots++;
            }
        }

        $computedStatus = $room->availabilityStatus() === CommonRoom::STATUS_MAINTENANCE
            ? CommonRoom::STATUS_MAINTENANCE
            : ($freeSlots === 0 ? CommonRoom::STATUS_FULL : CommonRoom::STATUS_AVAILABLE);

        return [
            'room' => $this->localizeRoom($room->withAvailability($computedStatus, $freeSlots, count($slots))),
            'date' => $targetDate->format('Y-m-d'),
            'slots' => $slots,
            'rules' => $this->roomRepository->findEffectiveRulesForRoom($room),
        ];
    }

    /**
     * List reservations according to RBAC scope ('mine' or 'dorm').
     *
     * @return list<Reservation>
     */
    public function listReservations(
        Caller $caller,
        string $scope = 'mine',
        ?string $date = null,
        ?int $roomId = null,
        ?string $status = Reservation::STATUS_CONFIRMED,
    ): array {
        $normalizedScope = strtolower(trim($scope));
        if ($normalizedScope === '') {
            $normalizedScope = 'mine';
        }

        if (!in_array($normalizedScope, ['mine', 'dorm'], true)) {
            throw HttpException::badRequest(
                'invalid_parameter',
                $this->translator->trans('error.invalid_query_param'),
                'error.invalid_query_param',
            );
        }

        $userId = null;
        $dormitoryId = null;

        if ($normalizedScope === 'mine') {
            $userId = $caller->userId;
        } else {
            if ($caller->role === Caller::ROLE_STUDENT) {
                throw HttpException::forbidden();
            }

            if ($caller->role !== Caller::ROLE_ADMIN) {
                $dormitoryId = $caller->dormitoryId;
            }
        }

        $rangeStartIso = null;
        $rangeEndIso = null;
        if ($date !== null && trim($date) !== '') {
            $tz = new DateTimeZone(self::CAMPUS_TIMEZONE);
            $targetDate = $this->parseDateOrToday($date, $tz);
            [$dayStart, $dayEnd] = $this->dayBounds($targetDate);
            $rangeStartIso = $dayStart->format(DateTimeInterface::ATOM);
            $rangeEndIso = $dayEnd->format(DateTimeInterface::ATOM);
        }

        $reservations = $this->reservationRepository->findFiltered(
            userId: $userId,
            dormitoryId: $dormitoryId,
            roomId: $roomId,
            rangeStartIso: $rangeStartIso,
            rangeEndIso: $rangeEndIso,
            status: $status,
        );

        return array_map(
            fn (Reservation $reservation): Reservation => $this->localizeReservation($reservation),
            $reservations,
        );
    }

    public function getReservationForCaller(Caller $caller, int $reservationId): Reservation
    {
        $reservation = $this->reservationRepository->findById($reservationId);
        if ($reservation === null) {
            throw HttpException::notFound();
        }

        $allowed = $this->authorization->can($caller, Authorization::ACTION_RESERVATION_READ, [
            'userId' => $reservation->userId(),
            'dormitoryId' => $reservation->dormitoryId(),
        ]);

        if (!$allowed) {
            throw HttpException::forbidden();
        }

        return $this->localizeReservation($reservation);
    }

    /**
     * Create a new reservation inside a database transaction using SELECT ... FOR UPDATE
     * on the target room row, enforcing RBAC, operational state, configurable booking
     * rules, and double-booking conflict detection.
     */
    public function createReservation(
        Caller $caller,
        int $roomId,
        string $startsAtInput,
        string $endsAtInput,
        string $notes = '',
    ): Reservation {
        $tz = new DateTimeZone(self::CAMPUS_TIMEZONE);
        $startsAt = $this->parseDateTime($startsAtInput, $tz, 'starts_at');
        $endsAt = $this->parseDateTime($endsAtInput, $tz, 'ends_at');

        if ($endsAt <= $startsAt) {
            $message = $this->translator->trans('reservations.error_end_before_start');
            throw HttpException::unprocessableEntity(
                ['ends_at' => $message],
                $message,
                'validation_failed',
                'reservations.error_end_before_start',
            );
        }

        $now = new DateTimeImmutable('now', $tz);
        if ($startsAt < $now) {
            $message = $this->translator->trans('reservations.error_past_slot');
            throw HttpException::unprocessableEntity(
                ['starts_at' => $message],
                $message,
                'validation_failed',
                'reservations.error_past_slot',
            );
        }

        $trimmedNotes = trim($notes);
        if (mb_strlen($trimmedNotes, 'UTF-8') > self::MAX_NOTES_LENGTH) {
            $message = $this->translator->trans('reservations.error_notes_too_long', [
                'max' => self::MAX_NOTES_LENGTH,
            ]);
            throw HttpException::unprocessableEntity(
                ['notes' => $message],
                $message,
                'validation_failed',
                'reservations.error_notes_too_long',
                ['max' => self::MAX_NOTES_LENGTH],
            );
        }

        $startsAtIso = $startsAt->format(DateTimeInterface::ATOM);
        $endsAtIso = $endsAt->format(DateTimeInterface::ATOM);

        $this->connection->beginTransaction();

        try {
            $room = $this->roomRepository->findByIdForUpdate($roomId);
            if ($room === null || !$room->isActive()) {
                $this->rollBackQuietly();
                throw HttpException::notFound(
                    $this->translator->trans('error.room_not_found'),
                    'error.room_not_found',
                );
            }

            if (!$this->authorization->can($caller, Authorization::ACTION_RESERVATION_CREATE, [
                'dormitoryId' => $room->dormitoryId(),
            ])) {
                $this->rollBackQuietly();
                throw HttpException::forbidden();
            }

            if (!$room->isBookable()) {
                $this->rollBackQuietly();
                $message = $this->translator->trans('reservations.error_room_maintenance');
                throw HttpException::conflict(
                    'room_unavailable',
                    $message,
                    'reservations.error_room_maintenance',
                );
            }

            $this->enforceOperatingHours($startsAt, $endsAt, $tz);
            $this->enforceBookingRules($caller, $room, $startsAt, $endsAt, $now, $tz);

            if ($this->reservationRepository->hasOverlappingConfirmedBooking($room->id(), $startsAtIso, $endsAtIso)) {
                $this->rollBackQuietly();
                $message = $this->translator->trans('reservations.error_slot_conflict');
                throw HttpException::conflict(
                    'slot_already_booked',
                    $message,
                    'reservations.error_slot_conflict',
                );
            }

            $keyPin = str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT);
            $reservation = $this->reservationRepository->create(
                roomId: $room->id(),
                userId: $caller->userId,
                startsAtIso: $startsAtIso,
                endsAtIso: $endsAtIso,
                keyPin: $keyPin,
                notes: $trimmedNotes,
            );

            $this->connection->commit();

            return $this->localizeReservation($reservation);
        } catch (HttpException $exception) {
            $this->rollBackQuietly();
            throw $exception;
        } catch (PDOException $exception) {
            $this->rollBackQuietly();
            if ($exception->getCode() === '23P01') {
                $message = $this->translator->trans('reservations.error_slot_conflict');
                throw HttpException::conflict(
                    'slot_already_booked',
                    $message,
                    'reservations.error_slot_conflict',
                );
            }

            throw $exception;
        } catch (Throwable $exception) {
            $this->rollBackQuietly();
            throw $exception;
        }
    }

    /**
     * Cancel a confirmed reservation inside a transaction with FOR UPDATE row lock
     * and ownership/staff RBAC enforcement.
     */
    public function cancelReservation(Caller $caller, int $reservationId): Reservation
    {
        $this->connection->beginTransaction();

        try {
            $reservation = $this->reservationRepository->findByIdForUpdate($reservationId);
            if ($reservation === null) {
                $this->rollBackQuietly();
                throw HttpException::notFound();
            }

            $allowed = $this->authorization->can($caller, Authorization::ACTION_RESERVATION_CANCEL, [
                'userId' => $reservation->userId(),
                'dormitoryId' => $reservation->dormitoryId(),
            ]);

            if (!$allowed) {
                $this->rollBackQuietly();
                throw HttpException::forbidden();
            }

            if (!$reservation->isConfirmed()) {
                $this->rollBackQuietly();
                $message = $this->translator->trans('reservations.error_already_cancelled');
                throw HttpException::conflict(
                    'reservation_not_cancellable',
                    $message,
                    'reservations.error_already_cancelled',
                );
            }

            $cancelled = $this->reservationRepository->cancel($reservationId, $caller->userId);
            if ($cancelled === null) {
                $this->rollBackQuietly();
                $message = $this->translator->trans('reservations.error_already_cancelled');
                throw HttpException::conflict(
                    'reservation_not_cancellable',
                    $message,
                    'reservations.error_already_cancelled',
                );
            }

            $this->connection->commit();

            return $this->localizeReservation($cancelled);
        } catch (HttpException $exception) {
            $this->rollBackQuietly();
            throw $exception;
        } catch (Throwable $exception) {
            $this->rollBackQuietly();
            throw $exception;
        }
    }

    private function enforceOperatingHours(
        DateTimeImmutable $startsAt,
        DateTimeImmutable $endsAt,
        DateTimeZone $tz,
    ): void {
        $startLocal = $startsAt->setTimezone($tz);
        $endLocal = $endsAt->setTimezone($tz);

        $dayOpen = $startLocal->setTime(self::OPEN_HOUR, 0, 0);
        $dayClose = $startLocal->setTime(self::CLOSE_HOUR, 0, 0);

        if ($startLocal < $dayOpen || $endLocal > $dayClose) {
            $message = $this->translator->trans('reservations.error_outside_hours', [
                'open' => sprintf('%02d:00', self::OPEN_HOUR),
                'close' => sprintf('%02d:00', self::CLOSE_HOUR),
            ]);
            throw HttpException::unprocessableEntity(
                ['starts_at' => $message],
                $message,
                'booking_rule_violated',
                'reservations.error_outside_hours',
                [
                    'open' => sprintf('%02d:00', self::OPEN_HOUR),
                    'close' => sprintf('%02d:00', self::CLOSE_HOUR),
                ],
            );
        }
    }

    private function enforceBookingRules(
        Caller $caller,
        CommonRoom $room,
        DateTimeImmutable $startsAt,
        DateTimeImmutable $endsAt,
        DateTimeImmutable $now,
        DateTimeZone $tz,
    ): void {
        $rules = $this->roomRepository->findEffectiveRulesForRoom($room);
        $durationMinutes = (int) round(($endsAt->getTimestamp() - $startsAt->getTimestamp()) / 60);

        if (isset($rules['restrict_to_resident_dormitory'])) {
            $val = strtolower(trim($rules['restrict_to_resident_dormitory']['rule_value']));
            $restricted = in_array($val, ['1', 'true', 'yes'], true);
            if ($restricted && $caller->role !== Caller::ROLE_ADMIN && $caller->dormitoryId !== $room->dormitoryId()) {
                $message = $this->translator->trans('reservations.error_dormitory_restricted', [
                    'dorm' => $room->dormitoryCode(),
                ]);
                throw HttpException::unprocessableEntity(
                    ['room_id' => $message],
                    $message,
                    'booking_rule_violated',
                    'reservations.error_dormitory_restricted',
                    ['dorm' => $room->dormitoryCode()],
                );
            }
        }

        if (isset($rules['max_duration_hours'])) {
            $maxHours = (float) $rules['max_duration_hours']['rule_value'];
            $maxMinutes = (int) round($maxHours * 60);
            if ($maxMinutes > 0 && $durationMinutes > $maxMinutes) {
                $message = $this->translator->trans('reservations.error_max_duration', [
                    'hours' => $rules['max_duration_hours']['rule_value'],
                ]);
                throw HttpException::unprocessableEntity(
                    ['ends_at' => $message],
                    $message,
                    'booking_rule_violated',
                    'reservations.error_max_duration',
                    ['hours' => $rules['max_duration_hours']['rule_value']],
                );
            }
        }

        if (isset($rules['max_daily_hours'])) {
            $maxDailyHours = (float) $rules['max_daily_hours']['rule_value'];
            $maxDailyMinutes = (int) round($maxDailyHours * 60);
            if ($maxDailyMinutes > 0) {
                $localDay = $startsAt->setTimezone($tz);
                [$dayStart, $dayEnd] = $this->dayBounds($localDay);
                $existingMinutes = $this->reservationRepository->sumUserConfirmedMinutesInRange(
                    $caller->userId,
                    $dayStart->format(DateTimeInterface::ATOM),
                    $dayEnd->format(DateTimeInterface::ATOM),
                    $room->category(),
                );

                if (($existingMinutes + $durationMinutes) > $maxDailyMinutes) {
                    $message = $this->translator->trans('reservations.error_max_daily_hours', [
                        'hours' => $rules['max_daily_hours']['rule_value'],
                    ]);
                    throw HttpException::unprocessableEntity(
                        ['starts_at' => $message],
                        $message,
                        'booking_rule_violated',
                        'reservations.error_max_daily_hours',
                        ['hours' => $rules['max_daily_hours']['rule_value']],
                    );
                }
            }
        }

        if (isset($rules['max_weekly_bookings'])) {
            $maxWeekly = (int) $rules['max_weekly_bookings']['rule_value'];
            if ($maxWeekly > 0) {
                $localDay = $startsAt->setTimezone($tz);
                $weekStart = $localDay->modify('monday this week')->setTime(0, 0, 0);
                $weekEnd = $weekStart->add(new DateInterval('P7D'));
                $existingCount = $this->reservationRepository->countUserConfirmedBookingsInRange(
                    $caller->userId,
                    $weekStart->format(DateTimeInterface::ATOM),
                    $weekEnd->format(DateTimeInterface::ATOM),
                    $room->category(),
                );

                if ($existingCount >= $maxWeekly) {
                    $message = $this->translator->trans('reservations.error_max_weekly_bookings', [
                        'count' => $maxWeekly,
                    ]);
                    throw HttpException::unprocessableEntity(
                        ['starts_at' => $message],
                        $message,
                        'booking_rule_violated',
                        'reservations.error_max_weekly_bookings',
                        ['count' => $maxWeekly],
                    );
                }
            }
        }

        $leadSeconds = $startsAt->getTimestamp() - $now->getTimestamp();

        if (isset($rules['min_advance_minutes'])) {
            $minAdvanceMinutes = (int) $rules['min_advance_minutes']['rule_value'];
            if ($minAdvanceMinutes > 0 && $leadSeconds < ($minAdvanceMinutes * 60)) {
                $message = $this->translator->trans('reservations.error_min_advance', [
                    'minutes' => $minAdvanceMinutes,
                ]);
                throw HttpException::unprocessableEntity(
                    ['starts_at' => $message],
                    $message,
                    'booking_rule_violated',
                    'reservations.error_min_advance',
                    ['minutes' => $minAdvanceMinutes],
                );
            }
        }

        if (isset($rules['max_advance_days'])) {
            $maxAdvanceDays = (int) $rules['max_advance_days']['rule_value'];
            if ($maxAdvanceDays > 0 && $leadSeconds > ($maxAdvanceDays * 86400)) {
                $message = $this->translator->trans('reservations.error_max_advance', [
                    'days' => $maxAdvanceDays,
                ]);
                throw HttpException::unprocessableEntity(
                    ['starts_at' => $message],
                    $message,
                    'booking_rule_violated',
                    'reservations.error_max_advance',
                    ['days' => $maxAdvanceDays],
                );
            }
        }
    }

    /**
     * @param list<Reservation> $reservations
     * @return list<array{
     *     starts_at: string,
     *     ends_at: string,
     *     label: string,
     *     status: string,
     *     reservation_id: ?int,
     *     is_own: bool
     * }>
     */
    private function buildDaySlots(
        CommonRoom $room,
        DateTimeImmutable $date,
        array $reservations,
        DateTimeImmutable $now,
        ?Caller $caller,
    ): array {
        $tz = new DateTimeZone(self::CAMPUS_TIMEZONE);
        $dayOpen = $date->setTime(self::OPEN_HOUR, 0, 0);
        $dayClose = $date->setTime(self::CLOSE_HOUR, 0, 0);
        $interval = new DateInterval('PT' . $room->slotMinutes() . 'M');

        $slots = [];
        $cursor = $dayOpen;
        $isMaintenance = $room->availabilityStatus() === CommonRoom::STATUS_MAINTENANCE;

        while ($cursor < $dayClose) {
            $slotEnd = $cursor->add($interval);
            if ($slotEnd > $dayClose) {
                break;
            }

            $matchedReservation = null;
            foreach ($reservations as $reservation) {
                $resStart = new DateTimeImmutable($reservation->startsAt());
                $resEnd = new DateTimeImmutable($reservation->endsAt());
                if ($resStart->setTimezone($tz) < $slotEnd && $resEnd->setTimezone($tz) > $cursor) {
                    $matchedReservation = $reservation;
                    break;
                }
            }

            $isOwn = $matchedReservation !== null
                && $caller !== null
                && $matchedReservation->userId() === $caller->userId;

            if ($isMaintenance) {
                $status = CommonRoom::STATUS_MAINTENANCE;
            } elseif ($matchedReservation !== null) {
                $status = 'booked';
            } elseif ($slotEnd <= $now) {
                $status = 'past';
            } else {
                $status = CommonRoom::STATUS_AVAILABLE;
            }

            $canSeeReservationId = $matchedReservation !== null && $caller !== null && (
                $isOwn
                || in_array($caller->role, [Caller::ROLE_PORTER, Caller::ROLE_ADMINISTRATION, Caller::ROLE_ADMIN], true)
            );

            $slots[] = [
                'starts_at' => $cursor->format(DateTimeInterface::ATOM),
                'ends_at' => $slotEnd->format(DateTimeInterface::ATOM),
                'label' => $cursor->format('H:i') . ' – ' . $slotEnd->format('H:i'),
                'status' => $status,
                'reservation_id' => $canSeeReservationId ? $matchedReservation->id() : null,
                'is_own' => $isOwn,
            ];

            $cursor = $slotEnd;
        }

        return $slots;
    }

    private function parseDateOrToday(?string $date, DateTimeZone $tz): DateTimeImmutable
    {
        if ($date === null || trim($date) === '') {
            return (new DateTimeImmutable('now', $tz))->setTime(0, 0, 0);
        }

        $trimmed = trim($date);
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $trimmed) !== 1) {
            throw HttpException::badRequest(
                'invalid_parameter',
                $this->translator->trans('error.invalid_query_param'),
                'error.invalid_query_param',
            );
        }

        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $trimmed, $tz);
        if ($parsed === false || $parsed->format('Y-m-d') !== $trimmed) {
            throw HttpException::badRequest(
                'invalid_parameter',
                $this->translator->trans('error.invalid_query_param'),
                'error.invalid_query_param',
            );
        }

        return $parsed;
    }

    private function parseDateTime(string $input, DateTimeZone $tz, string $field): DateTimeImmutable
    {
        $trimmed = trim($input);
        if ($trimmed === '') {
            $message = $this->translator->trans('reservations.error_invalid_datetime');
            throw HttpException::unprocessableEntity(
                [$field => $message],
                $message,
                'validation_failed',
                'reservations.error_invalid_datetime',
            );
        }

        try {
            $dt = new DateTimeImmutable($trimmed, $tz);

            return $dt->setTimezone($tz);
        } catch (Throwable) {
            $message = $this->translator->trans('reservations.error_invalid_datetime');
            throw HttpException::unprocessableEntity(
                [$field => $message],
                $message,
                'validation_failed',
                'reservations.error_invalid_datetime',
            );
        }
    }

    /**
     * @return array{0: DateTimeImmutable, 1: DateTimeImmutable}
     */
    private function dayBounds(DateTimeImmutable $date): array
    {
        $start = $date->setTime(0, 0, 0);
        $end = $start->add(new DateInterval('P1D'));

        return [$start, $end];
    }

    private function rollBackQuietly(): void
    {
        if ($this->connection->inTransaction()) {
            $this->connection->rollBack();
        }
    }

    private function localizeRoom(CommonRoom $room): CommonRoom
    {
        $code = $room->code();
        if (preg_match('/^ds\d+-laundry-(\d+)$/', $code, $matches) === 1) {
            $dormLabel = trim($room->dormitoryCode() . ' ' . $room->dormitoryName());

            return $room->withLocalizedDetails(
                $this->translator->trans('room_catalog.laundry.name', [
                    'num' => $matches[1],
                    'dorm' => $dormLabel,
                ]),
                $this->translator->trans('room_catalog.laundry.location'),
                $this->translator->trans('room_catalog.laundry.desc'),
            );
        }

        $nameKey = 'room_catalog.' . $code . '.name';
        $localizedName = $this->translator->trans($nameKey);
        if ($localizedName === $nameKey) {
            return $room;
        }

        $locationKey = 'room_catalog.' . $code . '.location';
        $localizedLocation = $this->translator->trans($locationKey);
        $descKey = 'room_catalog.' . $code . '.desc';
        $localizedDesc = $this->translator->trans($descKey);

        return $room->withLocalizedDetails(
            $localizedName,
            $localizedLocation !== $locationKey ? $localizedLocation : $room->location(),
            $localizedDesc !== $descKey ? $localizedDesc : $room->description(),
        );
    }

    private function localizeReservation(Reservation $reservation): Reservation
    {
        $code = (string) ($reservation->roomCode() ?? '');
        if ($code === '') {
            return $reservation;
        }

        if (preg_match('/^ds\d+-laundry-(\d+)$/', $code, $matches) === 1) {
            $dormLabel = trim(
                (string) ($reservation->dormitoryCode() ?? '') . ' ' . (string) ($reservation->dormitoryName() ?? ''),
            );

            return $reservation->withLocalizedRoomName(
                $this->translator->trans('room_catalog.laundry.name', [
                    'num' => $matches[1],
                    'dorm' => $dormLabel,
                ]),
            );
        }

        $nameKey = 'room_catalog.' . $code . '.name';
        $localizedName = $this->translator->trans($nameKey);
        if ($localizedName === $nameKey) {
            return $reservation;
        }

        return $reservation->withLocalizedRoomName($localizedName);
    }
}
