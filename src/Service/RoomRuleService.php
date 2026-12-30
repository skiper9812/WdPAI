<?php

declare(strict_types=1);

namespace App\Service;

use App\Auth\Authorization;
use App\Auth\Caller;
use App\Http\HttpException;
use App\Model\CommonRoom;
use App\Model\Dormitory;
use App\Model\RoomBookingRule;
use App\Repository\CommonRoomRepository;
use App\Repository\DormitoryRepository;
use App\Repository\ReservationRepository;
use App\Support\CampusClock;
use App\Support\LogSanitizer;
use DateTimeImmutable;
use DateTimeInterface;
use PDO;
use PDOException;
use Throwable;

/**
 * Coordinates administrative common-room management (availability, metadata,
 * safe photo replacement) and booking-rule CRUD scoped by ACTION_ROOM_MANAGE.
 */
final class RoomRuleService
{
    public const DEFAULT_PAGE_SIZE = 10;
    public const MAX_PAGE_SIZE = 50;
    public const MAX_SEARCH_LENGTH = 100;

    public const MIN_NAME_LENGTH = 2;
    public const MAX_NAME_LENGTH = 120;
    public const MAX_LOCATION_LENGTH = 120;
    public const MAX_DESCRIPTION_LENGTH = 1000;
    public const MIN_CAPACITY = 1;
    public const MAX_CAPACITY = 500;
    public const MAX_RULE_DESCRIPTION_LENGTH = 255;

    /** @var list<string> */
    public const ALLOWED_AVAILABILITY_FILTERS = ['all', 'available', 'maintenance', 'inactive'];

    private readonly CampusClock $clock;

    public function __construct(
        private readonly PDO $connection,
        private readonly CommonRoomRepository $roomRepository,
        private readonly DormitoryRepository $dormitoryRepository,
        private readonly ReservationRepository $reservationRepository,
        private readonly Authorization $authorization,
        private readonly Translator $translator,
        private readonly UploadService $uploadService,
        ?CampusClock $clock = null,
        private readonly ?MailService $mailService = null,
    ) {
        $this->clock = $clock ?? new CampusClock();
    }

    /**
     * @return list<Dormitory>
     */
    public function listVisibleDormitories(Caller $caller): array
    {
        if ($caller->role === Caller::ROLE_ADMIN) {
            return $this->dormitoryRepository->findAll();
        }

        if ($caller->role === Caller::ROLE_ADMINISTRATION) {
            $own = $this->dormitoryRepository->findById($caller->dormitoryId);

            return $own !== null ? [$own] : [];
        }

        return [];
    }

    /**
     * @return list<CommonRoom>
     */
    public function listManageableRoomsForSelect(Caller $caller): array
    {
        $isGlobalAdmin = $caller->role === Caller::ROLE_ADMIN;
        $listResource = $isGlobalAdmin ? [] : ['dormitoryId' => $caller->dormitoryId];
        if (!$this->authorization->can($caller, Authorization::ACTION_ROOM_MANAGE, $listResource)) {
            throw HttpException::forbidden();
        }

        return $this->roomRepository->findAllActiveForSelect(
            $isGlobalAdmin ? null : $caller->dormitoryId,
        );
    }

    public function countUpcomingConfirmedForRoom(int $roomId): int
    {
        if ($roomId <= 0) {
            return 0;
        }

        return $this->reservationRepository->countUpcomingConfirmedByRoom(
            $roomId,
            $this->clock->now()->format(DateTimeInterface::ATOM),
        );
    }

    /**
     * List manageable active common rooms with pagination, filters, and summary stats.
     *
     * @return array{
     *   items: list<CommonRoom>,
     *   upcoming_counts: array<int, int>,
     *   meta: array{
     *     total: int,
     *     page: int,
     *     per_page: int,
     *     total_pages: int,
     *     summary: array{total: int, available: int, maintenance: int, inactive: int},
     *     is_global_admin: bool
     *   }
     * }
     */
    public function listRooms(
        Caller $caller,
        ?string $dormitoryFilter = null,
        ?string $categoryFilter = 'all',
        ?string $availabilityFilter = 'all',
        ?string $search = null,
        int $page = 1,
        int $perPage = self::DEFAULT_PAGE_SIZE,
    ): array {
        $isGlobalAdmin = $caller->role === Caller::ROLE_ADMIN;
        $listResource = $isGlobalAdmin ? [] : ['dormitoryId' => $caller->dormitoryId];
        if (!$this->authorization->can($caller, Authorization::ACTION_ROOM_MANAGE, $listResource)) {
            throw HttpException::forbidden();
        }

        $scopedDormitoryId = $this->resolveDormitoryFilter($caller, $dormitoryFilter, $isGlobalAdmin);
        $normalizedCategory = $this->normalizeCategoryFilter($categoryFilter);
        $normalizedAvailability = $this->normalizeAvailabilityFilter($availabilityFilter);
        $normalizedSearch = $this->normalizeSearch($search);

        $safePerPage = max(1, min(self::MAX_PAGE_SIZE, $perPage));
        $safePage = max(1, $page);

        $summaryDormitoryId = $isGlobalAdmin ? null : $caller->dormitoryId;
        $summary = $this->roomRepository->countAndSummaryForAdmin($summaryDormitoryId);

        $total = $this->roomRepository->countFilteredForAdmin(
            dormitoryId: $scopedDormitoryId,
            category: $normalizedCategory,
            availabilityStatus: $normalizedAvailability,
            search: $normalizedSearch,
        );

        $totalPages = max(1, (int) ceil($total / $safePerPage));
        if ($safePage > $totalPages) {
            $safePage = $totalPages;
        }
        $offset = ($safePage - 1) * $safePerPage;

        $rooms = $this->roomRepository->findFilteredForAdmin(
            dormitoryId: $scopedDormitoryId,
            category: $normalizedCategory,
            availabilityStatus: $normalizedAvailability,
            search: $normalizedSearch,
            limit: $safePerPage,
            offset: $offset,
        );

        $roomIds = array_map(static fn (CommonRoom $room): int => $room->id(), $rooms);
        $upcomingCounts = $this->reservationRepository->countUpcomingConfirmedByRoomIds(
            $roomIds,
            $this->clock->now()->format(DateTimeInterface::ATOM),
        );

        return [
            'items' => $rooms,
            'upcoming_counts' => $upcomingCounts,
            'meta' => [
                'total' => $total,
                'page' => $safePage,
                'per_page' => $safePerPage,
                'total_pages' => $totalPages,
                'summary' => $summary,
                'is_global_admin' => $isGlobalAdmin,
            ],
        ];
    }

