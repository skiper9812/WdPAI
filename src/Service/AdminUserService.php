<?php

declare(strict_types=1);

namespace App\Service;

use App\Auth\Authorization;
use App\Auth\Caller;
use App\Http\HttpException;
use App\Model\Dormitory;
use App\Model\User;
use App\Repository\AuditLogRepository;
use App\Repository\DormitoryRepository;
use App\Repository\UserRepository;
use App\Support\LogSanitizer;
use PDO;
use PDOException;
use Throwable;

final class AdminUserService
{
    public const DEFAULT_PAGE_SIZE = 10;
    public const MAX_PAGE_SIZE = 50;
    public const MAX_SEARCH_LENGTH = 100;
    public const MAX_BLOCK_REASON_LENGTH = 255;

    /** @var list<string> */
    public const ALLOWED_STATUS_FILTERS = ['all', 'active', 'blocked'];

    public function __construct(
        private readonly PDO $connection,
        private readonly UserRepository $userRepository,
        private readonly DormitoryRepository $dormitoryRepository,
        private readonly Authorization $authorization,
        private readonly Translator $translator,
        private readonly AuditLogRepository $auditLogRepository,
    ) {
    }

    /**
     * List users scoped to the caller's RBAC boundaries.
     *
     * - `administration`: strictly scoped to own dormitory AND `student` accounts only.
     * - `admin`: campus-wide across DS-1..DS-4 and all roles.
     *
     * @return array{
     *   items: list<array<string, mixed>>,
     *   meta: array{
     *     total: int,
     *     page: int,
     *     per_page: int,
     *     total_pages: int,
     *     summary: array{total: int, active: int, blocked: int},
     *     scope_dormitory_id: int|null,
     *     scope_role: string|null,
     *     is_global_admin: bool
     *   }
     * }
     */
    public function listUsers(
        Caller $caller,
        ?string $dormitoryFilter = null,
        ?string $roleFilter = null,
        ?string $statusFilter = 'all',
        ?string $search = null,
        int $page = 1,
        int $perPage = self::DEFAULT_PAGE_SIZE,
    ): array {
        $isGlobalAdmin = $caller->role === Caller::ROLE_ADMIN;

        $listResource = $isGlobalAdmin ? [] : ['dormitoryId' => $caller->dormitoryId];
        if (!$this->authorization->can($caller, Authorization::ACTION_ADMIN_USERS_LIST, $listResource)) {
            throw HttpException::forbidden();
        }

        $scopedDormitoryId = $this->resolveDormitoryFilter($caller, $dormitoryFilter, $isGlobalAdmin);
        $scopedRole = $this->resolveRoleFilter($caller, $roleFilter, $isGlobalAdmin);
        $isBlocked = $this->resolveStatusFilter($statusFilter);
        $normalizedSearch = $this->normalizeSearch($search);

        $safePerPage = max(1, min(self::MAX_PAGE_SIZE, $perPage));
        $safePage = max(1, $page);

        $summaryDormitoryId = $isGlobalAdmin ? null : $caller->dormitoryId;
        $summaryRole = $isGlobalAdmin ? null : Caller::ROLE_STUDENT;
        $summary = $this->userRepository->getAdminSummaryCounts($summaryDormitoryId, $summaryRole);

        $total = $this->userRepository->countFilteredForAdmin(
            dormitoryId: $scopedDormitoryId,
            role: $scopedRole,
            isBlocked: $isBlocked,
            search: $normalizedSearch,
        );

        $totalPages = max(1, (int) ceil($total / $safePerPage));
        if ($safePage > $totalPages) {
            $safePage = $totalPages;
        }
        $offset = ($safePage - 1) * $safePerPage;

        $users = $this->userRepository->listForAdmin(
            dormitoryId: $scopedDormitoryId,
            role: $scopedRole,
            isBlocked: $isBlocked,
            search: $normalizedSearch,
            limit: $safePerPage,
            offset: $offset,
        );

        return [
            'items' => array_map(
                fn (User $user): array => $this->serializeUser($user, $caller),
                $users,
            ),
            'meta' => [
                'total' => $total,
                'page' => $safePage,
                'per_page' => $safePerPage,
                'total_pages' => $totalPages,
                'summary' => $summary,
                'scope_dormitory_id' => $summaryDormitoryId,
                'scope_role' => $summaryRole,
                'is_global_admin' => $isGlobalAdmin,
            ],
        ];
    }

