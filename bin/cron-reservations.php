#!/usr/bin/env php
<?php

declare(strict_types=1);

use App\Container;
use App\Service\CronJobRunner;
use App\Service\ReservationCronService;

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit(1);
}

require_once dirname(__DIR__) . '/vendor/autoload.php';

$args = array_slice($argv ?? [], 1);
$windowHours = ReservationCronService::DEFAULT_REMINDER_WINDOW_HOURS;
$showHelp = false;

foreach ($args as $arg) {
    if ($arg === '--help' || $arg === '-h') {
        $showHelp = true;
        continue;
    }

    if (str_starts_with($arg, '--window-hours=')) {
        $raw = substr($arg, strlen('--window-hours='));
        $parsed = filter_var($raw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 168]]);
        if ($parsed === false) {
            fwrite(STDERR, "Invalid --window-hours value. Must be an integer between 1 and 168.\n");
            exit(2);
        }

        $windowHours = $parsed;
        continue;
    }

    fwrite(STDERR, sprintf("Unknown option: %s\nRun with --help for usage.\n", $arg));
    exit(2);
}

if ($showHelp) {
    fwrite(
        STDOUT,
        "Usage: php bin/cron-reservations.php [--window-hours=24 | --help]\n"
        . "  --window-hours=N  Lookahead hours for upcoming reservation reminders (1-168, default: 24)\n"
        . "  --help            Display this help message\n"
    );
    exit(0);
}

try {
    $container = Container::createDefault();
    /** @var ReservationCronService $cronService */
    $cronService = $container->get(ReservationCronService::class);
    $result = $cronService->run($windowHours);

    if (!$result['locked']) {
        fwrite(STDOUT, "[cron:reservations] status=skipped_locked reason=advisory_lock_held\n");
        exit(0);
    }

    fwrite(
        STDOUT,
        sprintf(
            "[cron:reservations] run_id=%d status=%s expired=%d reminders_sent=%d failures=%d%s\n",
            $result['run_id'],
            $result['status'],
            $result['expired_count'],
            $result['reminders_sent'],
            $result['reminder_failures'],
            $result['error_summary'] !== '' ? ' error="' . $result['error_summary'] . '"' : ''
        )
    );

    exit($result['status'] === 'partial' ? 1 : 0);
} catch (Throwable $exception) {
    fwrite(
        STDERR,
        sprintf(
            "[cron:reservations] status=failed error=\"%s\"\n",
            CronJobRunner::sanitizeSummary($exception->getMessage()),
        ),
    );
    exit(1);
}
