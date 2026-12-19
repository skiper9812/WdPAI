<?php

declare(strict_types=1);

namespace App\Model;

final class User
{
    public function __construct(
        private readonly int $id,
        private readonly int $dormitoryId,
        private readonly string $identifier,
        private readonly ?string $email,
        private readonly ?string $passwordHash,
        private readonly string $fullName,
        private readonly ?string $roomNumber,
        private readonly string $role,
        private readonly string $dormitoryCode,
        private readonly string $dormitoryName,
        private readonly string $dormitoryCampus,
        private readonly bool $isBlocked = false,
        private readonly ?string $blockedAt = null,
        private readonly ?int $blockedBy = null,
        private readonly ?string $blockedReason = null,
        private readonly ?string $emailVerifiedAt = null,
        private readonly int $sessionVersion = 1,
    ) {
    }

    public function id(): int
    {
        return $this->id;
    }

    public function dormitoryId(): int
    {
        return $this->dormitoryId;
    }

    public function identifier(): string
    {
        return $this->identifier;
    }

    public function email(): ?string
    {
        return $this->email;
    }

    public function fullName(): string
    {
        return $this->fullName;
    }

    public function roomNumber(): ?string
    {
        return $this->roomNumber;
    }

    public function role(): string
    {
        return $this->role;
    }

    public function dormitoryCode(): string
    {
        return $this->dormitoryCode;
    }

    public function dormitoryName(): string
    {
        return $this->dormitoryName;
    }

    public function dormitoryCampus(): string
    {
        return $this->dormitoryCampus;
    }

    public function isBlocked(): bool
    {
        return $this->isBlocked;
    }

    public function blockedAt(): ?string
    {
        return $this->blockedAt;
    }

    public function blockedBy(): ?int
    {
        return $this->blockedBy;
    }

    public function blockedReason(): ?string
    {
        return $this->blockedReason;
    }

    public function emailVerifiedAt(): ?string
    {
        return $this->emailVerifiedAt;
    }

    public function isEmailVerified(): bool
    {
        return $this->emailVerifiedAt !== null && $this->emailVerifiedAt !== '';
    }

    public function sessionVersion(): int
    {
        return $this->sessionVersion;
    }

    public function verifyPassword(string $plainPassword): bool
    {
        if ($this->passwordHash === null || $this->passwordHash === '') {
            return false;
        }

        return password_verify($plainPassword, $this->passwordHash);
    }

    /**
     * @param array<string, mixed> $options
     */
    public function passwordNeedsRehash(string|int|null $algorithm, array $options = []): bool
    {
        if ($this->passwordHash === null || $this->passwordHash === '') {
            return false;
        }

        return password_needs_rehash($this->passwordHash, $algorithm, $options);
    }

    /**
     * Return a copy of this user entity strictly stripped of password_hash.
     */
    public function withoutPasswordHash(): self
    {
        if ($this->passwordHash === null) {
            return $this;
        }

        return new self(
            id: $this->id,
            dormitoryId: $this->dormitoryId,
            identifier: $this->identifier,
            email: $this->email,
            passwordHash: null,
            fullName: $this->fullName,
            roomNumber: $this->roomNumber,
            role: $this->role,
            dormitoryCode: $this->dormitoryCode,
            dormitoryName: $this->dormitoryName,
            dormitoryCampus: $this->dormitoryCampus,
            isBlocked: $this->isBlocked,
            blockedAt: $this->blockedAt,
            blockedBy: $this->blockedBy,
            blockedReason: $this->blockedReason,
            emailVerifiedAt: $this->emailVerifiedAt,
            sessionVersion: $this->sessionVersion,
        );
    }

    public function hasRole(string ...$roles): bool
    {
        return in_array($this->role, $roles, true);
    }

    public function isStaff(): bool
    {
        return $this->hasRole('porter', 'administration', 'admin');
    }

    public function locationLabel(): string
    {
        $dormLabel = $this->dormitoryCode . ' ' . $this->dormitoryName;

        if ($this->roomNumber === null || trim($this->roomNumber) === '') {
            return $dormLabel;
        }

        $room = trim($this->roomNumber);
        $roomLabel = preg_match('/^\d/', $room) === 1 ? 'Pokój ' . $room : $room;

        return $roomLabel . ' • ' . $dormLabel;
    }

    /**
     * Returns only non-sensitive identity/display fields for PHP session storage.
     *
     * @return array<string, int|string|null>
     */
    public function toSessionArray(): array
    {
        return [
            'id' => $this->id,
            'identifier' => $this->identifier,
            'full_name' => $this->fullName,
            'room_number' => $this->roomNumber,
            'role' => $this->role,
            'dormitory_id' => $this->dormitoryId,
            'dormitory_code' => $this->dormitoryCode,
            'dormitory_name' => $this->dormitoryName,
            'dormitory_campus' => $this->dormitoryCampus,
            'location_label' => $this->locationLabel(),
            'session_version' => $this->sessionVersion,
        ];
    }

    /**
     * Redact sensitive password hash if the entity is ever dumped for diagnostics.
     *
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return [
            'id' => $this->id,
            'dormitoryId' => $this->dormitoryId,
            'identifier' => $this->identifier,
            'role' => $this->role,
            'isBlocked' => $this->isBlocked,
            'hasPasswordHash' => $this->passwordHash !== null && $this->passwordHash !== '',
        ];
    }
}
