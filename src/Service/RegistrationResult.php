<?php

declare(strict_types=1);

namespace App\Service;

final class RegistrationResult
{
    public const STATUS_SUBMITTED = 'submitted';
    public const STATUS_VALIDATION_FAILED = 'validation_failed';

    /**
     * @param list<string> $invalidFields
     */
    private function __construct(
        public readonly string $status,
        public readonly ?string $errorKey = null,
        public readonly array $invalidFields = [],
    ) {
    }

    public static function submitted(): self
    {
        return new self(self::STATUS_SUBMITTED);
    }

    /**
     * @param list<string> $invalidFields
     */
    public static function validationFailed(string $errorKey, array $invalidFields): self
    {
        return new self(self::STATUS_VALIDATION_FAILED, $errorKey, $invalidFields);
    }

    public function isSubmitted(): bool
    {
        return $this->status === self::STATUS_SUBMITTED;
    }
}