    /**
     * List booking rules visible to the caller, annotated with per-rule manageability.
     *
     * @return list<array{rule: RoomBookingRule, can_manage: bool}>
     */
    public function listRules(Caller $caller): array
    {
        $isGlobalAdmin = $caller->role === Caller::ROLE_ADMIN;
        $listResource = $isGlobalAdmin ? [] : ['dormitoryId' => $caller->dormitoryId];
        if (!$this->authorization->can($caller, Authorization::ACTION_ROOM_MANAGE, $listResource)) {
            throw HttpException::forbidden();
        }

        $rules = $this->roomRepository->findAllRulesForAdmin(
            $isGlobalAdmin ? null : $caller->dormitoryId,
        );

        $result = [];
        foreach ($rules as $rule) {
            $result[] = [
                'rule' => $rule,
                'can_manage' => $this->canManageRule($caller, $rule),
            ];
        }

        return $result;
    }

    public function getManageableRule(Caller $caller, int $ruleId): RoomBookingRule
    {
        if ($ruleId <= 0) {
            throw HttpException::badRequest('invalid_parameter', messageKey: 'error.invalid_path_param');
        }

        $rule = $this->roomRepository->findRuleById($ruleId);
        if ($rule === null) {
            throw HttpException::notFound(messageKey: 'admin.rooms.error.rule_not_found');
        }

        if (!$this->canManageRule($caller, $rule)) {
            throw HttpException::forbidden();
        }

        return $rule;
    }

    public function updateAvailability(Caller $caller, int $roomId, string $status): CommonRoom
    {
        if ($roomId <= 0) {
            throw HttpException::badRequest('invalid_parameter', messageKey: 'error.invalid_path_param');
        }

        $normalizedStatus = strtolower(trim($status));
        if (!in_array($normalizedStatus, CommonRoom::VALID_OPERATIONAL_STATUSES, true)) {
            $msg = $this->translator->trans('admin.rooms.error.invalid_availability');
            throw HttpException::unprocessableEntity(
                ['availability_status' => $msg],
                $msg,
                'validation_failed',
                'admin.rooms.error.invalid_availability',
            );
        }

        $this->connection->beginTransaction();
        try {
            $room = $this->roomRepository->findByIdForUpdate($roomId);
            if ($room === null || !$room->isActive()) {
                throw HttpException::notFound(messageKey: 'error.room_not_found');
            }

            if (!$this->authorization->can($caller, Authorization::ACTION_ROOM_MANAGE, [
                'dormitoryId' => $room->dormitoryId(),
            ])) {
                throw HttpException::forbidden();
            }

            $updated = $this->roomRepository->updateAvailabilityStatus($roomId, $normalizedStatus);
            if ($updated === null) {
                throw HttpException::notFound(messageKey: 'error.room_not_found');
            }

            $this->connection->commit();

            return $updated;
        } catch (Throwable $exception) {
            $this->rollBackQuietly();
            throw $exception;
        }
    }

