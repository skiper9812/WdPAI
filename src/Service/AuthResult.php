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

    private function __construct(
        public readonly string $status,
        public readonly ?User $user = null,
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
}
