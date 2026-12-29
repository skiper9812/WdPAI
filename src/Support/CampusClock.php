<?php

declare(strict_types=1);

namespace App\Support;

use Closure;
use DateInterval;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use InvalidArgumentException;
use Throwable;

/**
 * Injectable campus clock locked to Europe/Warsaw by default.
 *
 * Shared across reservations, schedules/duties, live dashboard, CRON services,
 * and deterministic PHPUnit tests.
 */
final class CampusClock
{
    public const DEFAULT_TIMEZONE = 'Europe/Warsaw';

    private readonly DateTimeZone $timezone;

    /** @var ?Closure(): DateTimeImmutable */
    private readonly ?Closure $nowFactory;

    /**
     * @param ?callable(): DateTimeImmutable $nowFactory Optional clock source for deterministic tests.
     */
    public function __construct(
        string $timezone = self::DEFAULT_TIMEZONE,
        ?callable $nowFactory = null,
    ) {
        $this->timezone = new DateTimeZone($timezone);
        $this->nowFactory = $nowFactory !== null ? Closure::fromCallable($nowFactory) : null;
    }

    /**
     * Build a deterministic clock pinned to a fixed point in time (useful in tests).
     */
    public static function fixed(
        DateTimeImmutable|string $instant,
        string $timezone = self::DEFAULT_TIMEZONE,
    ): self {
        $tz = new DateTimeZone($timezone);
        $fixed = $instant instanceof DateTimeImmutable
            ? $instant->setTimezone($tz)
            : (new DateTimeImmutable($instant, $tz))->setTimezone($tz);

        return new self($timezone, static fn (): DateTimeImmutable => $fixed);
    }