    /**
     * Soft-deactivate or reactivate a common room (common_rooms.is_active) inside
     * a SELECT ... FOR UPDATE transaction. When deactivating a room that still has
     * upcoming confirmed reservations, requires $confirmCancelBookings = true, then
     * atomically cancels those reservations and notifies affected residents.
     *
     * @return array{room: CommonRoom, cancelled_count: int, changed: bool}
     */
    public function updateActiveStatus(
        Caller $caller,
        int $roomId,
        bool $desiredActive,
        bool $confirmCancelBookings = false,
    ): array {
        if ($roomId <= 0) {
            throw HttpException::badRequest('invalid_parameter', messageKey: 'error.invalid_path_param');
        }

        $cancelledRows = [];
        $updated = null;

        $this->connection->beginTransaction();
        try {
            $room = $this->roomRepository->findByIdForUpdate($roomId);
            if ($room === null) {
                throw HttpException::notFound(messageKey: 'error.room_not_found');
            }

            if (!$this->authorization->can($caller, Authorization::ACTION_ROOM_MANAGE, [
                'dormitoryId' => $room->dormitoryId(),
            ])) {
                throw HttpException::forbidden();
            }

            if ($room->isActive() === $desiredActive) {
                $this->connection->commit();

                return [
                    'room' => $room,
                    'cancelled_count' => 0,
                    'changed' => false,
                ];
            }

            if (!$desiredActive) {
                $nowIso = $this->clock->now()->format(DateTimeInterface::ATOM);
                $upcomingCount = $this->reservationRepository->countUpcomingConfirmedByRoom($roomId, $nowIso);
                if ($upcomingCount > 0 && !$confirmCancelBookings) {
                    $message = $this->translator->trans('admin.rooms.error.upcoming_reservations_confirm', [
                        'count' => $upcomingCount,
                        'room' => $room->name(),
                    ]);
                    throw HttpException::conflict(
                        'room_has_upcoming_reservations',
                        $message,
                        'admin.rooms.error.upcoming_reservations_confirm',
                        [
                            'count' => $upcomingCount,
                            'room' => $room->name(),
                        ],
                    );
                }

                if ($upcomingCount > 0) {
                    $cancelledRows = $this->reservationRepository->cancelUpcomingConfirmedForRoom(
                        $roomId,
                        $caller->userId,
                        $nowIso,
                    );
                }
            }

            $updated = $this->roomRepository->updateIsActive($roomId, $desiredActive);
            if ($updated === null) {
                throw HttpException::notFound(messageKey: 'error.room_not_found');
            }

            $this->connection->commit();
        } catch (Throwable $exception) {
            $this->rollBackQuietly();
            throw $exception;
        }

        if (!$desiredActive && $cancelledRows !== []) {
            $this->notifyAffectedResidents($updated, $cancelledRows);
        }

        return [
            'room' => $updated,
            'cancelled_count' => count($cancelledRows),
            'changed' => true,
        ];
    }

    /**
     * Best-effort email notification to residents whose upcoming bookings were
     * cancelled because a common room was deactivated.
     *
     * @param list<array{
     *   id: int,
     *   user_id: int,
     *   starts_at: string,
     *   ends_at: string,
     *   user_full_name: string,
     *   user_email: ?string
     * }> $cancelledRows
     */
    private function notifyAffectedResidents(CommonRoom $room, array $cancelledRows): void
    {
        if ($this->mailService === null) {
            return;
        }

        $timezone = $this->clock->timezone();
        foreach ($cancelledRows as $row) {
            $email = $row['user_email'] !== null ? trim($row['user_email']) : '';
            if ($email === '') {
                continue;
            }

            try {
                $startsAt = (new DateTimeImmutable($row['starts_at']))->setTimezone($timezone);
                $endsAt = (new DateTimeImmutable($row['ends_at']))->setTimezone($timezone);

                $params = [
                    'name' => $row['user_full_name'],
                    'dorm' => trim($room->dormitoryCode() . ' ' . $room->dormitoryName()),
                    'room' => $room->name(),
                    'date' => $startsAt->format('Y-m-d'),
                    'time' => $startsAt->format('H:i') . '–' . $endsAt->format('H:i'),
                ];

                $subjectPl = $this->translator->trans('admin.rooms.mail_deactivated_subject', ['room' => $room->name()], 'pl');
                $subjectEn = $this->translator->trans('admin.rooms.mail_deactivated_subject', ['room' => $room->name()], 'en');
                $subject = $subjectPl === $subjectEn ? $subjectPl : $subjectPl . ' / ' . $subjectEn;

                $bodyPl = $this->translator->trans('admin.rooms.mail_deactivated_body', $params, 'pl');
                $bodyEn = $this->translator->trans('admin.rooms.mail_deactivated_body', $params, 'en');
                $body = $bodyPl . "\n\n---\n\n" . $bodyEn;

                $sent = $this->mailService->send($email, $subject, $body);
                if (!$sent) {
                    error_log(sprintf(
                        '[Portal][AdminRooms] event=deactivation_mail_failed room_id=%d reservation_id=%d user_id=%d',
                        $room->id(),
                        $row['id'],
                        $row['user_id'],
                    ));
                }
            } catch (Throwable $exception) {
                // Room deactivation already committed; log sanitized failure without breaking request.
                error_log(sprintf(
                    '[Portal][AdminRooms] event=deactivation_mail_exception room_id=%d reservation_id=%d user_id=%d error=%s',
                    $room->id(),
                    $row['id'],
                    $row['user_id'],
                    LogSanitizer::redactAndSanitize($exception->getMessage(), 200),
                ));
            }
        }
    }