    /**
     * List dormitories visible to the caller in the admin filter bar.
     *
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
     * Block or unblock a user account inside a transaction, incrementing session_version
     * so active sessions are immediately evicted on the next request.
     *
     * @return array<string, mixed>
     */
    public function setUserBlocked(
        Caller $caller,
        int $targetUserId,
        bool $isBlocked,
        ?string $reason,
        string $ipAddress,
        string $userAgent,
    ): array {
        if ($targetUserId <= 0) {
            throw HttpException::badRequest('invalid_parameter', messageKey: 'error.invalid_path_param');
        }

        if (!$caller->hasRole(Caller::ROLE_ADMIN, Caller::ROLE_ADMINISTRATION)) {
            throw HttpException::forbidden();
        }

        if ($targetUserId === $caller->userId) {
            throw HttpException::forbidden(
                'self_action_forbidden',
                messageKey: 'admin.users.error.self_action',
            );
        }

        $this->connection->beginTransaction();
        try {
            $activeAdminIds = $caller->role === Caller::ROLE_ADMIN
                ? $this->userRepository->lockActiveAdminIds()
                : [];
            $target = $this->userRepository->findForAdminById($targetUserId, forUpdate: true);
            if ($target === null) {
                throw HttpException::notFound(messageKey: 'admin.users.error.not_found');
            }

            $canBlock = $this->authorization->can($caller, Authorization::ACTION_ADMIN_USERS_BLOCK, [
                'id' => $target->id(),
                'role' => $target->role(),
                'dormitoryId' => $target->dormitoryId(),
            ]);
            if (!$canBlock) {
                throw HttpException::forbidden();
            }

            $normalizedReason = null;
            if ($isBlocked && $reason !== null) {
                if (str_contains($reason, "\0") || !mb_check_encoding($reason, 'UTF-8')) {
                    throw HttpException::unprocessableEntity(
                        ['reason' => $this->translator->trans('admin.users.error.reason_invalid')],
                        $this->translator->trans('admin.users.error.reason_invalid'),
                    );
                }

                $trimmedReason = trim($reason);
                if ($trimmedReason !== '') {
                    if (mb_strlen($trimmedReason, 'UTF-8') > self::MAX_BLOCK_REASON_LENGTH) {
                        $message = $this->translator->trans('admin.users.error.reason_too_long', [
                            'max' => self::MAX_BLOCK_REASON_LENGTH,
                        ]);
                        throw HttpException::unprocessableEntity(['reason' => $message], $message);
                    }

                    $normalizedReason = $trimmedReason;
                }
            }

            if (
                $isBlocked
                && !$target->isBlocked()
                && $target->role() === Caller::ROLE_ADMIN
                && $target->isEmailVerified()
                && count($activeAdminIds) <= 1
                && in_array($target->id(), $activeAdminIds, true)
            ) {
                throw HttpException::conflict(
                    'last_admin',
                    messageKey: 'admin.users.error.last_admin_block',
                );
            }

            $updated = $this->userRepository->setBlockedState(
                id: $target->id(),
                isBlocked: $isBlocked,
                blockedBy: $isBlocked ? $caller->userId : null,
                blockedReason: $isBlocked ? $normalizedReason : null,
            );
            if ($updated === null) {
                throw HttpException::notFound(messageKey: 'admin.users.error.not_found');
            }

            $eventType = $isBlocked
                ? AuditLogRepository::EVENT_ADMIN_USER_BLOCKED
                : AuditLogRepository::EVENT_ADMIN_USER_UNBLOCKED;
            $details = $isBlocked
                ? ($normalizedReason !== null ? 'reason: ' . $normalizedReason : 'blocked without reason')
                : 'unblocked';

            $this->auditLogRepository->record(
                eventType: $eventType,
                ipAddress: $ipAddress,
                userId: $updated->id(),
                actorUserId: $caller->userId,
                dormitoryId: $updated->dormitoryId(),
                identifierAttempted: $updated->identifier(),
                userAgent: $userAgent,
                details: LogSanitizer::redactAndSanitize($details, 255),
            );

            $this->connection->commit();

            return $this->serializeUser($updated, $caller);
        } catch (Throwable $exception) {
            if ($this->connection->inTransaction()) {
                $this->connection->rollBack();
            }

            throw $exception;
        }
    }

