<?php

declare(strict_types=1);

namespace App\Service;

use App\Repository\AuditLogRepository;
use App\Support\CampusClock;
use DateInterval;
use DateTimeImmutable;
use InvalidArgumentException;

/**
 * Database-backed rolling-window authentication & re-authentication rate limiter (Security Bingo A4).
 *
 * Enforces both per-account (dormitory_id + identifier for login, user_id for profile re-auth)
 * and per-IP failure caps persisted in PostgreSQL `auth_audit_logs` so lockouts survive
 * PHP-FPM workers and container restarts.
 */
final class RateLimiter
{
    public const DEFAULT_ACCOUNT_MAX_ATTEMPTS = 5;
    public const DEFAULT_IP_MAX_ATTEMPTS = 20;
    public const DEFAULT_WINDOW_SECONDS = 900; // 15 minutes

    public function __construct(
        private readonly AuditLogRepository $auditLogRepository,
        private readonly CampusClock $clock,
        private readonly int $accountMaxAttempts = self::DEFAULT_ACCOUNT_MAX_ATTEMPTS,
        private readonly int $ipMaxAttempts = self::DEFAULT_IP_MAX_ATTEMPTS,
        private readonly int $windowSeconds = self::DEFAULT_WINDOW_SECONDS,
    ) {
        if ($this->accountMaxAttempts < 1 || $this->ipMaxAttempts < 1 || $this->windowSeconds < 1) {
            throw new InvalidArgumentException('RateLimiter limits and windowSeconds must be positive integers.');
        }
    }

    /**
     * Evaluate whether a login attempt is currently permitted under account and IP limits.
     *
     * @return array{
     *     allowed: bool,
     *     retry_after: int,
     *     scope: ?string,
     *     account_failures: int,
     *     ip_failures: int
     * }
     */
    public function checkLoginAttempt(?int $dormitoryId, string $identifier, string $ipAddress): array
    {
        $now = $this->clock->now();
        $windowStart = $now->sub(new DateInterval('PT' . $this->windowSeconds . 'S'));

        $ipStats = $this->auditLogRepository->getIpLoginFailureWindow(
            $ipAddress,
            $windowStart,
            $this->ipMaxAttempts,
        );

        $trimmedIdentifier = trim($identifier);
        $accountStats = ($dormitoryId !== null && $dormitoryId > 0 && $trimmedIdentifier !== '')
            ? $this->auditLogRepository->getAccountLoginFailureWindow(
                $dormitoryId,
                $trimmedIdentifier,
                $windowStart,
                $this->accountMaxAttempts,
            )
            : ['count' => 0, 'oldest_at' => null];

        $ipBlocked = $ipStats['count'] >= $this->ipMaxAttempts;
        $accountBlocked = $accountStats['count'] >= $this->accountMaxAttempts;

        $ipRetryAfter = $ipBlocked ? $this->computeRetryAfter($ipStats['oldest_at'], $now) : 0;
        $accountRetryAfter = $accountBlocked ? $this->computeRetryAfter($accountStats['oldest_at'], $now) : 0;
        $retryAfter = max($ipRetryAfter, $accountRetryAfter);

        $scope = null;
        if ($accountBlocked && $ipBlocked) {
            $scope = 'both';
        } elseif ($accountBlocked) {
            $scope = 'account';
        } elseif ($ipBlocked) {
            $scope = 'ip';
        }

        return [
            'allowed' => !($accountBlocked || $ipBlocked),
            'retry_after' => $retryAfter,
            'scope' => $scope,
            'account_failures' => $accountStats['count'],
            'ip_failures' => $ipStats['count'],
        ];
    }

    /**
     * Evaluate whether an authenticated profile password re-authentication attempt
     * (password change or account deletion) is permitted under per-user and per-IP limits.
     *
     * @return array{
     *     allowed: bool,
     *     retry_after: int,
     *     scope: ?string,
     *     account_failures: int,
     *     ip_failures: int
     * }
     */
    public function checkReauthAttempt(int $userId, string $ipAddress): array
    {
        $now = $this->clock->now();
        $windowStart = $now->sub(new DateInterval('PT' . $this->windowSeconds . 'S'));

        $ipStats = $this->auditLogRepository->getIpReauthFailureWindow(
            $ipAddress,
            $windowStart,
            $this->ipMaxAttempts,
        );

        $accountStats = $userId > 0
            ? $this->auditLogRepository->getUserReauthFailureWindow(
                $userId,
                $windowStart,
                $this->accountMaxAttempts,
            )
            : ['count' => 0, 'oldest_at' => null];

        $ipBlocked = $ipStats['count'] >= $this->ipMaxAttempts;
        $accountBlocked = $accountStats['count'] >= $this->accountMaxAttempts;

        $ipRetryAfter = $ipBlocked ? $this->computeRetryAfter($ipStats['oldest_at'], $now) : 0;
        $accountRetryAfter = $accountBlocked ? $this->computeRetryAfter($accountStats['oldest_at'], $now) : 0;
        $retryAfter = max($ipRetryAfter, $accountRetryAfter);

        $scope = null;
        if ($accountBlocked && $ipBlocked) {
            $scope = 'both';
        } elseif ($accountBlocked) {
            $scope = 'account';
        } elseif ($ipBlocked) {
            $scope = 'ip';
        }

        return [
            'allowed' => !($accountBlocked || $ipBlocked),
            'retry_after' => $retryAfter,
            'scope' => $scope,
            'account_failures' => $accountStats['count'],
            'ip_failures' => $ipStats['count'],
        ];
    }

    public function accountMaxAttempts(): int
    {
        return $this->accountMaxAttempts;
    }

    public function ipMaxAttempts(): int
    {
        return $this->ipMaxAttempts;
    }

    public function windowSeconds(): int
    {
        return $this->windowSeconds;
    }

    private function computeRetryAfter(?string $oldestAt, DateTimeImmutable $now): int
    {
        if ($oldestAt === null || trim($oldestAt) === '') {
            return $this->windowSeconds;
        }

        $parsed = $this->clock->parseDateTime($oldestAt);
        if ($parsed === null) {
            return $this->windowSeconds;
        }

        $expiresAt = $parsed->add(new DateInterval('PT' . $this->windowSeconds . 'S'));
        $remaining = $expiresAt->getTimestamp() - $now->getTimestamp();

        if ($remaining <= 0 && $expiresAt > $now) {
            return 1;
        }

        return max(1, min($this->windowSeconds, $remaining));
    }
}