    /**
     * @param array<string, mixed> $input
     */
    public function updateRoomMetadata(Caller $caller, int $roomId, array $input): CommonRoom
    {
        if ($roomId <= 0) {
            throw HttpException::badRequest('invalid_parameter', messageKey: 'error.invalid_path_param');
        }

        $this->connection->beginTransaction();
        try {
            $room = $this->roomRepository->findByIdForUpdate($roomId);
            if ($room === null || !$room->isActive()) {
                throw HttpException::notFound(messageKey: 'error.room_not_found');
            }

            if (!$this->authorization->can($caller, Authorization::ACTION_ROOM_MANAGE, [
                'dormitoryId' => $room->dormitoryId(),
            ])) {
                throw HttpException::forbidden();
            }

            $validated = $this->validateRoomMetadata($input);

            $updated = $this->roomRepository->updateMetadata(
                roomId: $roomId,
                name: $validated['name'],
                location: $validated['location'],
                description: $validated['description'],
                capacity: $validated['capacity'],
                slotMinutes: $validated['slot_minutes'],
            );

            if ($updated === null) {
                throw HttpException::notFound(messageKey: 'error.room_not_found');
            }

            $this->connection->commit();

            return $updated;
        } catch (Throwable $exception) {
            $this->rollBackQuietly();
            throw $exception;
        }
    }

    /**
     * Safely validate and replace a room's photo via UploadService('rooms').
     * Cleans up the previous /uploads/rooms/* file after DB commit (preserving /img/*).
     *
     * @param array<string, mixed>|null $file
     */
    public function replaceRoomPhoto(Caller $caller, int $roomId, ?array $file): CommonRoom
    {
        if ($roomId <= 0) {
            throw HttpException::badRequest('invalid_parameter', messageKey: 'error.invalid_path_param');
        }

        $room = $this->roomRepository->findById($roomId);
        if ($room === null || !$room->isActive()) {
            throw HttpException::notFound(messageKey: 'error.room_not_found');
        }

        if (!$this->authorization->can($caller, Authorization::ACTION_ROOM_MANAGE, [
            'dormitoryId' => $room->dormitoryId(),
        ])) {
            throw HttpException::forbidden();
        }

        if (!$this->uploadService->hasUploadedFile($file)) {
            $msg = $this->translator->trans('upload.error.no_file');
            throw HttpException::unprocessableEntity(
                ['photo' => $msg],
                $msg,
                'upload_missing',
                'upload.error.no_file',
            );
        }

        /** @var array<string, mixed> $file */
        $newPath = $this->uploadService->storeImage($file, UploadService::SUBDIR_ROOMS, 'photo');
        $oldPath = null;

        $this->connection->beginTransaction();
        try {
            $lockedRoom = $this->roomRepository->findByIdForUpdate($roomId);
            if ($lockedRoom === null || !$lockedRoom->isActive()) {
                throw HttpException::notFound(messageKey: 'error.room_not_found');
            }

            if (!$this->authorization->can($caller, Authorization::ACTION_ROOM_MANAGE, [
                'dormitoryId' => $lockedRoom->dormitoryId(),
            ])) {
                throw HttpException::forbidden();
            }

            $oldPath = $lockedRoom->photoPath();
            $updated = $this->roomRepository->updatePhotoPath($roomId, $newPath);
            if ($updated === null) {
                throw HttpException::notFound(messageKey: 'error.room_not_found');
            }

            $this->connection->commit();
        } catch (Throwable $exception) {
            $this->rollBackQuietly();
            $this->uploadService->delete($newPath, UploadService::SUBDIR_ROOMS);
            throw $exception;
        }

        if ($oldPath !== null && $oldPath !== '' && $oldPath !== $newPath) {
            $this->uploadService->delete($oldPath, UploadService::SUBDIR_ROOMS);
        }

        return $updated;
    }

    /**
     * Create or update a room_booking_rules entry immediately enforced by ReservationService.
     *
     * @param array<string, mixed> $input
     * @return array{rule: RoomBookingRule, is_new: bool}
     */
    public function saveRule(Caller $caller, array $input): array
    {
        if (!$caller->hasRole(Caller::ROLE_ADMIN, Caller::ROLE_ADMINISTRATION)) {
            throw HttpException::forbidden();
        }

        $ruleId = $this->parseOptionalRuleId($input['rule_id'] ?? null);
        $validated = $this->validateRulePayload($input);

        $this->connection->beginTransaction();
        try {
            $isNew = $ruleId === null;
            $existing = null;
            if ($ruleId !== null) {
                $existing = $this->roomRepository->findRuleById($ruleId, forUpdate: true);
                if ($existing === null) {
                    throw HttpException::notFound(messageKey: 'admin.rooms.error.rule_not_found');
                }
                if (!$this->canManageRule($caller, $existing)) {
                    throw HttpException::forbidden();
                }
            }

            [$targetDormitoryId, $targetRoomId, $targetCategory] = $this->resolveRuleTarget(
                caller: $caller,
                targetType: $validated['target_type'],
                dormitoryInput: $validated['dormitory_id'],
                categoryInput: $validated['category'],
                roomIdInput: $validated['room_id'],
                existingRoomId: $existing?->roomId(),
            );

            if ($isNew) {
                $saved = $this->roomRepository->createRule(
                    dormitoryId: $targetDormitoryId,
                    roomId: $targetRoomId,
                    category: $targetCategory,
                    ruleKey: $validated['rule_key'],
                    ruleValue: $validated['rule_value'],
                    description: $validated['description'],
                    isActive: $validated['is_active'],
                );
            } else {
                $saved = $this->roomRepository->updateRule(
                    ruleId: $ruleId,
                    dormitoryId: $targetDormitoryId,
                    roomId: $targetRoomId,
                    category: $targetCategory,
                    ruleKey: $validated['rule_key'],
                    ruleValue: $validated['rule_value'],
                    description: $validated['description'],
                    isActive: $validated['is_active'],
                );
                if ($saved === null) {
                    throw HttpException::notFound(messageKey: 'admin.rooms.error.rule_not_found');
                }
            }

            $this->connection->commit();

            return [
                'rule' => $saved,
                'is_new' => $isNew,
            ];
        } catch (PDOException $exception) {
            $this->rollBackQuietly();
            if ($exception->getCode() === '23505') {
                throw HttpException::conflict(
                    'duplicate_rule',
                    $this->translator->trans('admin.rooms.error.rule_duplicate'),
                    'admin.rooms.error.rule_duplicate',
                );
            }
            throw $exception;
        } catch (Throwable $exception) {
            $this->rollBackQuietly();
            throw $exception;
        }
    }