    /**
     * Change a user's role (admin only, non-self) inside a transaction.
     *
     * @return array<string, mixed>
     */
    public function changeUserRole(
        Caller $caller,
        int $targetUserId,
        string $newRole,
        string $ipAddress,
        string $userAgent,
    ): array {
        if ($targetUserId <= 0) {
            throw HttpException::badRequest('invalid_parameter', messageKey: 'error.invalid_path_param');
        }

        if (!$this->authorization->can($caller, Authorization::ACTION_ADMIN_USERS_CHANGE_ROLE, ['id' => $targetUserId])) {
            throw HttpException::forbidden(
                $caller->role === Caller::ROLE_ADMIN && $targetUserId === $caller->userId
                    ? 'self_action_forbidden'
                    : 'forbidden',
                messageKey: $caller->role === Caller::ROLE_ADMIN && $targetUserId === $caller->userId
                    ? 'admin.users.error.self_action'
                    : 'error.forbidden',
            );
        }

        $normalizedRole = strtolower(trim($newRole));
        if (!in_array($normalizedRole, Caller::CANONICAL_ROLES, true)) {
            $message = $this->translator->trans('admin.users.error.invalid_role');
            throw HttpException::unprocessableEntity(['role' => $message], $message);
        }

        $this->connection->beginTransaction();
        try {
            $activeAdminIds = $caller->role === Caller::ROLE_ADMIN
                ? $this->userRepository->lockActiveAdminIds()
                : [];
            $target = $this->userRepository->findForAdminById($targetUserId, forUpdate: true);
            if ($target === null) {
                throw HttpException::notFound(messageKey: 'admin.users.error.not_found');
            }

            $oldRole = $target->role();
            if ($oldRole === $normalizedRole) {
                $this->connection->commit();

                return $this->serializeUser($target, $caller);
            }

            if (
                $oldRole === Caller::ROLE_ADMIN
                && $normalizedRole !== Caller::ROLE_ADMIN
                && !$target->isBlocked()
                && $target->isEmailVerified()
                && count($activeAdminIds) <= 1
                && in_array($target->id(), $activeAdminIds, true)
            ) {
                throw HttpException::conflict(
                    'last_admin',
                    messageKey: 'admin.users.error.last_admin_role',
                );
            }

            $updated = $this->userRepository->updateRoleById($target->id(), $normalizedRole);
            if ($updated === null) {
                throw HttpException::notFound(messageKey: 'admin.users.error.not_found');
            }

            $this->auditLogRepository->record(
                eventType: AuditLogRepository::EVENT_ADMIN_USER_ROLE_CHANGED,
                ipAddress: $ipAddress,
                userId: $updated->id(),
                actorUserId: $caller->userId,
                dormitoryId: $updated->dormitoryId(),
                identifierAttempted: $updated->identifier(),
                userAgent: $userAgent,
                details: sprintf('role: %s -> %s', $oldRole, $normalizedRole),
            );

            $this->connection->commit();

            return $this->serializeUser($updated, $caller);
        } catch (Throwable $exception) {
            if ($this->connection->inTransaction()) {
                $this->connection->rollBack();
            }

            throw $exception;
        }
    }

    /**
     * Permanently delete a user account (admin only, non-self) inside a transaction.
     */
    public function deleteUser(
        Caller $caller,
        int $targetUserId,
        string $ipAddress,
        string $userAgent,
    ): void {
        if ($targetUserId <= 0) {
            throw HttpException::badRequest('invalid_parameter', messageKey: 'error.invalid_path_param');
        }

        if (!$this->authorization->can($caller, Authorization::ACTION_ADMIN_USERS_DELETE, ['id' => $targetUserId])) {
            throw HttpException::forbidden(
                $caller->role === Caller::ROLE_ADMIN && $targetUserId === $caller->userId
                    ? 'self_action_forbidden'
                    : 'forbidden',
                messageKey: $caller->role === Caller::ROLE_ADMIN && $targetUserId === $caller->userId
                    ? 'admin.users.error.self_action'
                    : 'error.forbidden',
            );
        }

        $this->connection->beginTransaction();
        try {
            $activeAdminIds = $caller->role === Caller::ROLE_ADMIN
                ? $this->userRepository->lockActiveAdminIds()
                : [];
            $target = $this->userRepository->findForAdminById($targetUserId, forUpdate: true);
            if ($target === null) {
                throw HttpException::notFound(messageKey: 'admin.users.error.not_found');
            }

            if (
                $target->role() === Caller::ROLE_ADMIN
                && !$target->isBlocked()
                && $target->isEmailVerified()
                && count($activeAdminIds) <= 1
                && in_array($target->id(), $activeAdminIds, true)
            ) {
                throw HttpException::conflict(
                    'last_admin',
                    messageKey: 'admin.users.error.last_admin_delete',
                );
            }

            $deleted = $this->userRepository->deleteById($target->id());
            if (!$deleted) {
                throw HttpException::notFound(messageKey: 'admin.users.error.not_found');
            }

            $this->auditLogRepository->record(
                eventType: AuditLogRepository::EVENT_ADMIN_USER_DELETED,
                ipAddress: $ipAddress,
                userId: null,
                actorUserId: $caller->userId,
                dormitoryId: $target->dormitoryId(),
                identifierAttempted: $target->identifier(),
                userAgent: $userAgent,
                details: 'deleted_role: ' . $target->role(),
            );

            $this->connection->commit();
        } catch (PDOException $exception) {
            if ($this->connection->inTransaction()) {
                $this->connection->rollBack();
            }

            if ($exception->getCode() === '23503') {
                throw HttpException::conflict(
                    'fk_conflict',
                    messageKey: 'admin.users.error.fk_conflict',
                );
            }

            throw $exception;
        } catch (Throwable $exception) {
            if ($this->connection->inTransaction()) {
                $this->connection->rollBack();
            }

            throw $exception;
        }
    }

