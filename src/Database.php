<?php

declare(strict_types=1);

namespace App;

use PDO;
use RuntimeException;

final class Database
{
    private static ?self $instance = null;

    private PDO $connection;

    private function __construct()
    {
        $this->connection = self::createConnection();
    }

    private function __clone(): void
    {
    }

    public function __wakeup(): void
    {
        throw new RuntimeException('Cannot unserialize Database singleton.');
    }

    public static function getInstance(): self
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }

        return self::$instance;
    }

    public static function createConnection(): PDO
    {
        $missing = [];

        $host = self::readRequiredEnv('DB_HOST', $missing, true);
        $name = self::readRequiredEnv('DB_NAME', $missing, true);
        $user = self::readRequiredEnv('DB_USER', $missing, true);
        $password = self::readRequiredEnv('DB_PASSWORD', $missing, false);

        if ($missing !== []) {
            throw new RuntimeException(
                'Missing required database environment variable(s): ' . implode(', ', $missing)
            );
        }

        $portRaw = self::readOptionalEnv('DB_PORT', '5432');
        $port = filter_var(
            $portRaw,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1, 'max_range' => 65535]]
        );

        if ($port === false) {
            throw new RuntimeException(
                'Invalid database environment variable: DB_PORT must be between 1 and 65535.'
            );
        }

        $dsn = sprintf('pgsql:host=%s;port=%d;dbname=%s', $host, $port, $name);

        return new PDO($dsn, $user, $password, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    }

    public function getConnection(): PDO
    {
        return $this->connection;
    }

    /**
     * @param list<string> $missing
     */
    private static function readRequiredEnv(string $name, array &$missing, bool $trim): string
    {
        $value = getenv($name);

        if ($value === false) {
            $missing[] = $name;

            return '';
        }

        $normalized = $trim ? trim($value) : $value;

        if ($normalized === '') {
            $missing[] = $name;

            return '';
        }

        return $normalized;
    }

    private static function readOptionalEnv(string $name, string $default): string
    {
        $value = getenv($name);

        if ($value === false) {
            return $default;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? $default : $trimmed;
    }
}
