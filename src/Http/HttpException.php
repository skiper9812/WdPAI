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
     * @param array<string, string|int|float> $messageParams
     */
    public function __construct(
        public readonly int $statusCode,
        public readonly string $errorCode,
        string $message,
        public readonly ?array $fields = null,
        public readonly array $headers = [],
        ?Throwable $previous = null,
        public readonly ?string $messageKey = null,
        public readonly array $messageParams = [],
    ) {
        parent::__construct($message, $statusCode, $previous);
    }

    /**
     * @param array<string, string|int|float> $messageParams
     */
    public static function badRequest(
        string $errorCode = 'invalid_parameter',
        ?string $message = null,
        ?string $messageKey = null,
        array $messageParams = [],
    ): self {
        $resolvedKey = $message === null ? ($messageKey ?? 'error.bad_request') : $messageKey;

        return new self(
            statusCode: 400,
            errorCode: $errorCode,
            message: $message ?? $resolvedKey,
            messageKey: $resolvedKey,
            messageParams: $messageParams,
        );
    }

    /**
     * @param array<string, string|int|float> $messageParams
     */
    public static function unauthenticated(
        ?string $message = null,
        ?string $messageKey = null,
        array $messageParams = [],
    ): self {
        $resolvedKey = $message === null ? ($messageKey ?? 'error.unauthenticated') : $messageKey;

        return new self(
            statusCode: 401,
            errorCode: 'unauthenticated',
            message: $message ?? $resolvedKey,
            messageKey: $resolvedKey,
            messageParams: $messageParams,
        );
    }

    /**
     * @param array<string, string|int|float> $messageParams
     */
    public static function forbidden(
        string $errorCode = 'forbidden',
        ?string $message = null,
        ?string $messageKey = null,
        array $messageParams = [],
    ): self {
        $resolvedKey = $message === null ? ($messageKey ?? 'error.forbidden') : $messageKey;

        return new self(
            statusCode: 403,
            errorCode: $errorCode,
            message: $message ?? $resolvedKey,
            messageKey: $resolvedKey,
            messageParams: $messageParams,
        );
    }

    /**
     * @param array<string, string|int|float> $messageParams
     */
    public static function notFound(
        ?string $message = null,
        ?string $messageKey = null,
        array $messageParams = [],
    ): self {
        $resolvedKey = $message === null ? ($messageKey ?? 'error.not_found') : $messageKey;

        return new self(
            statusCode: 404,
            errorCode: 'not_found',
            message: $message ?? $resolvedKey,
            messageKey: $resolvedKey,
            messageParams: $messageParams,
        );
    }

    /**
     * @param list<string> $allowedMethods
     * @param array<string, string|int|float> $messageParams
     */
    public static function methodNotAllowed(
        array $allowedMethods,
        ?string $message = null,
        ?string $messageKey = null,
        array $messageParams = [],
    ): self {
        $resolvedKey = $message === null ? ($messageKey ?? 'error.method_not_allowed') : $messageKey;

        return new self(
            statusCode: 405,
            errorCode: 'method_not_allowed',
            message: $message ?? $resolvedKey,
            headers: ['Allow' => implode(', ', $allowedMethods)],
            messageKey: $resolvedKey,
            messageParams: $messageParams,
        );
    }

    /**
     * @param array<string, string|int|float> $messageParams
     */
    public static function conflict(
        string $errorCode = 'conflict',
        ?string $message = null,
        ?string $messageKey = null,
        array $messageParams = [],
    ): self {
        $resolvedKey = $message === null ? ($messageKey ?? 'error.conflict') : $messageKey;

        return new self(
            statusCode: 409,
            errorCode: $errorCode,
            message: $message ?? $resolvedKey,
            messageKey: $resolvedKey,
            messageParams: $messageParams,
        );
    }

    /**
     * @param array<string, string|int|float> $messageParams
     */
    public static function payloadTooLarge(
        ?string $message = null,
        ?string $messageKey = null,
        array $messageParams = [],
    ): self {
        $resolvedKey = $message === null ? ($messageKey ?? 'error.payload_too_large') : $messageKey;

        return new self(
            statusCode: 413,
            errorCode: 'payload_too_large',
            message: $message ?? $resolvedKey,
            messageKey: $resolvedKey,
            messageParams: $messageParams,
        );
    }

    /**
     * @param array<string, string> $fields
     * @param array<string, string|int|float> $messageParams
     */
    public static function unprocessableEntity(
        array $fields,
        ?string $message = null,
        string $errorCode = 'validation_failed',
        ?string $messageKey = null,
        array $messageParams = [],
    ): self {
        $resolvedKey = $message === null ? ($messageKey ?? 'error.validation_failed') : $messageKey;

        return new self(
            statusCode: 422,
            errorCode: $errorCode,
            message: $message ?? $resolvedKey,
            fields: $fields,
            messageKey: $resolvedKey,
            messageParams: $messageParams,
        );
    }

    /**
     * @param array<string, string|int|float> $messageParams
     */
    public static function tooManyRequests(
        ?int $retryAfterSeconds = null,
        ?string $message = null,
        ?string $messageKey = null,
        array $messageParams = [],
    ): self {
        $headers = [];
        if ($retryAfterSeconds !== null && $retryAfterSeconds > 0) {
            $headers['Retry-After'] = (string) $retryAfterSeconds;
        }

        $resolvedKey = $message === null ? ($messageKey ?? 'error.rate_limited') : $messageKey;

        return new self(
            statusCode: 429,
            errorCode: 'rate_limited',
            message: $message ?? $resolvedKey,
            headers: $headers,
            messageKey: $resolvedKey,
            messageParams: $messageParams,
        );
    }
}