    /**
     * Validate a strict Gregorian calendar YYYY-MM-DD date string (years 0001-9999).
     */
    public static function isValidDateString(string $input): bool
    {
        if (preg_match('/[\x00-\x1F\x7F]/', $input) === 1) {
            return false;
        }

        $trimmed = trim($input);
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $trimmed, $matches) !== 1) {
            return false;
        }

        $year = (int) $matches[1];
        $month = (int) $matches[2];
        $day = (int) $matches[3];

        if ($year < 1 || $year > 9999 || !checkdate($month, $day, $year)) {
            return false;
        }

        $parsed = DateTimeImmutable::createFromFormat(
            '!Y-m-d',
            $trimmed,
            new DateTimeZone(self::DEFAULT_TIMEZONE),
        );

        return $parsed !== false && $parsed->format('Y-m-d') === $trimmed;
    }

    public function timezone(): DateTimeZone
    {
        return $this->timezone;
    }

    public function timezoneName(): string
    {
        return $this->timezone->getName();
    }

    public function now(): DateTimeImmutable
    {
        if ($this->nowFactory !== null) {
            $produced = ($this->nowFactory)();
            if (!$produced instanceof DateTimeImmutable) {
                throw new InvalidArgumentException('CampusClock factory must return a DateTimeImmutable instance.');
            }

            return $produced->setTimezone($this->timezone);
        }

        return new DateTimeImmutable('now', $this->timezone);
    }

    public function today(): DateTimeImmutable
    {
        return $this->now()->setTime(0, 0, 0);
    }

    public function todayDateString(): string
    {
        return $this->today()->format('Y-m-d');
    }

    public function tomorrow(): DateTimeImmutable
    {
        return $this->today()->add(new DateInterval('P1D'));
    }

    public function toCampus(DateTimeInterface $dateTime): DateTimeImmutable
    {
        return DateTimeImmutable::createFromInterface($dateTime)->setTimezone($this->timezone);
    }

    /**
     * Return half-open campus day bounds [00:00:00, next day 00:00:00).
     *
     * @return array{0: DateTimeImmutable, 1: DateTimeImmutable}
     */
    public function dayBounds(DateTimeImmutable $date): array
    {
        $start = $date->setTimezone($this->timezone)->setTime(0, 0, 0);
        $end = $start->add(new DateInterval('P1D'));

        return [$start, $end];
    }

    /**
     * Return half-open ISO Mon–Sun week bounds [Monday 00:00:00, next Monday 00:00:00).
     *
     * @return array{0: DateTimeImmutable, 1: DateTimeImmutable}
     */
    public function weekRange(?DateTimeImmutable $reference = null): array
    {
        $window = $this->weekWindow($reference);

        return [$window['start'], $window['end_exclusive']];
    }

    /**
     * Compute the ISO Monday–Sunday week window containing the given date (defaults to today).
     *
     * @return array{
     *     start: DateTimeImmutable,
     *     end: DateTimeImmutable,
     *     end_exclusive: DateTimeImmutable,
     *     days: list<DateTimeImmutable>
     * }
     */
    public function weekWindow(?DateTimeImmutable $reference = null): array
    {
        $baseDay = ($reference !== null ? $reference->setTimezone($this->timezone) : $this->now())
            ->setTime(0, 0, 0);

        $isoDayOfWeek = (int) $baseDay->format('N'); // 1 (Mon) .. 7 (Sun)
        $offsetDays = $isoDayOfWeek - 1;

        $monday = $offsetDays > 0
            ? $baseDay->sub(new DateInterval('P' . $offsetDays . 'D'))->setTime(0, 0, 0)
            : $baseDay;

        $days = [];
        for ($i = 0; $i < 7; $i++) {
            $days[] = $i === 0
                ? $monday
                : $monday->add(new DateInterval('P' . $i . 'D'))->setTime(0, 0, 0);
        }

        $sunday = $days[6];
        $nextMonday = $monday->add(new DateInterval('P7D'))->setTime(0, 0, 0);

        return [
            'start' => $monday,
            'end' => $sunday,
            'end_exclusive' => $nextMonday,
            'days' => $days,
        ];
    }

    /**
     * Strictly parse a YYYY-MM-DD calendar date in campus timezone, or return null if invalid.
     */
    public function parseDate(string $input): ?DateTimeImmutable
    {
        if (!self::isValidDateString($input)) {
            return null;
        }

        $trimmed = trim($input);
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $trimmed, $this->timezone);
        if ($parsed === false || $parsed->format('Y-m-d') !== $trimmed) {
            return null;
        }

        return $parsed;
    }

    /**
     * Return today's campus date when input is null/blank, or strictly parse YYYY-MM-DD (null on invalid input).
     */
    public function parseDateOrToday(?string $input): ?DateTimeImmutable
    {
        if ($input === null) {
            return $this->today();
        }

        if (preg_match('/[\x00-\x1F\x7F]/', $input) === 1) {
            return null;
        }

        if (trim($input) === '') {
            return $this->today();
        }

        return $this->parseDate($input);
    }

    /**
     * Strictly parse an ISO-8601 / PostgreSQL timestamp string into campus timezone, or return null if invalid.
     */
    public function parseDateTime(string $input): ?DateTimeImmutable
    {
        if (preg_match('/[\x00-\x1F\x7F]/', $input) === 1) {
            return null;
        }

        $trimmed = trim($input);
        if ($trimmed === '' || strlen($trimmed) > 64) {
            return null;
        }

        $pattern = '/^(\d{4})-(\d{2})-(\d{2})[T ](\d{2}):(\d{2})(?::(\d{2})(?:\.\d{1,6})?)?(?:Z|[+-](\d{2})(?::?(\d{2}))?)?$/iD';
        if (preg_match($pattern, $trimmed, $matches) !== 1) {
            return null;
        }

        $year = (int) $matches[1];
        $month = (int) $matches[2];
        $day = (int) $matches[3];
        $hour = (int) $matches[4];
        $minute = (int) $matches[5];
        $second = isset($matches[6]) && $matches[6] !== '' ? (int) $matches[6] : 0;

        if (
            $year < 1
            || $year > 9999
            || !checkdate($month, $day, $year)
            || $hour > 23
            || $minute > 59
            || $second > 59
        ) {
            return null;
        }

        if (isset($matches[7]) && $matches[7] !== '') {
            $tzHour = (int) $matches[7];
            $tzMinute = isset($matches[8]) && $matches[8] !== '' ? (int) $matches[8] : 0;
            if ($tzHour > 14 || $tzMinute > 59 || ($tzHour === 14 && $tzMinute > 0)) {
                return null;
            }
        }

        try {
            $parsed = new DateTimeImmutable($trimmed, $this->timezone);
            $errors = DateTimeImmutable::getLastErrors();
            if (is_array($errors) && (($errors['warning_count'] ?? 0) > 0 || ($errors['error_count'] ?? 0) > 0)) {
                return null;
            }

            return $parsed->setTimezone($this->timezone);
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Format a DB timestamp or DateTimeInterface in campus timezone.
     */
    public function formatTimestamp(string|DateTimeInterface $timestamp, string $format = 'Y-m-d H:i'): string
    {
        if ($timestamp instanceof DateTimeInterface) {
            return $this->toCampus($timestamp)->format($format);
        }

        if (trim($timestamp) === '') {
            return '';
        }

        $parsed = $this->parseDateTime($timestamp);

        return $parsed !== null ? $parsed->format($format) : $timestamp;
    }
}
