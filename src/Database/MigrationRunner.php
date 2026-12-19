<?php

declare(strict_types=1);

namespace App\Database;

use PDO;
use RuntimeException;
use Throwable;

/**
 * Forward-only PostgreSQL SQL migration and idempotent seed runner.
 */
final class MigrationRunner
{
    private const ADVISORY_LOCK_KEY = 708469104;
    private const FILENAME_PATTERN = '/^(\d{4})_[a-z0-9_]+\.sql\z/';
    private const MAX_VERSION_LENGTH = 128;

    public function __construct(
        private readonly PDO $pdo,
        private readonly string $migrationsDir,
        private readonly ?string $seedFile = null,
    ) {
    }

    /**
     * Ensure the schema_migrations tracking table exists.
     */
    public function ensureMigrationsTable(): void
    {
        $this->pdo->exec(
            <<<'SQL'
            CREATE TABLE IF NOT EXISTS schema_migrations (
                version VARCHAR(128) PRIMARY KEY CHECK (btrim(version) <> ''),
                applied_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
            )
            SQL
        );
    }

    /**
     * Discover and validate all forward-only numbered SQL migration files.
     *
     * @return list<string>
     */
    public function listMigrationFiles(): array
    {
        if (!is_dir($this->migrationsDir)) {
            throw new RuntimeException('Migrations directory does not exist.');
        }

        $entries = scandir($this->migrationsDir);
        if ($entries === false) {
            throw new RuntimeException('Unable to read migrations directory.');
        }

        $migrations = [];
        $seenPrefixes = [];

        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..' || $entry === '.gitkeep') {
                continue;
            }

            $fullPath = $this->migrationsDir . DIRECTORY_SEPARATOR . $entry;
            if (is_link($fullPath)) {
                throw new RuntimeException(sprintf('Symlink migration entry "%s" is not allowed.', $entry));
            }

            if (!is_file($fullPath)) {
                continue;
            }

            if (!str_ends_with(strtolower($entry), '.sql')) {
                continue;
            }

            if (
                strlen($entry) > self::MAX_VERSION_LENGTH
                || preg_match(self::FILENAME_PATTERN, $entry, $matches) !== 1
            ) {
                throw new RuntimeException(sprintf(
                    'Invalid migration filename "%s". Expected format NNNN_short_english_description.sql (max %d chars).',
                    $entry,
                    self::MAX_VERSION_LENGTH
                ));
            }

            $prefix = $matches[1];
            if (isset($seenPrefixes[$prefix])) {
                throw new RuntimeException(sprintf(
                    'Duplicate migration sequence number "%s" ("%s" and "%s").',
                    $prefix,
                    $seenPrefixes[$prefix],
                    $entry
                ));
            }

