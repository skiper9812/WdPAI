<?php

declare(strict_types=1);

namespace App\Repository;

use App\Support\LogSanitizer;
use DateTimeImmutable;
use InvalidArgumentException;
use PDO;

/**
 * Persists and queries secret-free authentication & moderation audit events
 * in PostgreSQL `auth_audit_logs` (Security Bingo A4 & E5).
 */
final class AuditLogRepository extends Repository
{
    public const EVENT_LOGIN_SUCCESS = 'login_success';
    public const EVENT_LOGIN_FAILED = 'login_failed';
    public const EVENT_LOGIN_BLOCKED = 'login_blocked';
    public const EVENT_LOGIN_UNVERIFIED = 'login_unverified';
    public const EVENT_LOGIN_RATE_LIMITED = 'login_rate_limited';
    public const EVENT_LOGIN_INPUT_REJECTED = 'login_input_rejected';
    public const EVENT_LOGOUT = 'logout';
    public const EVENT_PASSWORD_RESET_REQUESTED = 'password_reset_requested';
    public const EVENT_PASSWORD_RESET_COMPLETED = 'password_reset_completed';
    public const EVENT_MAGIC_LOGIN_REQUESTED = 'magic_login_requested';
    public const EVENT_MAGIC_LOGIN_COMPLETED = 'magic_login_completed';
    public const EVENT_PASSWORD_CHANGED = 'password_changed';
    public const EVENT_ACCOUNT_SELF_DELETED = 'account_self_deleted';
    public const EVENT_PROFILE_REAUTH_FAILED = 'profile_reauth_failed';
    public const EVENT_ADMIN_USER_BLOCKED = 'admin_user_blocked';
    public const EVENT_ADMIN_USER_UNBLOCKED = 'admin_user_unblocked';
    public const EVENT_ADMIN_USER_ROLE_CHANGED = 'admin_user_role_changed';
    public const EVENT_ADMIN_USER_DELETED = 'admin_user_deleted';

    /** @var list<string> */
    public const ALLOWED_EVENT_TYPES = [
        self::EVENT_LOGIN_SUCCESS,
        self::EVENT_LOGIN_FAILED,
        self::EVENT_LOGIN_BLOCKED,
        self::EVENT_LOGIN_UNVERIFIED,
        self::EVENT_LOGIN_RATE_LIMITED,
        self::EVENT_LOGIN_INPUT_REJECTED,
        self::EVENT_LOGOUT,
        self::EVENT_PASSWORD_RESET_REQUESTED,
        self::EVENT_PASSWORD_RESET_COMPLETED,
        self::EVENT_MAGIC_LOGIN_REQUESTED,
        self::EVENT_MAGIC_LOGIN_COMPLETED,
        self::EVENT_PASSWORD_CHANGED,
        self::EVENT_ACCOUNT_SELF_DELETED,
        self::EVENT_PROFILE_REAUTH_FAILED,
        self::EVENT_ADMIN_USER_BLOCKED,
        self::EVENT_ADMIN_USER_UNBLOCKED,
        self::EVENT_ADMIN_USER_ROLE_CHANGED,
        self::EVENT_ADMIN_USER_DELETED,
    ];

    private const MAX_IDENTIFIER_LENGTH = 64;
    private const MAX_IP_LENGTH = 45;
    private const MAX_USER_AGENT_LENGTH = 255;
    private const MAX_DETAILS_LENGTH = 255;

