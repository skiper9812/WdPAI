#!/usr/bin/env php
<?php

declare(strict_types=1);

use App\Container;
use App\Database\MigrationRunner;

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit(1);
}

require_once dirname(__DIR__) . '/vendor/autoload.php';

$args = array_slice($argv ?? [], 1);
$showStatus = false;
$runSeed = false;
$forceSeed = false;
$showHelp = false;

foreach ($args as $arg) {
    match ($arg) {
        '--status' => $showStatus = true,
        '--seed' => $runSeed = true,
        '--force' => $forceSeed = true,
        '--help', '-h' => $showHelp = true,
        default => (static function (string $unknown): never {
            fwrite(STDERR, sprintf("Unknown option: %s\nRun with --help for usage.\n", $unknown));
            exit(2);
        })($arg),
    };
}

if ($showHelp) {
    fwrite(
        STDOUT,
        "Usage: php bin/migrate.php [--status | --seed [--force] | --help]\n"
        . "  (default)  Apply all pending SQL migrations from database/migrations/\n"
        . "  --seed     Apply pending migrations and then run idempotent database/seed.sql\n"
        . "  --force    Required alongside --seed when APP_ENV=production\n"
        . "  --status   Show applied and pending migrations without modifying the database\n"
        . "  --help     Display this help message\n"
    );
    exit(0);
}

if ($showStatus && $runSeed) {
    fwrite(STDERR, "Options --status and --seed cannot be combined.\n");
    exit(2);
}

if ($forceSeed && !$runSeed) {
    fwrite(STDERR, "Option --force can only be used together with --seed.\n");
    exit(2);
}

$appEnv = strtolower(trim((string) (getenv('APP_ENV') ?: 'development')));
if ($runSeed && $appEnv === 'production' && !$forceSeed) {
    fwrite(
        STDERR,
        "Refusing to run demo seed in APP_ENV=production without --force.\n"
    );
    exit(2);
}

try {
    $container = Container::createDefault();
    /** @var MigrationRunner $runner */
    $runner = $container->get(MigrationRunner::class);

    if ($showStatus) {
        $status = $runner->status();

        fwrite(STDOUT, sprintf("Applied migrations: %d\n", count($status['applied'])));
        foreach ($status['applied'] as $item) {
            fwrite(STDOUT, sprintf("  [applied] %s (%s)\n", $item['version'], $item['applied_at']));
        }

        fwrite(STDOUT, sprintf("Pending migrations: %d\n", count($status['pending'])));
        foreach ($status['pending'] as $version) {
            fwrite(STDOUT, sprintf("  [pending] %s\n", $version));
        }

        if ($status['missing_files'] !== []) {
            fwrite(STDERR, sprintf("Warning: %d applied migration file(s) missing from disk:\n", count($status['missing_files'])));
            foreach ($status['missing_files'] as $version) {
                fwrite(STDERR, sprintf("  [missing] %s\n", $version));
            }
            exit(1);
        }

        exit(0);
    }

    $result = $runner->migrate();

    if ($result['applied'] === []) {
        fwrite(STDOUT, sprintf("Database is up to date (%d migration(s) already applied).\n", count($result['skipped'])));
    } else {
        foreach ($result['applied'] as $version) {
            fwrite(STDOUT, sprintf("[applied] %s\n", $version));
        }
        fwrite(STDOUT, sprintf(
            "Applied %d migration(s); skipped %d already applied.\n",
            count($result['applied']),
            count($result['skipped'])
        ));
    }

    if ($runSeed) {
        $runner->seed();
        fwrite(STDOUT, "[seeded] database/seed.sql\n");
    }

    exit(0);
} catch (Throwable $exception) {
    fwrite(STDERR, sprintf("Migration error: %s\n", $exception->getMessage()));
    exit(1);
}