            $seenPrefixes[$prefix] = $entry;
            $migrations[] = $entry;
        }

        sort($migrations, SORT_STRING);

        return $migrations;
    }

    /**
     * Inspect applied and pending migrations without mutating the database.
     *
     * @return array{
     *     applied: list<array{version: string, applied_at: string}>,
     *     pending: list<string>,
     *     missing_files: list<string>
     * }
     */
    public function status(): array
    {
        $files = $this->listMigrationFiles();
        $appliedMap = $this->readAppliedVersionsReadOnly();

        $fileSet = array_fill_keys($files, true);
        $applied = [];
        $missingFiles = [];

        foreach ($appliedMap as $version => $appliedAt) {
            $applied[] = [
                'version' => $version,
                'applied_at' => $appliedAt,
            ];

            if (!isset($fileSet[$version])) {
                $missingFiles[] = $version;
            }
        }

        $pending = [];
        foreach ($files as $file) {
            if (!isset($appliedMap[$file])) {
                $pending[] = $file;
            }
        }

        return [
            'applied' => $applied,
            'pending' => $pending,
            'missing_files' => $missingFiles,
        ];
    }

    /**
     * Apply all pending migrations in ascending order inside individual transactions.
     *
     * @return array{applied: list<string>, skipped: list<string>}
     */
    public function migrate(): array
    {
        $this->acquireAdvisoryLock();

        try {
            $this->ensureMigrationsTable();

            $files = $this->listMigrationFiles();
            $appliedSet = $this->readAppliedVersionsReadOnly();

            $newlyApplied = [];
            $skipped = [];

            foreach ($files as $version) {
                if (isset($appliedSet[$version])) {
                    $skipped[] = $version;
                    continue;
                }

                $sql = $this->readSqlFile($this->migrationsDir . DIRECTORY_SEPARATOR . $version, $version);

                $this->pdo->beginTransaction();

                try {
                    if ($this->pdo->exec($sql) === false) {
                        throw new RuntimeException('Database driver reported an error executing SQL.');
                    }

                    $statement = $this->pdo->prepare(
                        'INSERT INTO schema_migrations (version) VALUES (:version)'
                    );
                    $statement->bindValue(':version', $version, PDO::PARAM_STR);
                    $statement->execute();

                    $this->pdo->commit();
                } catch (Throwable $exception) {
                    if ($this->pdo->inTransaction()) {
                        $this->pdo->rollBack();
                    }

                    throw new RuntimeException(
                        sprintf('Migration "%s" failed: %s', $version, $exception->getMessage()),
                        0,
                        $exception
                    );
                }

                $newlyApplied[] = $version;
            }

            return [
                'applied' => $newlyApplied,
                'skipped' => $skipped,
            ];
        } finally {
            $this->releaseAdvisoryLock();
        }
    }

    /**
     * Execute the configured idempotent seed SQL file inside a single transaction.
     */
    public function seed(): void
    {
        if ($this->seedFile === null || !is_file($this->seedFile)) {
            throw new RuntimeException('Seed SQL file does not exist.');
        }

        $sql = $this->readSqlFile($this->seedFile, basename($this->seedFile));

        $this->acquireAdvisoryLock();

        try {
            $this->pdo->beginTransaction();

            try {
                if ($this->pdo->exec($sql) === false) {
                    throw new RuntimeException('Database driver reported an error executing seed SQL.');
                }
                $this->pdo->commit();
            } catch (Throwable $exception) {
                if ($this->pdo->inTransaction()) {
                    $this->pdo->rollBack();
                }

                throw new RuntimeException(
                    sprintf('Seed script "%s" failed: %s', basename($this->seedFile), $exception->getMessage()),
                    0,
                    $exception
                );
            }
        } finally {
            $this->releaseAdvisoryLock();
        }
    }

    /**
     * @return array<string, string>
     */
    private function readAppliedVersionsReadOnly(): array
    {
        $existsStatement = $this->pdo->query("SELECT to_regclass('schema_migrations')");
        $tableName = $existsStatement !== false ? $existsStatement->fetchColumn() : false;

        if (!is_string($tableName) || $tableName === '') {
            return [];
        }

        $statement = $this->pdo->query(
            'SELECT version, applied_at::text AS applied_at FROM schema_migrations ORDER BY version ASC'
        );

        if ($statement === false) {
            return [];
        }

        $applied = [];
        foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $version = (string) ($row['version'] ?? '');
            if ($version !== '') {
                $applied[$version] = (string) ($row['applied_at'] ?? '');
            }
        }

        return $applied;
    }

    private function readSqlFile(string $path, string $label): string
    {
        $contents = file_get_contents($path);
        if ($contents === false) {
            throw new RuntimeException(sprintf('Unable to read SQL file "%s".', $label));
        }

        // Strip UTF-8 BOM if present so PostgreSQL does not choke on the first statement.
        if (str_starts_with($contents, "\xEF\xBB\xBF")) {
            $contents = substr($contents, 3);
        }

        if (trim($contents) === '') {
            throw new RuntimeException(sprintf('SQL file "%s" is empty.', $label));
        }

        return $contents;
    }

    private function acquireAdvisoryLock(): void
    {
        $statement = $this->pdo->prepare('SELECT pg_advisory_lock(:lock_key)');
        $statement->bindValue(':lock_key', self::ADVISORY_LOCK_KEY, PDO::PARAM_INT);
        $statement->execute();
    }

    private function releaseAdvisoryLock(): void
    {
        try {
            $statement = $this->pdo->prepare('SELECT pg_advisory_unlock(:lock_key)');
            $statement->bindValue(':lock_key', self::ADVISORY_LOCK_KEY, PDO::PARAM_INT);
            $statement->execute();
        } catch (Throwable) {
            // Connection may already be closed; PostgreSQL releases session locks on disconnect.
        }
    }
}
