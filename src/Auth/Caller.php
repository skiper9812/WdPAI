<?php

declare(strict_types=1);

namespace App\Auth;

use App\Model\User;

/**
 * Immutable per-request caller identity facts passed into Authorization::can().
 * Loaded from PostgreSQL via AuthService::revalidateSession() — never from client input.
 */
final readonly class Caller
{
    public const ROLE_STUDENT = 'student';
    public const ROLE_PORTER = 'porter';
    public const ROLE_ADMINISTRATION = 'administration';
    public const ROLE_ADMIN = 'admin';

    /** @var list<string> */
    public const CANONICAL_ROLES = [
        self::ROLE_STUDENT,
        self::ROLE_PORTER,
        self::ROLE_ADMINISTRATION,
        self::ROLE_ADMIN,
    ];

    public function __construct(
        public int $userId,
        public string $role,
        public int $dormitoryId,
        public bool $isBlocked = false,
    ) {
    }

    public static function fromUser(User $user): self
    {
        return new self(
            userId: $user->id(),
            role: $user->role(),
            dormitoryId: $user->dormitoryId(),
            isBlocked: $user->isBlocked(),
        );
    }

    public function isCanonicalRole(): bool
    {
        return in_array($this->role, self::CANONICAL_ROLES, true);
    }

    public function isActive(): bool
    {
        return !$this->isBlocked
            && $this->userId > 0
            && $this->dormitoryId > 0
            && $this->isCanonicalRole();
    }

    public function hasRole(string ...$roles): bool
    {
        return in_array($this->role, $roles, true);
    }

    public function isStaff(): bool
    {
        return $this->hasRole(
            self::ROLE_PORTER,
            self::ROLE_ADMINISTRATION,
            self::ROLE_ADMIN,
        );
    }
}
