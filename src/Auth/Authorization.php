<?php

declare(strict_types=1);

namespace App\Auth;

/**
 * Pure, default-deny RBAC and resource-ownership policy module.
 *
 * Implements the 4-role permission matrix defined in docs/sections/auth-rbac/permissions.md
 * without performing any database queries or accessing HTTP/session superglobals.
 */
final class Authorization
{
    public const ACTION_AUTH_LOGIN = 'auth.login';
    public const ACTION_AUTH_REGISTER = 'auth.register';
    public const ACTION_AUTH_LOGOUT = 'auth.logout';
    public const ACTION_DASHBOARD_VIEW = 'dashboard.view';
    public const ACTION_DORMITORY_READ = 'dormitory.read';
    public const ACTION_ROOM_READ = 'room.read';
    public const ACTION_ROOM_MANAGE = 'room.manage';
    public const ACTION_RESERVATION_READ = 'reservation.read';
    public const ACTION_RESERVATION_CREATE = 'reservation.create';
    public const ACTION_RESERVATION_CANCEL = 'reservation.cancel';
    public const ACTION_DUTY_READ = 'duty.read';
    public const ACTION_DUTY_COMPLETE = 'duty.complete';
    public const ACTION_DUTY_MANAGE = 'duty.manage';
    public const ACTION_ANNOUNCEMENT_READ = 'announcement.read';
    public const ACTION_ANNOUNCEMENT_PUBLISH = 'announcement.publish';
    public const ACTION_REPORT_CREATE = 'report.create';
    public const ACTION_REPORT_READ = 'report.read';
    public const ACTION_REPORT_UPDATE_STATUS = 'report.update-status';
    public const ACTION_NOTIFICATION_READ = 'notification.read';
    public const ACTION_PROFILE_MANAGE = 'profile.manage';
    public const ACTION_STAFF_MESSAGE_USE = 'staff-message.use';
    public const ACTION_ADMIN_USERS_LIST = 'admin.users.list';
    public const ACTION_ADMIN_USERS_BLOCK = 'admin.users.block';
    public const ACTION_ADMIN_USERS_DELETE = 'admin.users.delete';
    public const ACTION_ADMIN_USERS_CHANGE_ROLE = 'admin.users.change-role';

    /** @var list<string> */
    public const ALL_ACTIONS = [
        self::ACTION_AUTH_LOGIN,
        self::ACTION_AUTH_REGISTER,
        self::ACTION_AUTH_LOGOUT,
        self::ACTION_DASHBOARD_VIEW,
        self::ACTION_DORMITORY_READ,
        self::ACTION_ROOM_READ,
        self::ACTION_ROOM_MANAGE,
        self::ACTION_RESERVATION_READ,
        self::ACTION_RESERVATION_CREATE,
        self::ACTION_RESERVATION_CANCEL,
        self::ACTION_DUTY_READ,
        self::ACTION_DUTY_COMPLETE,
        self::ACTION_DUTY_MANAGE,
        self::ACTION_ANNOUNCEMENT_READ,
        self::ACTION_ANNOUNCEMENT_PUBLISH,
        self::ACTION_REPORT_CREATE,
        self::ACTION_REPORT_READ,
        self::ACTION_REPORT_UPDATE_STATUS,
        self::ACTION_NOTIFICATION_READ,
        self::ACTION_PROFILE_MANAGE,
        self::ACTION_STAFF_MESSAGE_USE,
        self::ACTION_ADMIN_USERS_LIST,
        self::ACTION_ADMIN_USERS_BLOCK,
        self::ACTION_ADMIN_USERS_DELETE,
        self::ACTION_ADMIN_USERS_CHANGE_ROLE,
    ];

    public function isKnownAction(string $action): bool
    {
        return in_array($action, self::ALL_ACTIONS, true);
    }

