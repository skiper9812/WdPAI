<?php

declare(strict_types=1);

namespace App\Model;

final class RoomBookingRule
{
    public const RULE_MAX_DURATION_HOURS = 'max_duration_hours';
    public const RULE_MAX_DAILY_HOURS = 'max_daily_hours';
    public const RULE_MAX_WEEKLY_BOOKINGS = 'max_weekly_bookings';
    public const RULE_MIN_ADVANCE_MINUTES = 'min_advance_minutes';
    public const RULE_MAX_ADVANCE_DAYS = 'max_advance_days';
    public const RULE_RESTRICT_TO_RESIDENT_DORMITORY = 'restrict_to_resident_dormitory';

    /** @var list<string> */
    public const ALLOWED_RULE_KEYS = [
        self::RULE_MAX_DURATION_HOURS,
        self::RULE_MAX_DAILY_HOURS,
        self::RULE_MAX_WEEKLY_BOOKINGS,
        self::RULE_MIN_ADVANCE_MINUTES,
        self::RULE_MAX_ADVANCE_DAYS,
        self::RULE_RESTRICT_TO_RESIDENT_DORMITORY,
    ];

    public const TARGET_TYPE_CATEGORY = 'category';
    public const TARGET_TYPE_ROOM = 'room';

    /** @var list<string> */
    public const ALLOWED_TARGET_TYPES = [
        self::TARGET_TYPE_CATEGORY,
        self::TARGET_TYPE_ROOM,
    ];

    public function __construct(
        private readonly int $id,
        private readonly ?int $dormitoryId,
        private readonly ?string $dormitoryCode,
        private readonly ?string $dormitoryName,
        private readonly ?int $roomId,
        private readonly ?string $roomCode,
        private readonly ?string $roomNumber,
        private readonly ?string $roomName,
        private readonly ?string $category,
        private readonly string $ruleKey,
        private readonly string $ruleValue,
        private readonly string $description,
        private readonly bool $isActive,
        private readonly string $createdAt = '',
        private readonly string $updatedAt = '',
    ) {
    }

    public function id(): int
    {
        return $this->id;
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

    public function roomId(): ?int
    {
        return $this->roomId;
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

    public function category(): ?string
    {
        return $this->category;
    }

    public function ruleKey(): string
    {
        return $this->ruleKey;
    }

    public function ruleValue(): string
    {
        return $this->ruleValue;
    }

    public function description(): string
    {
        return $this->description;
    }

    public function isActive(): bool
    {
        return $this->isActive;
    }

    public function createdAt(): string
    {
        return $this->createdAt;
    }

    public function updatedAt(): string
    {
        return $this->updatedAt;
    }

    public function targetType(): string
    {
        return $this->roomId !== null ? self::TARGET_TYPE_ROOM : self::TARGET_TYPE_CATEGORY;
    }

    public function isCampusWide(): bool
    {
        return $this->dormitoryId === null && $this->roomId === null;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'target_type' => $this->targetType(),
            'dormitory_id' => $this->dormitoryId,
            'dormitory_code' => $this->dormitoryCode,
            'dormitory_name' => $this->dormitoryName,
            'room_id' => $this->roomId,
            'room_code' => $this->roomCode,
            'room_number' => $this->roomNumber,
            'room_name' => $this->roomName,
            'category' => $this->category,
            'rule_key' => $this->ruleKey,
            'rule_value' => $this->ruleValue,
            'description' => $this->description,
            'is_active' => $this->isActive,
            'is_campus_wide' => $this->isCampusWide(),
            'created_at' => $this->createdAt,
            'updated_at' => $this->updatedAt,
        ];
    }
}
