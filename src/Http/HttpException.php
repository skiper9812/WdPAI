<?php

declare(strict_types=1);

namespace App\Http;

use RuntimeException;
use Throwable;

final class HttpException extends RuntimeException
{
    /**
     * @param array<string, string>|null $fields
     * @param array<string, string> $headers
     */
    public function __construct(
        public readonly int $statusCode,
        public readonly string $errorCode,
        string $message,
        public readonly ?array $fields = null,
        public readonly array $headers = [],
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $statusCode, $previous);
    }

    public static function badRequest(
        string $errorCode = 'invalid_parameter',
        string $message = 'Nieprawidłowe parametry żądania.',
    ): self {
        return new self(400, $errorCode, $message);
    }

    public static function unauthenticated(
        string $message = 'Wymagane jest zalogowanie.',
    ): self {
        return new self(401, 'unauthenticated', $message);
    }

    public static function forbidden(
        string $errorCode = 'forbidden',
        string $message = 'Brak uprawnień do wykonania tej operacji.',
    ): self {
        return new self(403, $errorCode, $message);
    }

    public static function notFound(
        string $message = 'Nie znaleziono żądanego zasobu.',
    ): self {
        return new self(404, 'not_found', $message);
    }

    /**
     * @param list<string> $allowedMethods
     */
    public static function methodNotAllowed(
        array $allowedMethods,
        string $message = 'Metoda HTTP jest niedozwolona dla tej ścieżki.',
    ): self {
        return new self(
            statusCode: 405,
            errorCode: 'method_not_allowed',
            message: $message,
            headers: ['Allow' => implode(', ', $allowedMethods)],
        );
    }

    public static function conflict(
        string $errorCode = 'conflict',
        string $message = 'Żądanie koliduje z aktualnym stanem zasobu.',
    ): self {
        return new self(409, $errorCode, $message);
    }

    /**
     * @param array<string, string> $fields
     */
    public static function unprocessableEntity(
        array $fields,
        string $message = 'Dane żądania nie przeszły walidacji.',
        string $errorCode = 'validation_failed',
    ): self {
        return new self(422, $errorCode, $message, $fields);
    }

    public static function tooManyRequests(
        ?int $retryAfterSeconds = null,
        string $message = 'Zbyt wiele prób. Spróbuj ponownie później.',
    ): self {
        $headers = [];
        if ($retryAfterSeconds !== null && $retryAfterSeconds > 0) {
            $headers['Retry-After'] = (string) $retryAfterSeconds;
        }

        return new self(429, 'rate_limited', $message, null, $headers);
    }
}