    /**
     * Record a secret-free authentication or moderation audit event.
     *
     * Invalid/non-existent user_id, actor_user_id, or dormitory_id values resolve safely
     * to NULL via scalar PK lookup so audit inserts never fail with FK violations on bogus input.
     */
    public function record(
        string $eventType,
        string $ipAddress,
        ?int $userId = null,
        ?int $actorUserId = null,
        ?int $dormitoryId = null,
        ?string $identifierAttempted = null,
        string $userAgent = '',
        string $details = '',
        ?DateTimeImmutable $createdAt = null,
    ): int {
        if (!in_array($eventType, self::ALLOWED_EVENT_TYPES, true)) {
            throw new InvalidArgumentException('Unsupported auth audit event type: ' . $eventType);
        }

        $safeIp = $this->normalizeIp($ipAddress);
        $safeIdentifier = $this->normalizeOptionalIdentifier($identifierAttempted);
        $safeUserAgent = LogSanitizer::redactAndSanitize($userAgent, self::MAX_USER_AGENT_LENGTH);
        $safeDetails = LogSanitizer::redactAndSanitize($details, self::MAX_DETAILS_LENGTH);

        $safeUserId = ($userId !== null && $userId > 0) ? $userId : null;
        $safeActorUserId = ($actorUserId !== null && $actorUserId > 0) ? $actorUserId : null;
        $safeDormitoryId = ($dormitoryId !== null && $dormitoryId > 0) ? $dormitoryId : null;

        if ($createdAt !== null) {
            $statement = $this->connection->prepare(
                'INSERT INTO auth_audit_logs (
                    user_id,
                    actor_user_id,
                    dormitory_id,
                    event_type,
                    identifier_attempted,
                    ip_address,
                    user_agent,
                    details,
                    created_at
                ) VALUES (
                    (SELECT id FROM users WHERE id = :user_id),
                    (SELECT id FROM users WHERE id = :actor_user_id),
                    (SELECT id FROM dormitories WHERE id = :dormitory_id),
                    :event_type,
                    :identifier_attempted,
                    :ip_address,
                    :user_agent,
                    :details,
                    CAST(:created_at AS TIMESTAMPTZ)
                )
                RETURNING id',
            );
            $statement->bindValue(':created_at', $createdAt->format('Y-m-d H:i:s.uP'), PDO::PARAM_STR);
        } else {
            $statement = $this->connection->prepare(
                'INSERT INTO auth_audit_logs (
                    user_id,
                    actor_user_id,
                    dormitory_id,
                    event_type,
                    identifier_attempted,
                    ip_address,
                    user_agent,
                    details
                ) VALUES (
                    (SELECT id FROM users WHERE id = :user_id),
                    (SELECT id FROM users WHERE id = :actor_user_id),
                    (SELECT id FROM dormitories WHERE id = :dormitory_id),
                    :event_type,
                    :identifier_attempted,
                    :ip_address,
                    :user_agent,
                    :details
                )
                RETURNING id',
            );
        }

        $statement->bindValue(':user_id', $safeUserId, $safeUserId === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
        $statement->bindValue(
            ':actor_user_id',
            $safeActorUserId,
            $safeActorUserId === null ? PDO::PARAM_NULL : PDO::PARAM_INT,
        );
        $statement->bindValue(
            ':dormitory_id',
            $safeDormitoryId,
            $safeDormitoryId === null ? PDO::PARAM_NULL : PDO::PARAM_INT,
        );
        $statement->bindValue(':event_type', $eventType, PDO::PARAM_STR);
        $statement->bindValue(
            ':identifier_attempted',
            $safeIdentifier,
            $safeIdentifier === null ? PDO::PARAM_NULL : PDO::PARAM_STR,
        );
        $statement->bindValue(':ip_address', $safeIp, PDO::PARAM_STR);
        $statement->bindValue(':user_agent', $safeUserAgent, PDO::PARAM_STR);
        $statement->bindValue(':details', $safeDetails, PDO::PARAM_STR);
        $statement->execute();

        return (int) $statement->fetchColumn();
    }

    /**
     * Count recent failed login attempts for a specific (dormitory_id, identifier) pair
     * after the latest successful login in the active rolling window, plus the oldest
     * counted failure timestamp (used to calculate Retry-After).
     *
     * @return array{count: int, oldest_at: ?string}
     */
    public function getAccountLoginFailureWindow(
        int $dormitoryId,
        string $identifier,
        DateTimeImmutable $windowStart,
        int $limit,
    ): array {
        $safeIdentifier = $this->normalizeOptionalIdentifier($identifier);
        if ($dormitoryId <= 0 || $safeIdentifier === null || $limit <= 0) {
            return ['count' => 0, 'oldest_at' => null];
        }

        $windowStartFormatted = $windowStart->format('Y-m-d H:i:s.uP');

        $statement = $this->connection->prepare(
            "WITH last_success AS (
                SELECT created_at, id
                FROM auth_audit_logs
                WHERE dormitory_id = :dormitory_id_s
                  AND identifier_attempted IS NOT NULL
                  AND LOWER(identifier_attempted) = LOWER(:identifier_s)
                  AND event_type = 'login_success'
                  AND created_at >= CAST(:window_start_s AS TIMESTAMPTZ)
                ORDER BY created_at DESC, id DESC
                LIMIT 1
            ),
            recent_failures AS (
                SELECT a.created_at
                FROM auth_audit_logs a
                LEFT JOIN last_success ls ON TRUE
                WHERE a.dormitory_id = :dormitory_id_f
                  AND a.identifier_attempted IS NOT NULL
                  AND LOWER(a.identifier_attempted) = LOWER(:identifier_f)
                  AND a.event_type IN ('login_failed', 'login_blocked', 'login_unverified')
                  AND a.created_at >= CAST(:window_start_f AS TIMESTAMPTZ)
                  AND (
                      ls.id IS NULL
                      OR (a.created_at, a.id) > (ls.created_at, ls.id)
                  )
                ORDER BY a.created_at DESC, a.id DESC
                LIMIT :limit_cap
            )
            SELECT
                COUNT(*)::INT AS failure_count,
                MIN(created_at) AS oldest_counted_at
            FROM recent_failures",
        );

        $statement->bindValue(':dormitory_id_s', $dormitoryId, PDO::PARAM_INT);
        $statement->bindValue(':identifier_s', $safeIdentifier, PDO::PARAM_STR);
        $statement->bindValue(':window_start_s', $windowStartFormatted, PDO::PARAM_STR);
        $statement->bindValue(':dormitory_id_f', $dormitoryId, PDO::PARAM_INT);
        $statement->bindValue(':identifier_f', $safeIdentifier, PDO::PARAM_STR);
        $statement->bindValue(':window_start_f', $windowStartFormatted, PDO::PARAM_STR);
        $statement->bindValue(':limit_cap', $limit, PDO::PARAM_INT);
        $statement->execute();

        $row = $statement->fetch();
        if (!is_array($row)) {
            return ['count' => 0, 'oldest_at' => null];
        }

        return [
            'count' => (int) ($row['failure_count'] ?? 0),
            'oldest_at' => isset($row['oldest_counted_at']) && $row['oldest_counted_at'] !== null
                ? (string) $row['oldest_counted_at']
                : null,
        ];
    }

    /**
     * Count recent failed/rejected login attempts from an IP address in the active rolling window,
     * plus the oldest counted failure timestamp (used to calculate Retry-After).
     *
     * Not reset by single successful logins so credential stuffing across accounts stays throttled.
     *
     * @return array{count: int, oldest_at: ?string}
     */
    public function getIpLoginFailureWindow(
        string $ipAddress,
        DateTimeImmutable $windowStart,
        int $limit,
    ): array {
        if ($limit <= 0) {
            return ['count' => 0, 'oldest_at' => null];
        }

        $safeIp = $this->normalizeIp($ipAddress);
        $windowStartFormatted = $windowStart->format('Y-m-d H:i:s.uP');

        $statement = $this->connection->prepare(
            "WITH recent_failures AS (
                SELECT created_at
                FROM auth_audit_logs
                WHERE ip_address = :ip_address
                  AND event_type IN ('login_failed', 'login_blocked', 'login_unverified', 'login_input_rejected')
                  AND created_at >= CAST(:window_start AS TIMESTAMPTZ)
                ORDER BY created_at DESC, id DESC
                LIMIT :limit_cap
            )
            SELECT
                COUNT(*)::INT AS failure_count,
                MIN(created_at) AS oldest_counted_at
            FROM recent_failures",
        );

        $statement->bindValue(':ip_address', $safeIp, PDO::PARAM_STR);
        $statement->bindValue(':window_start', $windowStartFormatted, PDO::PARAM_STR);
        $statement->bindValue(':limit_cap', $limit, PDO::PARAM_INT);
        $statement->execute();

        $row = $statement->fetch();
        if (!is_array($row)) {
            return ['count' => 0, 'oldest_at' => null];
        }

        return [
            'count' => (int) ($row['failure_count'] ?? 0),
            'oldest_at' => isset($row['oldest_counted_at']) && $row['oldest_counted_at'] !== null
                ? (string) $row['oldest_counted_at']
                : null,
        ];
    }

    /**
     * Count recent failed password re-authentication attempts on profile-settings
     * for a specific authenticated user after the latest successful password change
     * or login in the active rolling window, plus the oldest counted failure timestamp.
     *
     * @return array{count: int, oldest_at: ?string}
     */
    public function getUserReauthFailureWindow(
        int $userId,
        DateTimeImmutable $windowStart,
        int $limit,
    ): array {
        if ($userId <= 0 || $limit <= 0) {
            return ['count' => 0, 'oldest_at' => null];
        }

        $windowStartFormatted = $windowStart->format('Y-m-d H:i:s.uP');

        $statement = $this->connection->prepare(
            "WITH last_reset AS (
                SELECT created_at, id
                FROM auth_audit_logs
                WHERE user_id = :user_id_r
                  AND event_type IN ('password_changed', 'login_success')
                  AND created_at >= CAST(:window_start_r AS TIMESTAMPTZ)
                ORDER BY created_at DESC, id DESC
                LIMIT 1
            ),
            recent_failures AS (
                SELECT a.created_at
                FROM auth_audit_logs a
                LEFT JOIN last_reset lr ON TRUE
                WHERE a.user_id = :user_id_f
                  AND a.event_type = 'profile_reauth_failed'
                  AND a.created_at >= CAST(:window_start_f AS TIMESTAMPTZ)
                  AND (
                      lr.id IS NULL
                      OR (a.created_at, a.id) > (lr.created_at, lr.id)
                  )
                ORDER BY a.created_at DESC, a.id DESC
                LIMIT :limit_cap
            )
            SELECT
                COUNT(*)::INT AS failure_count,
                MIN(created_at) AS oldest_counted_at
            FROM recent_failures",
        );

        $statement->bindValue(':user_id_r', $userId, PDO::PARAM_INT);
        $statement->bindValue(':window_start_r', $windowStartFormatted, PDO::PARAM_STR);
        $statement->bindValue(':user_id_f', $userId, PDO::PARAM_INT);
        $statement->bindValue(':window_start_f', $windowStartFormatted, PDO::PARAM_STR);
        $statement->bindValue(':limit_cap', $limit, PDO::PARAM_INT);
        $statement->execute();

        $row = $statement->fetch();
        if (!is_array($row)) {
            return ['count' => 0, 'oldest_at' => null];
        }

        return [
            'count' => (int) ($row['failure_count'] ?? 0),
            'oldest_at' => isset($row['oldest_counted_at']) && $row['oldest_counted_at'] !== null
                ? (string) $row['oldest_counted_at']
                : null,
        ];
    }

    /**
     * Count recent failed profile password re-authentication attempts from an IP address
     * in the active rolling window, plus the oldest counted failure timestamp.
     *
     * Not reset by single successful changes so multi-session brute force from one IP stays throttled.
     *
     * @return array{count: int, oldest_at: ?string}
     */
    public function getIpReauthFailureWindow(
        string $ipAddress,
        DateTimeImmutable $windowStart,
        int $limit,
    ): array {
        if ($limit <= 0) {
            return ['count' => 0, 'oldest_at' => null];
        }

        $safeIp = $this->normalizeIp($ipAddress);
        $windowStartFormatted = $windowStart->format('Y-m-d H:i:s.uP');

        $statement = $this->connection->prepare(
            "WITH recent_failures AS (
                SELECT created_at
                FROM auth_audit_logs
                WHERE ip_address = :ip_address
                  AND event_type = 'profile_reauth_failed'
                  AND created_at >= CAST(:window_start AS TIMESTAMPTZ)
                ORDER BY created_at DESC, id DESC
                LIMIT :limit_cap
            )
            SELECT
                COUNT(*)::INT AS failure_count,
                MIN(created_at) AS oldest_counted_at
            FROM recent_failures",
        );

        $statement->bindValue(':ip_address', $safeIp, PDO::PARAM_STR);
        $statement->bindValue(':window_start', $windowStartFormatted, PDO::PARAM_STR);
        $statement->bindValue(':limit_cap', $limit, PDO::PARAM_INT);
        $statement->execute();

        $row = $statement->fetch();
        if (!is_array($row)) {
            return ['count' => 0, 'oldest_at' => null];
        }

        return [
            'count' => (int) ($row['failure_count'] ?? 0),
            'oldest_at' => isset($row['oldest_counted_at']) && $row['oldest_counted_at'] !== null
                ? (string) $row['oldest_counted_at']
                : null,
        ];
    }

    private function normalizeIp(string $ipAddress): string
    {
        $sanitized = LogSanitizer::sanitizeSingleLine($ipAddress, self::MAX_IP_LENGTH);
        if ($sanitized === '') {
            return 'unknown';
        }

        if (filter_var($sanitized, FILTER_VALIDATE_IP) !== false) {
            $packed = @inet_pton($sanitized);
            if ($packed !== false) {
                $canonical = inet_ntop($packed);
                if (is_string($canonical) && $canonical !== '') {
                    return $canonical;
                }
            }
        }

        return $sanitized;
    }

    private function normalizeOptionalIdentifier(?string $identifier): ?string
    {
        if ($identifier === null) {
            return null;
        }

        $sanitized = LogSanitizer::redactAndSanitize($identifier, self::MAX_IDENTIFIER_LENGTH);

        return $sanitized !== '' ? $sanitized : null;
    }
}
