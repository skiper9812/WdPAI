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
        private readonly string $passwordHash,
        private readonly string $fullName,
        private readonly ?string $roomNumber,
        private readonly string $role,
        private readonly string $dormitoryCode,
        private readonly string $dormitoryName,
        private readonly string $dormitoryCampus,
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

    public function verifyPassword(string $plainPassword): bool
    {
        return password_verify($plainPassword, $this->passwordHash);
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
        ];
    }
}
