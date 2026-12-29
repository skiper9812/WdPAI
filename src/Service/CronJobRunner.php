<?php

declare(strict_types=1);

namespace App\Service;

use InvalidArgumentException;
use PDO;
use Throwable;

/**
 * Shared CRON execution harness managing PostgreSQL session advisory locks
 * and cron_runs lifecycle logging across background jobs.
 */
final class CronJobRunner
{
    public const STATUS_RUNNING = 'running';
    public const STATUS_SUCCESS = 'success';
    public const STATUS_PARTIAL = 'partial';
    public const STATUS_FAILED = 'failed';
    public const STATUS_SKIPPED_LOCKED = 'skipped_locked';

    public const MAX_JOB_NAME_LENGTH = 80;
    public const MAX_ERROR_SUMMARY_LENGTH = 1000;

    public function __construct(
        private readonly PDO $pdo,
    ) {
    }

    /**
     * Execute a CRON job under a PostgreSQL session advisory lock and record its run in cron_runs.
     *
     * The callback receives a progress reporter `function (int $expiredCount, int $remindersSent): void`
     * so partial counts are preserved if a later step throws, and returns a summary array:
     * - `status`?: 'success' | 'partial'
     * - `expired_count`?: int
     * - `reminders_sent`?: int
     * - `reminder_failures`?: int
     * - `error_summary`?: string
     *
     * @param callable(callable(int, int): void): array{
     *   status?: string,
     *   expired_count?: int,
     *   reminders_sent?: int,
     *   reminder_failures?: int,
     *   error_summary?: string
     * } $job
     * @return array{
     *   locked: bool,
     *   run_id: ?int,
     *   status: string,
     *   expired_count: int,
     *   reminders_sent: int,
     *   reminder_failures: int,
     *   error_summary: string
     * }
     */
    public function run(string $jobName, int $lockKey, callable $job): array
    {
        $normalizedJobName = trim($jobName);
        if (
            $normalizedJobName === ''
            || mb_strlen($normalizedJobName, 'UTF-8') > self::MAX_JOB_NAME_LENGTH
            || preg_match('/^[a-z0-9][a-z0-9_-]*$/', $normalizedJobName) !== 1
        ) {
            throw new InvalidArgumentException('Invalid CRON job name.');
        }

        if ($lockKey === 0) {
            throw new InvalidArgumentException('CRON advisory lock key must be non-zero.');
        }

        if (!$this->tryAcquireLock($lockKey)) {
            return [
                'locked' => false,
                'run_id' => null,
                'status' => self::STATUS_SKIPPED_LOCKED,
                'expired_count' => 0,
                'reminders_sent' => 0,
                'reminder_failures' => 0,
                'error_summary' => '',
            ];
        }

        $runId = null;
        $expiredCount = 0;
        $remindersSent = 0;

        try {
            $runId = $this->startCronRun($normalizedJobName);

            $reportProgress = static function (int $expired, int $sent) use (&$expiredCount, &$remindersSent): void {
                $expiredCount = max(0, $expired);
                $remindersSent = max(0, $sent);
            };

            $outcome = $job($reportProgress);
            if (!is_array($outcome)) {
                throw new InvalidArgumentException('CRON job callback must return a summary array.');
            }

            if (array_key_exists('expired_count', $outcome)) {
                $expiredCount = max(0, (int) $outcome['expired_count']);
            }
            if (array_key_exists('reminders_sent', $outcome)) {
                $remindersSent = max(0, (int) $outcome['reminders_sent']);
            }
            $reminderFailures = max(0, (int) ($outcome['reminder_failures'] ?? 0));

            $status = isset($outcome['status']) && is_string($outcome['status']) && trim($outcome['status']) !== ''
                ? strtolower(trim($outcome['status']))
                : ($reminderFailures > 0 ? self::STATUS_PARTIAL : self::STATUS_SUCCESS);

            if (!in_array($status, [self::STATUS_SUCCESS, self::STATUS_PARTIAL], true)) {
                throw new InvalidArgumentException('Invalid CRON completion status: ' . $status);
            }

            $rawSummary = isset($outcome['error_summary']) && is_string($outcome['error_summary'])
                ? $outcome['error_summary']
                : '';
            $errorSummary = self::sanitizeSummary($rawSummary);

            $this->finishCronRun($runId, $status, $expiredCount, $remindersSent, $errorSummary);

            return [
                'locked' => true,
                'run_id' => $runId,
                'status' => $status,
                'expired_count' => $expiredCount,
                'reminders_sent' => $remindersSent,
                'reminder_failures' => $reminderFailures,
                'error_summary' => $errorSummary,
            ];
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                try {
                    $this->pdo->rollBack();
                } catch (Throwable) {
                    // Preserve original exception when rollback fails on a dropped connection.
                }
            }

            if ($runId !== null) {
                $summary = self::sanitizeSummary($exception->getMessage());
                try {
                    $this->finishCronRun($runId, self::STATUS_FAILED, $expiredCount, $remindersSent, $summary);
                } catch (Throwable) {
                    // Preserve original exception if recording the failed run also fails.
                }
            }

            throw $exception;
        } finally {
            $this->releaseLock($lockKey);
        }
    }

    /**
     * Redact secret-like tokens/credentials, strip control bytes, and cap length for cron_runs.error_summary.
     */
    public static function sanitizeSummary(string $message): string
    {
        $patterns = [
            '~([a-z][a-z0-9+.-]*://)[^/\s@]+@~i' => '$1[REDACTED]@',
            '/\bBearer\s+[A-Za-z0-9._~+\/-]+=*/i' => 'Bearer [REDACTED]',
            '/(["\']?)([A-Za-z0-9_-]*(?:password|passwd|pwd|secret|token|api_key|authorization|cookie|phpsessid)[A-Za-z0-9_-]*)\1(\s*[:=]\s*)(?:"[^"]*"|\'[^\']*\'|[^\s,;\'"&}]+)/i' => '$1$2$1$3[REDACTED]',
        ];

        $redacted = $message;
        foreach ($patterns as $pattern => $replacement) {
            $result = preg_replace($pattern, $replacement, $redacted);
            if (is_string($result)) {
                $redacted = $result;
            }
        }

        $sanitized = preg_replace('/[\x00-\x1F\x7F]+/', ' ', trim($redacted)) ?? '';
        if (mb_strlen($sanitized, 'UTF-8') <= self::MAX_ERROR_SUMMARY_LENGTH) {
            return $sanitized;
        }

        return mb_substr($sanitized, 0, self::MAX_ERROR_SUMMARY_LENGTH - 3, 'UTF-8') . '...';
    }

    private function tryAcquireLock(int $lockKey): bool
    {
        $stmt = $this->pdo->prepare('SELECT pg_try_advisory_lock(:key)');
        $stmt->bindValue(':key', $lockKey, PDO::PARAM_INT);
        $stmt->execute();

        return (bool) $stmt->fetchColumn();
    }

    private function releaseLock(int $lockKey): void
    {
        try {
            $stmt = $this->pdo->prepare('SELECT pg_advisory_unlock(:key)');
            $stmt->bindValue(':key', $lockKey, PDO::PARAM_INT);
            $stmt->execute();
        } catch (Throwable) {
            // Connection teardown releases session advisory locks automatically.
        }
    }

    private function startCronRun(string $jobName): int
    {
        $stmt = $this->pdo->prepare(
            "INSERT INTO cron_runs (job_name, status)
             VALUES (:job_name, 'running')
             RETURNING id"
        );
        $stmt->execute(['job_name' => $jobName]);

        return (int) $stmt->fetchColumn();
    }

    private function finishCronRun(
        int $runId,
        string $status,
        int $expiredCount,
        int $remindersSent,
        string $errorSummary,
    ): void {
        $stmt = $this->pdo->prepare(
            'UPDATE cron_runs
             SET finished_at = GREATEST(started_at, CURRENT_TIMESTAMP),
                 status = :status,
                 expired_count = :expired_count,
                 reminders_sent = :reminders_sent,
                 error_summary = :error_summary
             WHERE id = :id'
        );
        $stmt->bindValue(':id', $runId, PDO::PARAM_INT);
        $stmt->bindValue(':status', $status, PDO::PARAM_STR);
        $stmt->bindValue(':expired_count', max(0, $expiredCount), PDO::PARAM_INT);
        $stmt->bindValue(':reminders_sent', max(0, $remindersSent), PDO::PARAM_INT);
        $stmt->bindValue(':error_summary', $errorSummary, PDO::PARAM_STR);
        $stmt->execute();
    }
}