    /**
     * Evaluate whether an active caller may perform an action on the given resource facts.
     *
     * Canonical $resource keys (matching docs/sections/auth-rbac/permissions.md):
     * - room.manage: ['dormitoryId' => int]
     * - reservation.read / reservation.cancel: ['userId' => int, 'dormitoryId' => int]
     * - reservation.create: ['dormitoryId' => int] (required for administration)
     * - duty.read / duty.complete: ['assignedUserId' => int, 'dormitoryId' => int]
     * - duty.manage: ['dormitoryId' => int]
     * - announcement.read: [] (feed) or ['dormitoryId' => int|null] (null = campus-wide)
     * - announcement.publish: ['dormitoryId' => int|null] (null allowed for admin only)
     * - report.create: [] or ['dormitoryId' => int]
     * - report.read: ['reporterId' => int, 'dormitoryId' => int]
     * - report.update-status: ['dormitoryId' => int]
     * - notification.read: ['userId' => int]
     * - profile.manage: ['userId' => int]
     * - staff-message.use: ['dormitoryId' => int]
     * - admin.users.list: ['dormitoryId' => int] (required for administration)
     * - admin.users.block: ['id' => int, 'role' => string, 'dormitoryId' => int]
     * - admin.users.delete / admin.users.change-role: ['id' => int]
     *
     * @param array<string, mixed> $resource
     */
    public function can(Caller $caller, string $action, array $resource = []): bool
    {
        if (!$caller->isActive()) {
            return false;
        }

        return match ($action) {
            self::ACTION_AUTH_LOGIN,
            self::ACTION_AUTH_REGISTER,
            self::ACTION_AUTH_LOGOUT,
            self::ACTION_DASHBOARD_VIEW,
            self::ACTION_DORMITORY_READ,
            self::ACTION_ROOM_READ => true,

            self::ACTION_ROOM_MANAGE,
            self::ACTION_DUTY_MANAGE,
            self::ACTION_ADMIN_USERS_LIST => $this->canAdministrationDormOrAdmin($caller, $resource),

            self::ACTION_RESERVATION_READ,
            self::ACTION_RESERVATION_CANCEL => $this->canOwnerOrStaffDormOrAdmin($caller, $resource, 'userId'),

            self::ACTION_RESERVATION_CREATE => match ($caller->role) {
                Caller::ROLE_STUDENT, Caller::ROLE_ADMIN => true,
                Caller::ROLE_ADMINISTRATION => $this->matchesDormitory($caller, $resource),
                default => false,
            },

            self::ACTION_DUTY_READ => $this->canOwnerOrStaffDormOrAdmin($caller, $resource, 'assignedUserId'),

            self::ACTION_DUTY_COMPLETE => match ($caller->role) {
                Caller::ROLE_ADMIN => true,
                Caller::ROLE_STUDENT => $this->matchesUser($caller, $resource, 'assignedUserId'),
                Caller::ROLE_ADMINISTRATION => $this->matchesDormitory($caller, $resource),
                default => false,
            },

            self::ACTION_ANNOUNCEMENT_READ => $this->canReadAnnouncement($caller, $resource),

            self::ACTION_ANNOUNCEMENT_PUBLISH => $this->canPublishAnnouncement($caller, $resource),

            self::ACTION_REPORT_CREATE => $this->canCreateReport($caller, $resource),

            self::ACTION_REPORT_READ => $this->canOwnerOrStaffDormOrAdmin($caller, $resource, 'reporterId'),

            self::ACTION_REPORT_UPDATE_STATUS,
            self::ACTION_STAFF_MESSAGE_USE => $this->canStaffDormOrAdmin($caller, $resource),

            self::ACTION_NOTIFICATION_READ,
            self::ACTION_PROFILE_MANAGE => $this->matchesUser($caller, $resource, 'userId'),

            self::ACTION_ADMIN_USERS_BLOCK => $this->canBlockUser($caller, $resource),

            self::ACTION_ADMIN_USERS_DELETE,
            self::ACTION_ADMIN_USERS_CHANGE_ROLE => $caller->role === Caller::ROLE_ADMIN
                && $this->isDifferentPositiveInt($resource['id'] ?? null, $caller->userId),

            default => false,
        };
    }

    /**
     * @param array<string, mixed> $resource
     */
    private function canAdministrationDormOrAdmin(Caller $caller, array $resource): bool
    {
        return match ($caller->role) {
            Caller::ROLE_ADMIN => true,
            Caller::ROLE_ADMINISTRATION => $this->matchesDormitory($caller, $resource),
            default => false,
        };
    }