    public function toggleRule(Caller $caller, int $ruleId, ?bool $desiredActive = null): RoomBookingRule
    {
        if ($ruleId <= 0) {
            throw HttpException::badRequest('invalid_parameter', messageKey: 'error.invalid_path_param');
        }

        $this->connection->beginTransaction();
        try {
            $rule = $this->roomRepository->findRuleById($ruleId, forUpdate: true);
            if ($rule === null) {
                throw HttpException::notFound(messageKey: 'admin.rooms.error.rule_not_found');
            }

            if (!$this->canManageRule($caller, $rule)) {
                throw HttpException::forbidden();
            }

            $nextState = $desiredActive ?? !$rule->isActive();
            $updated = $this->roomRepository->setRuleActive($ruleId, $nextState);
            if ($updated === null) {
                throw HttpException::notFound(messageKey: 'admin.rooms.error.rule_not_found');
            }

            $this->connection->commit();

            return $updated;
        } catch (Throwable $exception) {
            $this->rollBackQuietly();
            throw $exception;
        }
    }

    public function deleteRule(Caller $caller, int $ruleId): void
    {
        if ($ruleId <= 0) {
            throw HttpException::badRequest('invalid_parameter', messageKey: 'error.invalid_path_param');
        }

        $this->connection->beginTransaction();
        try {
            $rule = $this->roomRepository->findRuleById($ruleId, forUpdate: true);
            if ($rule === null) {
                throw HttpException::notFound(messageKey: 'admin.rooms.error.rule_not_found');
            }

            if (!$this->canManageRule($caller, $rule)) {
                throw HttpException::forbidden();
            }

            $deleted = $this->roomRepository->deleteRule($ruleId);
            if (!$deleted) {
                throw HttpException::notFound(messageKey: 'admin.rooms.error.rule_not_found');
            }

            $this->connection->commit();
        } catch (Throwable $exception) {
            $this->rollBackQuietly();
            throw $exception;
        }
    }

    public function canManageRule(Caller $caller, RoomBookingRule $rule): bool
    {
        if (!$caller->isActive()) {
            return false;
        }

        if ($caller->role === Caller::ROLE_ADMIN) {
            return true;
        }

        if ($caller->role !== Caller::ROLE_ADMINISTRATION) {
            return false;
        }

        $dormId = $rule->dormitoryId();

        return $dormId !== null
            && $this->authorization->can($caller, Authorization::ACTION_ROOM_MANAGE, [
                'dormitoryId' => $dormId,
            ]);
    }

    private function resolveDormitoryFilter(
        Caller $caller,
        ?string $dormitoryFilter,
        bool $isGlobalAdmin,
    ): ?int {
        if ($dormitoryFilter === null || trim($dormitoryFilter) === '' || strtolower(trim($dormitoryFilter)) === 'all') {
            return $isGlobalAdmin ? null : $caller->dormitoryId;
        }

        $dorm = $this->lookupDormitory($dormitoryFilter);
        if ($dorm === null) {
            if (!$isGlobalAdmin) {
                throw HttpException::forbidden();
            }

            throw HttpException::badRequest('invalid_parameter', messageKey: 'error.invalid_query_param');
        }

        if (!$isGlobalAdmin && $dorm->id() !== $caller->dormitoryId) {
            throw HttpException::forbidden();
        }

        return $dorm->id();
    }

    private function normalizeCategoryFilter(?string $categoryFilter): ?string
    {
        if ($categoryFilter === null) {
            return null;
        }

        $normalized = strtolower(trim($categoryFilter));
        if ($normalized === '' || $normalized === 'all') {
            return null;
        }

        if (!in_array($normalized, CommonRoom::VALID_CATEGORIES, true)) {
            throw HttpException::badRequest('invalid_parameter', messageKey: 'error.invalid_query_param');
        }

        return $normalized;
    }

    private function normalizeAvailabilityFilter(?string $availabilityFilter): ?string
    {
        if ($availabilityFilter === null) {
            return null;
        }

        $normalized = strtolower(trim($availabilityFilter));
        if ($normalized === '' || $normalized === 'all') {
            return null;
        }

        if ($normalized === 'inactive') {
            return 'inactive';
        }

        if (!in_array($normalized, CommonRoom::VALID_OPERATIONAL_STATUSES, true)) {
            throw HttpException::badRequest('invalid_parameter', messageKey: 'error.invalid_query_param');
        }

        return $normalized;
    }

