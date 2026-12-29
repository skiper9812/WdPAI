<?php

declare(strict_types=1);

namespace App\Service;

use App\Model\User;

final class AuthResult
{
    public const STATUS_AUTHENTICATED = 'authenticated';
    public const STATUS_INVALID_CREDENTIALS = 'invalid_credentials';
    public const STATUS_ACCOUNT_BLOCKED = 'account_blocked';
    public const STATUS_EMAIL_UNVERIFIED = 'email_unverified';
    public const STATUS_RATE_LIMITED = 'rate_limited';
    public const STATUS_INVALID_INPUT = 'invalid_input';

    /**
     * @param list<string> $invalidFields
     */
    private function __construct(
        public readonly string $status,
        public readonly ?User $user = null,
        public readonly int $retryAfterSeconds = 0,
        public readonly ?string $errorKey = null,
        public readonly array $invalidFields = [],
    ) {
    }

    public static function authenticated(User $user): self
    {
        return new self(self::STATUS_AUTHENTICATED, $user);
    }

    public static function invalidCredentials(): self
    {
        return new self(self::STATUS_INVALID_CREDENTIALS);
    }

    public static function accountBlocked(): self
    {
        return new self(self::STATUS_ACCOUNT_BLOCKED);
    }

    public static function emailUnverified(): self
    {
        return new self(self::STATUS_EMAIL_UNVERIFIED);
    }

    public static function rateLimited(int $retryAfterSeconds): self
    {
        return new self(
            status: self::STATUS_RATE_LIMITED,
            retryAfterSeconds: max(1, $retryAfterSeconds),
        );
    }

    /**
     * @param list<string> $invalidFields
     */
    public static function invalidInput(string $errorKey, array $invalidFields = []): self
    {
        return new self(
            status: self::STATUS_INVALID_INPUT,
            errorKey: $errorKey,
            invalidFields: $invalidFields,
        );
    }

    public function isAuthenticated(): bool
    {
        return $this->status === self::STATUS_AUTHENTICATED && $this->user !== null;
    }

    public function isBlocked(): bool
    {
        return $this->status === self::STATUS_ACCOUNT_BLOCKED;
    }

    public function isEmailUnverified(): bool
    {
        return $this->status === self::STATUS_EMAIL_UNVERIFIED;
    }

    public function isRateLimited(): bool
    {
        return $this->status === self::STATUS_RATE_LIMITED;
    }

    public function isInvalidInput(): bool
    {
        return $this->status === self::STATUS_INVALID_INPUT;
    }
}