    /**
     * @param array<string, mixed> $resource
     */
    private function canStaffDormOrAdmin(Caller $caller, array $resource): bool
    {
        return match ($caller->role) {
            Caller::ROLE_ADMIN => true,
            Caller::ROLE_PORTER, Caller::ROLE_ADMINISTRATION => $this->matchesDormitory($caller, $resource),
            default => false,
        };
    }

    /**
     * @param array<string, mixed> $resource
     */
    private function canOwnerOrStaffDormOrAdmin(Caller $caller, array $resource, string $ownerKey): bool
    {
        return match ($caller->role) {
            Caller::ROLE_ADMIN => true,
            Caller::ROLE_STUDENT => $this->matchesUser($caller, $resource, $ownerKey),
            Caller::ROLE_PORTER, Caller::ROLE_ADMINISTRATION => $this->matchesDormitory($caller, $resource),
            default => false,
        };
    }

    /**
     * @param array<string, mixed> $resource
     */
    private function canReadAnnouncement(Caller $caller, array $resource): bool
    {
        if ($resource === []) {
            return true;
        }

        if (!array_key_exists('dormitoryId', $resource)) {
            return false;
        }

        $targetDormitoryId = $resource['dormitoryId'];
        if ($targetDormitoryId === null) {
            return true;
        }

        if ($caller->role === Caller::ROLE_ADMIN) {
            return $this->positiveInt($targetDormitoryId) !== null;
        }

        return $this->matchesDormitory($caller, $resource);
    }

    /**
     * @param array<string, mixed> $resource
     */
    private function canPublishAnnouncement(Caller $caller, array $resource): bool
    {
        if ($caller->role === Caller::ROLE_ADMIN) {
            if ($resource === []) {
                return true;
            }

            if (!array_key_exists('dormitoryId', $resource)) {
                return false;
            }

            $targetDormitoryId = $resource['dormitoryId'];

            return $targetDormitoryId === null || $this->positiveInt($targetDormitoryId) !== null;
        }

        if ($caller->role === Caller::ROLE_ADMINISTRATION) {
            return $this->matchesDormitory($caller, $resource);
        }

        return false;
    }

    /**
     * @param array<string, mixed> $resource
     */
    private function canCreateReport(Caller $caller, array $resource): bool
    {
        if ($resource === []) {
            return true;
        }

        if (!array_key_exists('dormitoryId', $resource)) {
            return false;
        }

        if ($caller->role === Caller::ROLE_ADMIN) {
            return $this->positiveInt($resource['dormitoryId']) !== null;
        }

        return $this->matchesDormitory($caller, $resource);
    }

    /**
     * @param array<string, mixed> $resource
     */
    private function canBlockUser(Caller $caller, array $resource): bool
    {
        if (!$this->isDifferentPositiveInt($resource['id'] ?? null, $caller->userId)) {
            return false;
        }

        if ($caller->role === Caller::ROLE_ADMIN) {
            return true;
        }

        if ($caller->role === Caller::ROLE_ADMINISTRATION) {
            return ($resource['role'] ?? null) === Caller::ROLE_STUDENT
                && $this->matchesDormitory($caller, $resource);
        }

        return false;
    }

    /**
     * @param array<string, mixed> $resource
     */
    private function matchesUser(Caller $caller, array $resource, string $key): bool
    {
        $ownerId = $this->positiveInt($resource[$key] ?? null);

        return $ownerId !== null && $ownerId === $caller->userId;
    }

    /**
     * @param array<string, mixed> $resource
     */
    private function matchesDormitory(Caller $caller, array $resource): bool
    {
        $dormitoryId = $this->positiveInt($resource['dormitoryId'] ?? null);

        return $dormitoryId !== null && $dormitoryId === $caller->dormitoryId;
    }

    private function isDifferentPositiveInt(mixed $value, int $callerId): bool
    {
        $targetId = $this->positiveInt($value);

        return $targetId !== null && $callerId > 0 && $targetId !== $callerId;
    }

    private function positiveInt(mixed $value): ?int
    {
        if (!is_int($value) || $value <= 0) {
            return null;
        }

        return $value;
    }
}