    private function normalizeSearch(?string $search): ?string
    {
        if ($search === null) {
            return null;
        }

        if (str_contains($search, "\0") || !mb_check_encoding($search, 'UTF-8')) {
            throw HttpException::badRequest('invalid_parameter', messageKey: 'error.invalid_query_param');
        }

        $trimmed = trim($search);
        if ($trimmed === '') {
            return null;
        }

        if (mb_strlen($trimmed, 'UTF-8') > self::MAX_SEARCH_LENGTH) {
            throw HttpException::badRequest(
                'invalid_parameter',
                messageKey: 'error.query_param_too_long',
                messageParams: ['max' => self::MAX_SEARCH_LENGTH],
            );
        }

        return $trimmed;
    }

    /**
     * @param array<string, mixed> $input
     * @return array{name: string, location: string, description: string, capacity: int, slot_minutes: int}
     */
    private function validateRoomMetadata(array $input): array
    {
        $fields = [];

        $rawName = is_string($input['name'] ?? null) ? $input['name'] : '';
        if ($this->hasUnsafeControlChars($rawName)) {
            $fields['name'] = $this->translator->trans('admin.rooms.error.invalid_text');
        }
        $name = trim($rawName);
        if (!isset($fields['name'])) {
            $nameLen = mb_strlen($name, 'UTF-8');
            if ($nameLen < self::MIN_NAME_LENGTH || $nameLen > self::MAX_NAME_LENGTH) {
                $fields['name'] = $this->translator->trans('admin.rooms.error.name_length', [
                    'min' => self::MIN_NAME_LENGTH,
                    'max' => self::MAX_NAME_LENGTH,
                ]);
            }
        }

        $rawLocation = is_string($input['location'] ?? null) ? $input['location'] : '';
        if ($this->hasUnsafeControlChars($rawLocation)) {
            $fields['location'] = $this->translator->trans('admin.rooms.error.invalid_text');
        }
        $location = trim($rawLocation);
        if (!isset($fields['location']) && mb_strlen($location, 'UTF-8') > self::MAX_LOCATION_LENGTH) {
            $fields['location'] = $this->translator->trans('admin.rooms.error.location_length', [
                'max' => self::MAX_LOCATION_LENGTH,
            ]);
        }

        $rawDescription = is_string($input['description'] ?? null) ? $input['description'] : '';
        if (str_contains($rawDescription, "\0") || !mb_check_encoding($rawDescription, 'UTF-8')) {
            $fields['description'] = $this->translator->trans('admin.rooms.error.invalid_text');
        }
        $description = trim($rawDescription);
        if (!isset($fields['description']) && mb_strlen($description, 'UTF-8') > self::MAX_DESCRIPTION_LENGTH) {
            $fields['description'] = $this->translator->trans('admin.rooms.error.description_length', [
                'max' => self::MAX_DESCRIPTION_LENGTH,
            ]);
        }

        $rawCapacity = $input['capacity'] ?? '';
        $capacity = filter_var(
            is_int($rawCapacity) || is_string($rawCapacity) ? trim((string) $rawCapacity) : '',
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => self::MIN_CAPACITY, 'max_range' => self::MAX_CAPACITY]],
        );
        if ($capacity === false) {
            $fields['capacity'] = $this->translator->trans('admin.rooms.error.invalid_capacity', [
                'min' => self::MIN_CAPACITY,
                'max' => self::MAX_CAPACITY,
            ]);
        }

        $rawSlotMinutes = $input['slot_minutes'] ?? '';
        $slotMinutes = filter_var(
            is_int($rawSlotMinutes) || is_string($rawSlotMinutes) ? trim((string) $rawSlotMinutes) : '',
            FILTER_VALIDATE_INT,
        );
        if ($slotMinutes === false || !in_array($slotMinutes, CommonRoom::VALID_SLOT_MINUTES, true)) {
            $fields['slot_minutes'] = $this->translator->trans('admin.rooms.error.invalid_slot_minutes');
        }

        if ($fields !== []) {
            $firstMessage = reset($fields);
            throw HttpException::unprocessableEntity(
                $fields,
                is_string($firstMessage) ? $firstMessage : $this->translator->trans('error.validation_failed'),
            );
        }

        return [
            'name' => $name,
            'location' => $location,
            'description' => $description,
            'capacity' => (int) $capacity,
            'slot_minutes' => (int) $slotMinutes,
        ];
    }

    private function parseOptionalRuleId(mixed $rawRuleId): ?int
    {
        if ($rawRuleId === null || $rawRuleId === '') {
            return null;
        }

        $raw = is_int($rawRuleId) || is_string($rawRuleId) ? trim((string) $rawRuleId) : '';
        if ($raw === '') {
            return null;
        }

        $parsed = filter_var($raw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($parsed === false) {
            throw HttpException::badRequest('invalid_parameter', messageKey: 'error.bad_request');
        }

        return $parsed;
    }

    /**
     * @param array<string, mixed> $input
     * @return array{
     *   target_type: string,
     *   dormitory_id: string,
     *   category: string,
     *   room_id: int|null,
     *   rule_key: string,
     *   rule_value: string,
     *   description: string,
     *   is_active: bool
     * }
     */
    private function validateRulePayload(array $input): array
    {
        $fields = [];

        $targetType = is_string($input['target_type'] ?? null)
            ? strtolower(trim($input['target_type']))
            : RoomBookingRule::TARGET_TYPE_CATEGORY;
        if (!in_array($targetType, RoomBookingRule::ALLOWED_TARGET_TYPES, true)) {
            $fields['target_type'] = $this->translator->trans('admin.rooms.error.invalid_target_type');
        }

        $dormitoryInput = is_string($input['dormitory_id'] ?? null) || is_int($input['dormitory_id'] ?? null)
            ? trim((string) $input['dormitory_id'])
            : 'all';

        $category = is_string($input['category'] ?? null) ? strtolower(trim($input['category'])) : '';
        $roomId = null;

        if ($targetType === RoomBookingRule::TARGET_TYPE_CATEGORY) {
            if (!in_array($category, CommonRoom::VALID_CATEGORIES, true)) {
                $fields['category'] = $this->translator->trans('admin.rooms.error.invalid_category');
            }
        } elseif ($targetType === RoomBookingRule::TARGET_TYPE_ROOM) {
            $rawRoomId = is_string($input['room_id'] ?? null) || is_int($input['room_id'] ?? null)
                ? trim((string) $input['room_id'])
                : '';
            $parsedRoom = filter_var($rawRoomId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($parsedRoom === false) {
                $fields['room_id'] = $this->translator->trans('admin.rooms.error.invalid_room');
            } else {
                $roomId = $parsedRoom;
            }
        }

        $ruleKey = is_string($input['rule_key'] ?? null) ? trim($input['rule_key']) : '';
        if (!in_array($ruleKey, RoomBookingRule::ALLOWED_RULE_KEYS, true)) {
            $fields['rule_key'] = $this->translator->trans('admin.rooms.error.invalid_rule_key');
        }

        $rawValue = is_string($input['rule_value'] ?? null) || is_int($input['rule_value'] ?? null) || is_float($input['rule_value'] ?? null)
            ? trim((string) $input['rule_value'])
            : '';

        $normalizedValue = '';
        if (!isset($fields['rule_key'])) {
            $valueValidation = $this->validateRuleValue($ruleKey, $rawValue);
            if ($valueValidation['error'] !== null) {
                $fields['rule_value'] = $valueValidation['error'];
            } else {
                $normalizedValue = $valueValidation['value'];
            }
        }

        $rawDescription = is_string($input['description'] ?? null) ? $input['description'] : '';
        if ($this->hasUnsafeControlChars($rawDescription)) {
            $fields['description'] = $this->translator->trans('admin.rooms.error.invalid_text');
        }
        $description = trim($rawDescription);
        if (!isset($fields['description']) && mb_strlen($description, 'UTF-8') > self::MAX_RULE_DESCRIPTION_LENGTH) {
            $fields['description'] = $this->translator->trans('admin.rooms.error.rule_description_length', [
                'max' => self::MAX_RULE_DESCRIPTION_LENGTH,
            ]);
        }

        $rawActive = $input['is_active'] ?? null;
        $isActive = $rawActive === true || $rawActive === 1 || $rawActive === '1' || $rawActive === 'true' || $rawActive === 'on';

        if ($fields !== []) {
            $firstMessage = reset($fields);
            throw HttpException::unprocessableEntity(
                $fields,
                is_string($firstMessage) ? $firstMessage : $this->translator->trans('error.validation_failed'),
            );
        }

        if ($description === '') {
            $description = $this->buildDefaultRuleDescription($ruleKey, $normalizedValue);
        }

        return [
            'target_type' => $targetType,
            'dormitory_id' => $dormitoryInput,
            'category' => $category,
            'room_id' => $roomId,
            'rule_key' => $ruleKey,
            'rule_value' => $normalizedValue,
            'description' => $description,
            'is_active' => $isActive,
        ];
    }

    /**
     * @return array{value: string, error: ?string}
     */
    private function validateRuleValue(string $ruleKey, string $rawValue): array
    {
        if ($rawValue === '' || $this->hasUnsafeControlChars($rawValue)) {
            return [
                'value' => '',
                'error' => $this->translator->trans('admin.rooms.error.invalid_rule_value'),
            ];
        }

        if ($ruleKey === RoomBookingRule::RULE_RESTRICT_TO_RESIDENT_DORMITORY) {
            $lower = strtolower($rawValue);
            if (in_array($lower, ['true', '1', 'yes', 'tak'], true)) {
                return ['value' => 'true', 'error' => null];
            }
            if (in_array($lower, ['false', '0', 'no', 'nie'], true)) {
                return ['value' => 'false', 'error' => null];
            }

            return [
                'value' => '',
                'error' => $this->translator->trans('admin.rooms.error.rule_value_boolean'),
            ];
        }

        if (
            $ruleKey === RoomBookingRule::RULE_MAX_DURATION_HOURS
            || $ruleKey === RoomBookingRule::RULE_MAX_DAILY_HOURS
        ) {
            if (preg_match('/^\d+(?:[.,]\d{1,2})?\z/', $rawValue) !== 1) {
                return [
                    'value' => '',
                    'error' => $this->translator->trans('admin.rooms.error.rule_value_hours'),
                ];
            }
            $numeric = (float) str_replace(',', '.', $rawValue);
            if ($numeric < 0.5 || $numeric > 24.0) {
                return [
                    'value' => '',
                    'error' => $this->translator->trans('admin.rooms.error.rule_value_hours'),
                ];
            }
            $formatted = rtrim(rtrim(number_format($numeric, 2, '.', ''), '0'), '.');

            return ['value' => $formatted, 'error' => null];
        }

        if ($ruleKey === RoomBookingRule::RULE_MAX_WEEKLY_BOOKINGS) {
            $parsed = filter_var($rawValue, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 100]]);
            if ($parsed === false) {
                return [
                    'value' => '',
                    'error' => $this->translator->trans('admin.rooms.error.rule_value_int_range', ['min' => 1, 'max' => 100]),
                ];
            }

            return ['value' => (string) $parsed, 'error' => null];
        }

        if ($ruleKey === RoomBookingRule::RULE_MIN_ADVANCE_MINUTES) {
            $parsed = filter_var($rawValue, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 10080]]);
            if ($parsed === false) {
                return [
                    'value' => '',
                    'error' => $this->translator->trans('admin.rooms.error.rule_value_int_range', ['min' => 0, 'max' => 10080]),
                ];
            }

            return ['value' => (string) $parsed, 'error' => null];
        }

        if ($ruleKey === RoomBookingRule::RULE_MAX_ADVANCE_DAYS) {
            $parsed = filter_var($rawValue, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 365]]);
            if ($parsed === false) {
                return [
                    'value' => '',
                    'error' => $this->translator->trans('admin.rooms.error.rule_value_int_range', ['min' => 1, 'max' => 365]),
                ];
            }

            return ['value' => (string) $parsed, 'error' => null];
        }

        return [
            'value' => '',
            'error' => $this->translator->trans('admin.rooms.error.invalid_rule_key'),
        ];
    }

    /**
     * @return array{0: ?int, 1: ?int, 2: ?string}
     */
    private function resolveRuleTarget(
        Caller $caller,
        string $targetType,
        string $dormitoryInput,
        string $categoryInput,
        ?int $roomIdInput,
        ?int $existingRoomId = null,
    ): array {
        if ($targetType === RoomBookingRule::TARGET_TYPE_ROOM) {
            $room = $roomIdInput !== null ? $this->roomRepository->findById($roomIdInput) : null;
            $isSameExistingRoom = $existingRoomId !== null && $room !== null && $existingRoomId === $room->id();
            if ($room === null || (!$room->isActive() && !$isSameExistingRoom)) {
                $msg = $this->translator->trans('admin.rooms.error.invalid_room');
                throw HttpException::unprocessableEntity(['room_id' => $msg], $msg);
            }

            if (!$this->authorization->can($caller, Authorization::ACTION_ROOM_MANAGE, [
                'dormitoryId' => $room->dormitoryId(),
            ])) {
                throw HttpException::forbidden();
            }

            return [$room->dormitoryId(), $room->id(), null];
        }

        if ($dormitoryInput === '' || strtolower($dormitoryInput) === 'all' || strtolower($dormitoryInput) === 'campus') {
            if ($caller->role !== Caller::ROLE_ADMIN) {
                throw HttpException::forbidden();
            }

            return [null, null, $categoryInput];
        }

        $dormitory = $this->lookupDormitory($dormitoryInput);
        if ($dormitory === null) {
            $msg = $this->translator->trans('admin.rooms.error.invalid_dormitory');
            throw HttpException::unprocessableEntity(['dormitory_id' => $msg], $msg);
        }

        if (!$this->authorization->can($caller, Authorization::ACTION_ROOM_MANAGE, [
            'dormitoryId' => $dormitory->id(),
        ])) {
            throw HttpException::forbidden();
        }

        return [$dormitory->id(), null, $categoryInput];
    }

    private function lookupDormitory(string $identifier): ?Dormitory
    {
        $trimmed = trim($identifier);
        if ($trimmed === '') {
            return null;
        }

        if (ctype_digit($trimmed)) {
            $id = filter_var($trimmed, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

            return $id !== false ? $this->dormitoryRepository->findById($id) : null;
        }

        return $this->dormitoryRepository->findByCode($trimmed);
    }

    private function buildDefaultRuleDescription(string $ruleKey, string $ruleValue): string
    {
        if ($ruleKey === RoomBookingRule::RULE_RESTRICT_TO_RESIDENT_DORMITORY) {
            $key = $ruleValue === 'true'
                ? 'admin.rooms.rule_default_desc.restrict_true'
                : 'admin.rooms.rule_default_desc.restrict_false';

            return mb_substr($this->translator->trans($key), 0, self::MAX_RULE_DESCRIPTION_LENGTH, 'UTF-8');
        }

        $text = $this->translator->trans('admin.rooms.rule_default_desc.' . $ruleKey, [
            'value' => $ruleValue,
        ]);

        return mb_substr($text, 0, self::MAX_RULE_DESCRIPTION_LENGTH, 'UTF-8');
    }

    private function hasUnsafeControlChars(string $value): bool
    {
        if (!mb_check_encoding($value, 'UTF-8')) {
            return true;
        }

        return preg_match('/[\x00-\x1F\x7F]/u', $value) === 1;
    }

    private function rollBackQuietly(): void
    {
        if ($this->connection->inTransaction()) {
            $this->connection->rollBack();
        }
    }
}
