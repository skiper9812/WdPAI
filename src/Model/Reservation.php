<?php

declare(strict_types=1);

namespace App\Model;

final class Reservation
{
    public const STATUS_CONFIRMED = 'confirmed';
    public const STATUS_CANCELLED = 'cancelled';
    public const STATUS_EXPIRED = 'expired';
    public const STATUS_COMPLETED = 'completed';

    public function __construct(
        private readonly int $id,
        private readonly int $roomId,
        private readonly int $userId,
        private readonly string $startsAt,
        private readonly string $endsAt,
        private readonly string $status,
        private readonly ?string $keyPin = null,
        private readonly string $notes = '',
        private readonly ?string $cancelledAt = null,
        private readonly ?int $cancelledBy = null,
        private readonly ?string $reminderSentAt = null,
        private readonly ?string $createdAt = null,
        private readonly ?string $updatedAt = null,
        private readonly ?string $roomCode = null,
        private readonly ?string $roomNumber = null,
        private readonly ?string $roomName = null,
        private readonly ?string $roomCategory = null,
        private readonly ?int $dormitoryId = null,
        private readonly ?string $dormitoryCode = null,
        private readonly ?string $dormitoryName = null,
        private readonly ?string $userIdentifier = null,
        private readonly ?string $userFullName = null,
        private readonly ?string $userRoomNumber = null,
    ) {
    }

    public function id(): int
    {
        return $this->id;
    }

    public function roomId(): int
    {
        return $this->roomId;
    }

    public function userId(): int
    {
        return $this->userId;
    }

    public function startsAt(): string
    {
        return $this->startsAt;
    }

    public function endsAt(): string
    {
        return $this->endsAt;
    }

    public function status(): string
    {
        return $this->status;
    }

    public function keyPin(): ?string
    {
        return $this->keyPin;
    }

    public function notes(): string
    {
        return $this->notes;
    }

    public function cancelledAt(): ?string
    {
        return $this->cancelledAt;
    }

    public function cancelledBy(): ?int
    {
        return $this->cancelledBy;
    }

    public function reminderSentAt(): ?string
    {
        return $this->reminderSentAt;
    }

    public function createdAt(): ?string
    {
        return $this->createdAt;
    }

    public function updatedAt(): ?string
    {
        return $this->updatedAt;
    }

    public function roomCode(): ?string
    {
        return $this->roomCode;
    }

    public function roomNumber(): ?string
    {
        return $this->roomNumber;
    }

    public function roomName(): ?string
    {
        return $this->roomName;
    }

    public function roomCategory(): ?string
    {
        return $this->roomCategory;
    }

    public function dormitoryId(): ?int
    {
        return $this->dormitoryId;
    }

    public function dormitoryCode(): ?string
    {
        return $this->dormitoryCode;
    }

    public function dormitoryName(): ?string
    {
        return $this->dormitoryName;
    }

    public function userIdentifier(): ?string
    {
        return $this->userIdentifier;
    }

    public function userFullName(): ?string
    {
        return $this->userFullName;
    }

    public function userRoomNumber(): ?string
    {
        return $this->userRoomNumber;
    }

    public function isConfirmed(): bool
    {
        return $this->status === self::STATUS_CONFIRMED;
    }

    public function isCancelled(): bool
    {
        return $this->status === self::STATUS_CANCELLED;
    }

    public function withLocalizedRoomName(string $roomName): self
    {
        return new self(
            id: $this->id,
            roomId: $this->roomId,
            userId: $this->userId,
            startsAt: $this->startsAt,
            endsAt: $this->endsAt,
            status: $this->status,
            keyPin: $this->keyPin,
            notes: $this->notes,
            cancelledAt: $this->cancelledAt,
            cancelledBy: $this->cancelledBy,
            reminderSentAt: $this->reminderSentAt,
            createdAt: $this->createdAt,
            updatedAt: $this->updatedAt,
            roomCode: $this->roomCode,
            roomNumber: $this->roomNumber,
            roomName: $roomName,
            roomCategory: $this->roomCategory,
            dormitoryId: $this->dormitoryId,
            dormitoryCode: $this->dormitoryCode,
            dormitoryName: $this->dormitoryName,
            userIdentifier: $this->userIdentifier,
            userFullName: $this->userFullName,
            userRoomNumber: $this->userRoomNumber,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'room_id' => $this->roomId,
            'room_code' => $this->roomCode,
            'room_number' => $this->roomNumber,
            'room_name' => $this->roomName,
            'room_category' => $this->roomCategory,
            'dormitory_id' => $this->dormitoryId,
            'dormitory_code' => $this->dormitoryCode,
            'dormitory_name' => $this->dormitoryName,
            'user_id' => $this->userId,
            'user_identifier' => $this->userIdentifier,
            'user_full_name' => $this->userFullName,
            'user_room_number' => $this->userRoomNumber,
            'starts_at' => $this->startsAt,
            'ends_at' => $this->endsAt,
            'status' => $this->status,
            'key_pin' => $this->keyPin,
            'notes' => $this->notes,
            'cancelled_at' => $this->cancelledAt,
            'cancelled_by' => $this->cancelledBy,
            'created_at' => $this->createdAt,
        ];
    }
}
