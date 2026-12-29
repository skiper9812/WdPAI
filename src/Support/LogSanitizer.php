<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Shared secret redaction and single-line log sanitization helper.
 *
 * Used across HTTP 500 error logging, CRON error summaries, and auth audit trails
 * to prevent credentials, hashes, CSRF/bearer tokens, or control characters from
 * leaking into logs or database audit columns (Security Bingo A3, E5).
 */
final class LogSanitizer
{
    /**
     * Redact DSN credentials, auth schemes, password hashes, and secret-like key/value
     * or JSON pairs (including quoted values containing spaces and compound key names).
     */
    public static function redactSecrets(string $message): string
    {
        $utf8Safe = mb_check_encoding($message, 'UTF-8') ? $message : mb_scrub($message, 'UTF-8');

        $patterns = [
            // DSN credentials: scheme://user:pass@host -> scheme://[REDACTED]@host
            '~([a-z][a-z0-9+.-]*://)[^/\s@]+@~i' => '$1[REDACTED]@',
            // Standalone Argon2 / bcrypt password hashes (including comma-separated Argon2 cost parameters)
            '/\$(?:argon2(?:id|i|d)\$(?:v=\d+\$)?[a-z0-9=,]+\$[A-Za-z0-9+\/=._-]+(?:\$[A-Za-z0-9+\/=._-]+)?|2[aby]\$\d{2}\$[A-Za-z0-9.\/]{20,})/i' => '[REDACTED]',
            // Key/value, header, or JSON pairs with compound secret-like names and quoted/unquoted values
            '/(["\']?)([A-Za-z0-9_-]*(?:password|passwd|pwd|secret|token|api[-_]?key|authorization|cookie|phpsessid)[A-Za-z0-9_-]*)\1(\s*[:=]\s*)(?:(?:Bearer|Basic)\s+)?(?:"(?:[^"\\\\]|\\\\.)*"|\'(?:[^\'\\\\]|\\\\.)*\'|[^\s,;\'"&}\]]+)/i' => '$1$2$1$3[REDACTED]',
            // Standalone Bearer / Basic authorization tokens without a header key prefix
            '/\b(Bearer|Basic)\s+[A-Za-z0-9._~+\/-]+=*/i' => '$1 [REDACTED]',
        ];

        $redacted = $utf8Safe;
        foreach ($patterns as $pattern => $replacement) {
            $result = preg_replace($pattern, $replacement, $redacted);
            if (is_string($result)) {
                $redacted = $result;
            }
        }

        return $redacted;
    }

    /**
     * Scrub invalid UTF-8 bytes, collapse ASCII control characters (preventing log injection),
     * and cap UTF-8 length.
     */
    public static function sanitizeSingleLine(string $value, int $maxLength = 500): string
    {
        if ($maxLength <= 0) {
            return '';
        }

        $utf8Safe = mb_check_encoding($value, 'UTF-8') ? $value : mb_scrub($value, 'UTF-8');
        $cleaned = preg_replace('/[\x00-\x1F\x7F]+/', ' ', $utf8Safe);
        $normalized = is_string($cleaned) ? trim($cleaned) : '';

        if (mb_strlen($normalized, 'UTF-8') <= $maxLength) {
            return $normalized;
        }

        if ($maxLength <= 3) {
            return mb_substr($normalized, 0, $maxLength, 'UTF-8');
        }

        return mb_substr($normalized, 0, $maxLength - 3, 'UTF-8') . '...';
    }

    /**
     * Redact secrets first, then strip control characters and enforce maximum UTF-8 length.
     */
    public static function redactAndSanitize(string $message, int $maxLength = 500): string
    {
        return self::sanitizeSingleLine(self::redactSecrets($message), $maxLength);
    }
}
