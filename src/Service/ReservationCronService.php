<?php

declare(strict_types=1);

namespace App\Service;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use PDO;
use Throwable;

/**
 * Idempotent CRON service for expiring overdue reservations and sending upcoming reminders.
 */
final class ReservationCronService
{
    public const JOB_NAME = 'reservations';
    public const DEFAULT_REMINDER_WINDOW_HOURS = 24;
    private const ADVISORY_LOCK_KEY = 4206021;
    private const MAX_REMINDER_WINDOW_HOURS = 168;
    private const MAX_ERROR_SUMMARY_LENGTH = 1000;
    private const CAMPUS_TIMEZONE = 'Europe/Warsaw';

    public function __construct(
        private readonly PDO $pdo,
        private readonly MailService $mailService,
        private readonly Translator $translator,
    ) {
    }

    /**
     * Expire overdue reservations, send upcoming reminders idempotently, and log the run in cron_runs.
     *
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
    public function run(int $reminderWindowHours = self::DEFAULT_REMINDER_WINDOW_HOURS): array
    {
        if ($reminderWindowHours < 1 || $reminderWindowHours > self::MAX_REMINDER_WINDOW_HOURS) {
            throw new InvalidArgumentException(
                sprintf('Reminder window must be between 1 and %d hours.', self::MAX_REMINDER_WINDOW_HOURS)
            );
        }

        if (!$this->tryAcquireLock()) {
            return [
                'locked' => false,
                'run_id' => null,
                'status' => 'skipped_locked',
                'expired_count' => 0,
                'reminders_sent' => 0,
                'reminder_failures' => 0,
                'error_summary' => '',
            ];
        }

        $runId = null;
        $expiredCount = 0;
        $remindersSent = 0;
        $reminderFailures = 0;
        $failureMessages = [];

        try {
            $runId = $this->startCronRun();

            $expiredCount = $this->expireOverdueReservations();
            $candidates = $this->findUpcomingReservations($reminderWindowHours);

            foreach ($candidates as $candidate) {
                $outcome = $this->processReminder($candidate);
                if ($outcome === true) {
                    $remindersSent++;
                } elseif ($outcome === false) {
                    $reminderFailures++;
                    $failureMessages[] = sprintf('reservation #%d', (int) $candidate['id']);
                }
            }

            $status = $reminderFailures > 0 ? 'partial' : 'success';
            $errorSummary = $reminderFailures > 0
                ? $this->truncateSummary(
                    sprintf('Failed to send %d reminder(s): %s', $reminderFailures, implode(', ', $failureMessages))
                )
                : '';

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
                $this->pdo->rollBack();
            }

            if ($runId !== null) {
                $summary = $this->truncateSummary($exception->getMessage());
                try {
                    $this->finishCronRun($runId, 'failed', $expiredCount, $remindersSent, $summary);
                } catch (Throwable) {
                    // Preserve original exception if recording the failed run also fails.
                }
            }

            throw $exception;
        } finally {
            $this->releaseLock();
        }
    }

    private function tryAcquireLock(): bool
    {
        $stmt = $this->pdo->prepare('SELECT pg_try_advisory_lock(:key)');
        $stmt->execute(['key' => self::ADVISORY_LOCK_KEY]);

        return (bool) $stmt->fetchColumn();
    }

    private function releaseLock(): void
    {
        try {
            $stmt = $this->pdo->prepare('SELECT pg_advisory_unlock(:key)');
            $stmt->execute(['key' => self::ADVISORY_LOCK_KEY]);
        } catch (Throwable) {
            // Connection teardown releases session advisory locks automatically.
        }
    }

    private function startCronRun(): int
    {
        $stmt = $this->pdo->prepare(
            "INSERT INTO cron_runs (job_name, status)
             VALUES (:job_name, 'running')
             RETURNING id"
        );
        $stmt->execute(['job_name' => self::JOB_NAME]);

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
             SET finished_at = CURRENT_TIMESTAMP,
                 status = :status,
                 expired_count = :expired_count,
                 reminders_sent = :reminders_sent,
                 error_summary = :error_summary
             WHERE id = :id'
        );
        $stmt->execute([
            'id' => $runId,
            'status' => $status,
            'expired_count' => $expiredCount,
            'reminders_sent' => $remindersSent,
            'error_summary' => $errorSummary,
        ]);
    }

    private function expireOverdueReservations(): int
    {
        $stmt = $this->pdo->prepare(
            "UPDATE reservations
             SET status = 'expired'
             WHERE status = 'confirmed'
               AND ends_at < CURRENT_TIMESTAMP"
        );
        $stmt->execute();

        return $stmt->rowCount();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function findUpcomingReservations(int $reminderWindowHours): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT
                v.id,
                v.room_name,
                v.dormitory_code,
                v.dormitory_name,
                v.user_full_name,
                v.user_email,
                v.starts_at,
                v.ends_at
             FROM v_active_reservations v
             INNER JOIN users u ON u.id = v.user_id
             WHERE u.is_blocked = FALSE
               AND v.user_email IS NOT NULL
               AND btrim(v.user_email) <> ''
               AND v.reminder_sent_at IS NULL
               AND v.starts_at > CURRENT_TIMESTAMP
               AND v.starts_at <= CURRENT_TIMESTAMP + make_interval(hours => :window_hours)
             ORDER BY v.starts_at ASC, v.id ASC"
        );
        $stmt->bindValue(':window_hours', $reminderWindowHours, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Lock the reservation row, send the reminder email, and stamp reminder_sent_at atomically.
     *
     * @param array<string, mixed> $candidate
     * @return ?bool true = sent, false = send failed, null = skipped (already stamped or no longer confirmed)
     */
    private function processReminder(array $candidate): ?bool
    {
        $reservationId = (int) $candidate['id'];

        try {
            $this->pdo->beginTransaction();

            $lockStmt = $this->pdo->prepare(
                "SELECT id
                 FROM reservations
                 WHERE id = :id
                   AND status = 'confirmed'
                   AND reminder_sent_at IS NULL
                 FOR UPDATE SKIP LOCKED"
            );
            $lockStmt->execute(['id' => $reservationId]);

            if ($lockStmt->fetchColumn() === false) {
                $this->pdo->commit();

                return null;
            }

            $sent = $this->sendReminderEmail($candidate);
            if (!$sent) {
                $this->pdo->rollBack();

                return false;
            }

            $markStmt = $this->pdo->prepare(
                'UPDATE reservations
                 SET reminder_sent_at = CURRENT_TIMESTAMP
                 WHERE id = :id'
            );
            $markStmt->execute(['id' => $reservationId]);

            $this->pdo->commit();

            return true;
        } catch (Throwable) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            return false;
        }
    }

    /**
     * @param array<string, mixed> $candidate
     */
    private function sendReminderEmail(array $candidate): bool
    {
        $email = trim((string) ($candidate['user_email'] ?? ''));
        if ($email === '') {
            return false;
        }

        $roomName = (string) ($candidate['room_name'] ?? '');
        $dormitory = trim((string) ($candidate['dormitory_code'] ?? '') . ' ' . (string) ($candidate['dormitory_name'] ?? ''));
        $fullName = (string) ($candidate['user_full_name'] ?? '');
        $startsAt = $this->formatCampusTime((string) ($candidate['starts_at'] ?? ''));
        $endsAt = $this->formatCampusTime((string) ($candidate['ends_at'] ?? ''));

        $locale = Translator::DEFAULT_LOCALE;

        $subject = $this->translator->trans(
            'cron.reservation_reminder.mail_subject',
            ['room' => $roomName],
            $locale,
        );
        $textBody = $this->translator->trans(
            'cron.reservation_reminder.mail_text',
            [
                'name' => $fullName,
                'room' => $roomName,
                'dormitory' => $dormitory,
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
            ],
            $locale,
        );
        $htmlBody = $this->translator->trans(
            'cron.reservation_reminder.mail_html',
            [
                'name' => htmlspecialchars($fullName, ENT_QUOTES, 'UTF-8'),
                'room' => htmlspecialchars($roomName, ENT_QUOTES, 'UTF-8'),
                'dormitory' => htmlspecialchars($dormitory, ENT_QUOTES, 'UTF-8'),
                'starts_at' => htmlspecialchars($startsAt, ENT_QUOTES, 'UTF-8'),
                'ends_at' => htmlspecialchars($endsAt, ENT_QUOTES, 'UTF-8'),
            ],
            $locale,
        );

        return $this->mailService->send($email, $subject, $textBody, $htmlBody);
    }

    private function formatCampusTime(string $timestamp): string
    {
        if ($timestamp === '') {
            return '';
        }

        try {
            $dt = new DateTimeImmutable($timestamp);

            return $dt->setTimezone(new DateTimeZone(self::CAMPUS_TIMEZONE))->format('Y-m-d H:i');
        } catch (Throwable) {
            return $timestamp;
        }
    }

    private function truncateSummary(string $message): string
    {
        $sanitized = preg_replace('/[\x00-\x1F\x7F]/', ' ', trim($message)) ?? '';
        if (mb_strlen($sanitized, 'UTF-8') <= self::MAX_ERROR_SUMMARY_LENGTH) {
            return $sanitized;
        }

        return mb_substr($sanitized, 0, self::MAX_ERROR_SUMMARY_LENGTH - 3, 'UTF-8') . '...';
    }
}
