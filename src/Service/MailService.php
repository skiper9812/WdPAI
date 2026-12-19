<?php

declare(strict_types=1);

namespace App\Service;

use RuntimeException;
use Throwable;

/**
 * Lightweight UTF-8 SMTP mail client over PHP streams (no external packages).
 */
final class MailService
{
    private const DEFAULT_PORT = 1025;
    private const DEFAULT_TIMEOUT_SECONDS = 10;
    private const MAX_LOG_MESSAGE_LENGTH = 300;
    private const MAX_SMTP_RESPONSE_LINES = 64;

    public function __construct(
        private readonly string $host,
        private readonly int $port,
        private readonly string $fromAddress,
        private readonly string $fromName = 'Portal Mieszkanca PK',
        private readonly ?string $username = null,
        private readonly ?string $password = null,
        private readonly string $encryption = '',
        private readonly int $timeoutSeconds = self::DEFAULT_TIMEOUT_SECONDS,
    ) {
    }

    /**
     * Build MailService from environment variables (MAIL_HOST, MAIL_PORT, MAIL_FROM, etc.).
     */
    public static function fromEnv(): self
    {
        $missing = [];

        $host = self::readRequiredEnv('MAIL_HOST', $missing);
        $fromAddress = self::readRequiredEnv('MAIL_FROM', $missing);

        if ($missing !== []) {
            throw new RuntimeException(
                'Missing required mail environment variable(s): ' . implode(', ', $missing)
            );
        }

        if (!self::isValidEmail($fromAddress)) {
            throw new RuntimeException('Invalid mail environment variable: MAIL_FROM must be a valid e-mail.');
        }

        $portRaw = self::readOptionalEnv('MAIL_PORT', (string) self::DEFAULT_PORT);
        $port = filter_var(
            $portRaw,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1, 'max_range' => 65535]]
        );
        if ($port === false) {
            throw new RuntimeException(
                'Invalid mail environment variable: MAIL_PORT must be between 1 and 65535.'
            );
        }

        $fromName = self::readOptionalEnv('MAIL_FROM_NAME', 'Portal Mieszkanca PK');
        $username = self::readNullableEnv('MAIL_USER');
        $password = self::readNullableEnv('MAIL_PASSWORD', false);
        $encryption = strtolower(self::readOptionalEnv('MAIL_ENCRYPTION', ''));

        if (!in_array($encryption, ['', 'tls', 'ssl'], true)) {
            throw new RuntimeException(
                'Invalid mail environment variable: MAIL_ENCRYPTION must be "", "tls", or "ssl".'
            );
        }

        return new self(
            host: $host,
            port: $port,
            fromAddress: $fromAddress,
            fromName: $fromName,
            username: $username,
            password: $password,
            encryption: $encryption,
        );
    }

    /**
     * Send a UTF-8 e-mail (plain text or multipart/alternative with HTML).
     * Never throws on transport/SMTP failure; logs sanitized diagnostics and returns false.
     */
    public function send(
        string $to,
        string $subject,
        string $textBody,
        ?string $htmlBody = null,
    ): bool {
        $cleanTo = trim($to);
        if (!self::isValidEmail($cleanTo)) {
            $this->logError('Invalid recipient e-mail address.');

            return false;
        }

        if (!self::isValidEmail($this->fromAddress)) {
            $this->logError('Invalid configured MAIL_FROM address.');

            return false;
        }

        if (self::containsControlChars($subject) || self::containsControlChars($this->fromName)) {
            $this->logError('Rejected mail header containing control characters.');

            return false;
        }

        $socket = null;
        try {
            $remote = ($this->encryption === 'ssl' ? 'ssl://' : 'tcp://') . $this->host . ':' . $this->port;
            $errno = 0;
            $errstr = '';

            $socket = stream_socket_client(
                $remote,
                $errno,
                $errstr,
                $this->timeoutSeconds,
                STREAM_CLIENT_CONNECT
            );

            if (!is_resource($socket)) {
                throw new RuntimeException(sprintf('SMTP connect failed (%d): %s', $errno, $errstr));
            }

            stream_set_timeout($socket, $this->timeoutSeconds);

            $this->expectResponse($socket, [220], 'greeting');

            $ehloHost = $this->resolveEhloHost();
            $this->sendCommand($socket, 'EHLO ' . $ehloHost, [250], 'EHLO');

            if ($this->encryption === 'tls') {
                $this->sendCommand($socket, 'STARTTLS', [220], 'STARTTLS');
                $cryptoEnabled = stream_socket_enable_crypto(
                    $socket,
                    true,
                    STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT
                );
                if ($cryptoEnabled !== true) {
                    throw new RuntimeException('SMTP STARTTLS negotiation failed.');
                }
                $this->sendCommand($socket, 'EHLO ' . $ehloHost, [250], 'EHLO after STARTTLS');
            }

            if ($this->username !== null && $this->username !== '') {
                $this->sendCommand($socket, 'AUTH LOGIN', [334], 'AUTH LOGIN');
                $this->sendCommand($socket, base64_encode($this->username), [334], 'AUTH username');
                $this->sendCommand($socket, base64_encode($this->password ?? ''), [235], 'AUTH password');
            }

            $this->sendCommand($socket, 'MAIL FROM:<' . $this->fromAddress . '>', [250], 'MAIL FROM');
            $this->sendCommand($socket, 'RCPT TO:<' . $cleanTo . '>', [250, 251], 'RCPT TO');
            $this->sendCommand($socket, 'DATA', [354], 'DATA');

            $payload = $this->buildMessagePayload($cleanTo, $subject, $textBody, $htmlBody);
            $this->writeAll($socket, $payload . "\r\n.\r\n");
            $this->expectResponse($socket, [250], 'DATA body');

            try {
                $this->sendCommand($socket, 'QUIT', [221], 'QUIT');
            } catch (Throwable) {
                // Message is already accepted (250 OK); ignore transient QUIT close errors.
            }

            return true;
        } catch (Throwable $exception) {
            $this->logError($exception->getMessage());

            return false;
        } finally {
            if (is_resource($socket)) {
                fclose($socket);
            }
        }
    }

    /**
     * Build RFC 5322 headers and base64-encoded UTF-8 body.
     */
    private function buildMessagePayload(
        string $to,
        string $subject,
        string $textBody,
        ?string $htmlBody,
    ): string {
        $domain = substr(strrchr($this->fromAddress, '@') ?: '@localhost', 1);
        $messageId = sprintf('<%s@%s>', bin2hex(random_bytes(16)), $domain);

        $fromHeader = $this->fromName !== ''
            ? sprintf('%s <%s>', $this->encodeHeader($this->fromName), $this->fromAddress)
            : '<' . $this->fromAddress . '>';

        $headers = [
            'Date: ' . date(DATE_RFC2822),
            'Message-ID: ' . $messageId,
            'From: ' . $fromHeader,
            'To: <' . $to . '>',
            'Subject: ' . $this->encodeHeader($subject),
            'MIME-Version: 1.0',
        ];

        $normalizedText = $this->normalizeNewlines($textBody);

        if ($htmlBody === null || trim($htmlBody) === '') {
            $headers[] = 'Content-Type: text/plain; charset=UTF-8';
            $headers[] = 'Content-Transfer-Encoding: base64';

            return implode("\r\n", $headers)
                . "\r\n\r\n"
                . rtrim(chunk_split(base64_encode($normalizedText), 76, "\r\n"), "\r\n");
        }

        $boundary = 'b1_' . bin2hex(random_bytes(12));
        $normalizedHtml = $this->normalizeNewlines($htmlBody);

        $headers[] = 'Content-Type: multipart/alternative; boundary="' . $boundary . '"';

        $parts = [
            '--' . $boundary,
            'Content-Type: text/plain; charset=UTF-8',
            'Content-Transfer-Encoding: base64',
            '',
            rtrim(chunk_split(base64_encode($normalizedText), 76, "\r\n"), "\r\n"),
            '--' . $boundary,
            'Content-Type: text/html; charset=UTF-8',
            'Content-Transfer-Encoding: base64',
            '',
            rtrim(chunk_split(base64_encode($normalizedHtml), 76, "\r\n"), "\r\n"),
            '--' . $boundary . '--',
        ];

        return implode("\r\n", $headers) . "\r\n\r\n" . implode("\r\n", $parts);
    }

    private function encodeHeader(string $value): string
    {
        return '=?UTF-8?B?' . base64_encode($value) . '?=';
    }

    private function normalizeNewlines(string $text): string
    {
        return str_replace(["\r\n", "\r"], "\n", $text);
    }

    /**
     * @param resource $socket
     * @param list<int> $expectedCodes
     */
    private function sendCommand($socket, string $command, array $expectedCodes, string $stage): void
    {
        $this->writeAll($socket, $command . "\r\n");
        $this->expectResponse($socket, $expectedCodes, $stage);
    }

    /**
     * @param resource $socket
     */
    private function writeAll($socket, string $data): void
    {
        $total = strlen($data);
        $written = 0;

        while ($written < $total) {
            $bytes = fwrite($socket, substr($data, $written));
            if ($bytes === false || $bytes === 0) {
                throw new RuntimeException('Failed to write to SMTP socket.');
            }
            $written += $bytes;
        }
    }

    /**
     * @param resource $socket
     * @param list<int> $expectedCodes
     */
    private function expectResponse($socket, array $expectedCodes, string $stage): void
    {
        $lines = [];
        $code = null;

        for ($i = 0; $i < self::MAX_SMTP_RESPONSE_LINES; $i++) {
            $line = fgets($socket, 2048);
            if ($line === false) {
                $meta = stream_get_meta_data($socket);
                if (!empty($meta['timed_out'])) {
                    throw new RuntimeException(sprintf('SMTP timeout during %s.', $stage));
                }
                throw new RuntimeException(sprintf('SMTP connection closed unexpectedly during %s.', $stage));
            }

            $trimmed = rtrim($line, "\r\n");
            $lines[] = $trimmed;

            if (preg_match('/^(\d{3})([ -])/', $trimmed, $matches) === 1) {
                $code = (int) $matches[1];
                if ($matches[2] === ' ') {
                    break;
                }
            } else {
                throw new RuntimeException(sprintf('Malformed SMTP response during %s.', $stage));
            }
        }

        if ($code === null || !in_array($code, $expectedCodes, true)) {
            $summary = $lines[count($lines) - 1] ?? 'empty response';
            throw new RuntimeException(
                sprintf('Unexpected SMTP response during %s (%d): %s', $stage, $code ?? 0, $summary)
            );
        }
    }

    private function resolveEhloHost(): string
    {
        $hostname = gethostname();
        if (!is_string($hostname) || $hostname === '' || preg_match('/^[A-Za-z0-9.-]+$/', $hostname) !== 1) {
            return 'localhost';
        }

        return $hostname;
    }

    private function logError(string $message): void
    {
        $sanitized = preg_replace('/[\x00-\x1F\x7F]+/', ' ', $message) ?? 'Unknown mail error';
        if ($this->password !== null && $this->password !== '') {
            $sanitized = str_replace($this->password, '[REDACTED]', $sanitized);
        }
        $sanitized = mb_substr(trim($sanitized), 0, self::MAX_LOG_MESSAGE_LENGTH, 'UTF-8');

        error_log(sprintf('[MailService] host=%s port=%d error=%s', $this->host, $this->port, $sanitized));
    }

    private static function isValidEmail(string $email): bool
    {
        if ($email === '' || self::containsControlChars($email)) {
            return false;
        }
        if (str_contains($email, '<') || str_contains($email, '>') || preg_match('/\s/', $email) === 1) {
            return false;
        }

        return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
    }

    private static function containsControlChars(string $value): bool
    {
        return preg_match('/[\x00-\x1F\x7F]/', $value) === 1;
    }

    /**
     * @param list<string> $missing
     */
    private static function readRequiredEnv(string $name, array &$missing): string
    {
        $value = getenv($name);
        if ($value === false) {
            $missing[] = $name;

            return '';
        }

        $trimmed = trim($value);
        if ($trimmed === '') {
            $missing[] = $name;

            return '';
        }

        return $trimmed;
    }

    private static function readOptionalEnv(string $name, string $default): string
    {
        $value = getenv($name);
        if ($value === false) {
            return $default;
        }

        $trimmed = trim($value);

        return $trimmed !== '' ? $trimmed : $default;
    }

    private static function readNullableEnv(string $name, bool $trim = true): ?string
    {
        $value = getenv($name);
        if ($value === false) {
            return null;
        }

        $normalized = $trim ? trim($value) : $value;

        return $normalized !== '' ? $normalized : null;
    }
}