    /**
     * Build a safe API/view representation omitting password_hash and all auth token hashes.
     *
     * @return array<string, mixed>
     */
    private function serializeUser(User $user, Caller $caller): array
    {
        return [
            'id' => $user->id(),
            'identifier' => $user->identifier(),
            'full_name' => $user->fullName(),
            'email' => $user->email(),
            'room_number' => $user->roomNumber(),
            'role' => $user->role(),
            'role_label' => $this->translator->trans('role.' . $user->role()),
            'dormitory_id' => $user->dormitoryId(),
            'dormitory_code' => $user->dormitoryCode(),
            'dormitory_name' => $user->dormitoryName(),
            'dormitory_campus' => $user->dormitoryCampus(),
            'is_blocked' => $user->isBlocked(),
            'blocked_at' => $user->blockedAt(),
            'blocked_by' => $caller->role === Caller::ROLE_ADMIN ? $user->blockedBy() : null,
            'blocked_reason' => $user->blockedReason(),
            'email_verified' => $user->isEmailVerified(),
            'is_self' => $user->id() === $caller->userId,
            'can_block' => $this->authorization->can($caller, Authorization::ACTION_ADMIN_USERS_BLOCK, [
                'id' => $user->id(),
                'role' => $user->role(),
                'dormitoryId' => $user->dormitoryId(),
            ]),
            'can_change_role' => $this->authorization->can($caller, Authorization::ACTION_ADMIN_USERS_CHANGE_ROLE, [
                'id' => $user->id(),
            ]),
            'can_delete' => $this->authorization->can($caller, Authorization::ACTION_ADMIN_USERS_DELETE, [
                'id' => $user->id(),
            ]),
        ];
    }

    private function resolveDormitoryFilter(Caller $caller, ?string $dormitoryFilter, bool $isGlobalAdmin): ?int
    {
        $trimmed = $dormitoryFilter !== null ? trim($dormitoryFilter) : '';
        if ($trimmed === '' || strtolower($trimmed) === 'all') {
            return $isGlobalAdmin ? null : $caller->dormitoryId;
        }

        if (str_contains($trimmed, "\0") || !mb_check_encoding($trimmed, 'UTF-8')) {
            throw HttpException::badRequest('invalid_parameter', messageKey: 'error.invalid_query_param');
        }

        $dormitory = ctype_digit($trimmed)
            ? $this->dormitoryRepository->findById((int) $trimmed)
            : $this->dormitoryRepository->findByCode($trimmed);

        if ($dormitory === null) {
            if (!$isGlobalAdmin) {
                throw HttpException::forbidden();
            }

            throw HttpException::badRequest('invalid_parameter', messageKey: 'error.invalid_query_param');
        }

        if (!$isGlobalAdmin && $dormitory->id() !== $caller->dormitoryId) {
            throw HttpException::forbidden();
        }

        return $dormitory->id();
    }

    private function resolveRoleFilter(Caller $caller, ?string $roleFilter, bool $isGlobalAdmin): ?string
    {
        $trimmed = $roleFilter !== null ? strtolower(trim($roleFilter)) : '';
        if ($trimmed === '' || $trimmed === 'all') {
            return $isGlobalAdmin ? null : Caller::ROLE_STUDENT;
        }

        if (!in_array($trimmed, Caller::CANONICAL_ROLES, true)) {
            throw HttpException::badRequest('invalid_parameter', messageKey: 'error.invalid_query_param');
        }

        if (!$isGlobalAdmin && $trimmed !== Caller::ROLE_STUDENT) {
            throw HttpException::forbidden();
        }

        return $trimmed;
    }

    private function resolveStatusFilter(?string $statusFilter): ?bool
    {
        $trimmed = $statusFilter !== null ? strtolower(trim($statusFilter)) : 'all';

        return match ($trimmed) {
            '', 'all' => null,
            'active' => false,
            'blocked' => true,
            default => throw HttpException::badRequest('invalid_parameter', messageKey: 'error.invalid_query_param'),
        };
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
}
