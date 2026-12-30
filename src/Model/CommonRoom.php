<?php

declare(strict_types=1);

namespace App\Model;

final class CommonRoom
{
    public const STATUS_AVAILABLE = 'available';
    public const STATUS_FULL = 'full';
    public const STATUS_MAINTENANCE = 'maintenance';

    /** @var list<string> */
    public const VALID_OPERATIONAL_STATUSES = [
        self::STATUS_AVAILABLE,
        self::STATUS_MAINTENANCE,
    ];

    /** @var list<int> */
    public const VALID_SLOT_MINUTES = [30, 60, 90, 120, 180, 240];

    /** @var list<string> */
    public const VALID_CATEGORIES = [
        'laundry',
        'billiards',
        'tabletennis',
        'cinema',
        'boardgames',
        'chillout',
        'study',
        'other',
    ];

    public function __construct(
        private readonly int $id,
        private readonly int $dormitoryId,
        private readonly string $dormitoryCode,
        private readonly string $dormitoryName,
        private readonly string $dormitoryCampus,
        private readonly string $code,
        private readonly string $roomNumber,
        private readonly string $name,
        private readonly string $category,
        private readonly string $location,
        private readonly string $description,
        private readonly int $capacity,
        private readonly int $slotMinutes,
        private readonly string $availabilityStatus,
        private readonly bool $isActive,
        private readonly ?string $photoPath = null,
        private readonly ?string $computedAvailability = null,
        private readonly ?int $freeSlotsCount = null,
        private readonly ?int $totalSlotsCount = null,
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

    public function code(): string
    {
        return $this->code;
    }

    public function roomNumber(): string
    {
        return $this->roomNumber;
    }

    public function name(): string
    {
        return $this->name;
    }

    public function category(): string
    {
        return $this->category;
    }

    public function location(): string
    {
        return $this->location;
    }

    public function description(): string
    {
        return $this->description;
    }

    public function capacity(): int
    {
        return $this->capacity;
    }

    public function slotMinutes(): int
    {
        return $this->slotMinutes;
    }

    public function availabilityStatus(): string
    {
        return $this->availabilityStatus;
    }

    public function isActive(): bool
    {
        return $this->isActive;
    }

    public function photoPath(): ?string
    {
        return $this->photoPath;
    }

    public function computedAvailability(): string
    {
        if ($this->computedAvailability !== null) {
            return $this->computedAvailability;
        }

        return $this->availabilityStatus;
    }

    public function freeSlotsCount(): ?int
    {
        return $this->freeSlotsCount;
    }

    public function totalSlotsCount(): ?int
    {
        return $this->totalSlotsCount;
    }

    public function isBookable(): bool
    {
        return $this->isActive && $this->availabilityStatus === self::STATUS_AVAILABLE;
    }

    public function withAvailability(string $status, int $freeSlotsCount, int $totalSlotsCount): self
    {
        return new self(
            id: $this->id,
            dormitoryId: $this->dormitoryId,
            dormitoryCode: $this->dormitoryCode,
            dormitoryName: $this->dormitoryName,
            dormitoryCampus: $this->dormitoryCampus,
            code: $this->code,
            roomNumber: $this->roomNumber,
            name: $this->name,
            category: $this->category,
            location: $this->location,
            description: $this->description,
            capacity: $this->capacity,
            slotMinutes: $this->slotMinutes,
            availabilityStatus: $this->availabilityStatus,
            isActive: $this->isActive,
            photoPath: $this->photoPath,
            computedAvailability: $status,
            freeSlotsCount: $freeSlotsCount,
            totalSlotsCount: $totalSlotsCount,
        );
    }

    public function withLocalizedDetails(string $name, string $location, string $description): self
    {
        return new self(
            id: $this->id,
            dormitoryId: $this->dormitoryId,
            dormitoryCode: $this->dormitoryCode,
            dormitoryName: $this->dormitoryName,
            dormitoryCampus: $this->dormitoryCampus,
            code: $this->code,
            roomNumber: $this->roomNumber,
            name: $name,
            category: $this->category,
            location: $location,
            description: $description,
            capacity: $this->capacity,
            slotMinutes: $this->slotMinutes,
            availabilityStatus: $this->availabilityStatus,
            isActive: $this->isActive,
            photoPath: $this->photoPath,
            computedAvailability: $this->computedAvailability,
            freeSlotsCount: $this->freeSlotsCount,
            totalSlotsCount: $this->totalSlotsCount,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'dormitory_id' => $this->dormitoryId,
            'dormitory_code' => $this->dormitoryCode,
            'dormitory_name' => $this->dormitoryName,
            'dormitory_campus' => $this->dormitoryCampus,
            'room_number' => $this->roomNumber,
            'name' => $this->name,
            'category' => $this->category,
            'location' => $this->location,
            'description' => $this->description,
            'capacity' => $this->capacity,
            'slot_minutes' => $this->slotMinutes,
            'availability_status' => $this->availabilityStatus,
            'availability' => $this->computedAvailability(),
            'free_slots_count' => $this->freeSlotsCount,
            'total_slots_count' => $this->totalSlotsCount,
            'is_active' => $this->isActive,
            'photo_path' => $this->photoPath,
        ];
    }
}
