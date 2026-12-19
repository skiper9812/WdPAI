<?php

declare(strict_types=1);

namespace App\Http;

use App\Controller\DefaultController;
use App\Routing;
use App\Service\Translator;
use Throwable;

final class ErrorHandler
{
    private const MAX_LOG_PATH_LENGTH = 200;
    private const MAX_LOG_MESSAGE_LENGTH = 500;

    public function __construct(
        private readonly DefaultController $defaultController,
        private readonly Translator $translator,
    ) {
    }

    public function handle(
        Throwable $exception,
        string $method,
        string $path,
        int $minBufferLevel = 0,
    ): void {
        while (ob_get_level() > $minBufferLevel) {
            ob_end_clean();
        }

        $isHead = strtoupper($method) === 'HEAD';
        $isApi = Routing::isApiPath($path);

        if ($exception instanceof HttpException) {
            $this->handleHttpException($exception, $method, $path, $isApi, $isHead);

            return;
        }

        $this->logUnexpectedException($exception, $method, $path);

        if (!headers_sent()) {
            header('Cache-Control: no-store');
            http_response_code(500);
        }

        if ($isApi) {
            $this->emitJsonError(
                statusCode: 500,
                errorCode: 'internal_error',
                message: $this->safeTranslate(
                    'error.internal_server',
                    [],
                    'An unexpected server error occurred.',
                ),
                fields: null,
                isHead: $isHead,
            );

            return;
        }

        if (!$isHead) {
            $this->defaultController->renderFallbackError(
                statusCode: 500,
                heading: $this->safeTranslate('error.heading_500', [], 'Server error'),
                message: $this->safeTranslate(
                    'error.internal_server_retry',
                    [],
                    'An unexpected server error occurred. Please try again later.',
                ),
            );
        }
    }

    private function handleHttpException(
        HttpException $exception,
        string $method,
        string $path,
        bool $isApi,
        bool $isHead,
    ): void {
        if (!headers_sent()) {
            foreach ($exception->headers as $name => $value) {
                $this->emitSafeHeader($name, $value);
            }
        }

        $resolvedMessage = $this->resolveExceptionMessage($exception);

        if ($isApi) {
            $this->emitJsonError(
                statusCode: $exception->statusCode,
                errorCode: $exception->errorCode,
                message: $resolvedMessage,
                fields: $exception->fields,
                isHead: $isHead,
            );

            return;
        }

        if ($exception->statusCode === 401) {
            if (!headers_sent()) {
                header('Cache-Control: no-store');
                header('Location: /login', true, 303);
            }

            return;
        }

        if (!headers_sent()) {
            header('Cache-Control: no-store');
            http_response_code($exception->statusCode);
        }

        if ($isHead) {
            return;
        }

        if ($exception->statusCode === 404) {
            try {
                $this->defaultController->setRequestContext($method, $path, []);
                $this->defaultController->notFound();

                return;
            } catch (Throwable $renderError) {
                $this->logUnexpectedException($renderError, 'RENDER', '/404');
            }
        }

        if ($exception->statusCode === 403) {
            try {
                $this->defaultController->setRequestContext($method, $path, []);
                $this->defaultController->forbidden($resolvedMessage);

                return;
            } catch (Throwable $renderError) {
                $this->logUnexpectedException($renderError, 'RENDER', '/403');
            }
        }

        $headingKey = match ($exception->statusCode) {
            400 => 'error.heading_400',
            403 => 'error.heading_403',
            404 => 'error.heading_404',
            405 => 'error.heading_405',
            413 => 'error.heading_413',
            429 => 'error.heading_429',
            default => 'error.heading_default',
        };

        $this->defaultController->renderFallbackError(
            statusCode: $exception->statusCode,
            heading: $this->safeTranslate($headingKey, [], 'Request error'),
            message: $resolvedMessage,
        );
    }

    private function resolveExceptionMessage(HttpException $exception): string
    {
        if ($exception->messageKey !== null) {
            return $this->safeTranslate(
                $exception->messageKey,
                $exception->messageParams,
                $exception->getMessage(),
            );
        }

        return $exception->getMessage();
    }

    /**
     * @param array<string, string|int|float> $params
     */
    private function safeTranslate(string $key, array $params, string $fallback): string
    {
        try {
            return $this->translator->trans($key, $params);
        } catch (Throwable) {
            return $fallback;
        }
    }

    /**
     * @param array<string, string>|null $fields
     */
    private function emitJsonError(
        int $statusCode,
        string $errorCode,
        string $message,
        ?array $fields,
        bool $isHead,
    ): void {
        if (!headers_sent()) {
            header('Content-Type: application/json; charset=utf-8');
            header('Cache-Control: no-store');
            http_response_code($statusCode);
        }

        if ($isHead) {
            return;
        }

        $error = [
            'code' => $errorCode,
            'message' => $message,
        ];

        if ($fields !== null && $fields !== []) {
            $error['fields'] = $fields;
        }

        $encoded = json_encode(
            ['error' => $error],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
        );

        echo $encoded !== false
            ? $encoded
            : '{"error":{"code":"internal_error","message":"Internal server error."}}';
    }

    private function emitSafeHeader(string $name, string $value): void
    {
        if (preg_match('/^[A-Za-z0-9-]+$/', $name) !== 1) {
            return;
        }

        $safeValue = str_replace(["\r", "\n", "\0"], '', $value);
        header($name . ': ' . $safeValue);
    }

    private function logUnexpectedException(Throwable $exception, string $method, string $path): void
    {
        $safeMethod = $this->sanitizeLogValue($method, 16);
        $safePath = $this->sanitizeLogValue($path, self::MAX_LOG_PATH_LENGTH);
        $redactedMessage = $this->redactSecrets($exception->getMessage());
        $safeMessage = $this->sanitizeLogValue($redactedMessage, self::MAX_LOG_MESSAGE_LENGTH);

        error_log(sprintf(
            '[Portal][500] %s %s -> %s: %s in %s:%d',
            $safeMethod !== '' ? $safeMethod : 'UNKNOWN',
            $safePath !== '' ? $safePath : '/',
            $exception::class,
            $safeMessage,
            $exception->getFile(),
            $exception->getLine(),
        ));
    }

    private function redactSecrets(string $message): string
    {
        $patterns = [
            '~([a-z][a-z0-9+.-]*://)[^/\s@]+@~i' => '$1[REDACTED]@',
            '/\bBearer\s+[A-Za-z0-9._~+\/-]+=*/i' => 'Bearer [REDACTED]',
            '/\b(password|passwd|pwd|secret|token|csrf_token|api_key|authorization|cookie|phpsessid)(\s*[:=]\s*)([\'"]?)([^\s,;\'"&]+)\3/i' => '$1$2[REDACTED]',
        ];

        $redacted = $message;
        foreach ($patterns as $pattern => $replacement) {
            $result = preg_replace($pattern, $replacement, $redacted);
            if (is_string($result)) {
                $redacted = $result;
            }
        }

        return $redacted;
    }

    private function sanitizeLogValue(string $value, int $maxLength): string
    {
        $cleaned = preg_replace('/[\x00-\x1F\x7F]+/', ' ', $value);
        $normalized = is_string($cleaned) ? trim($cleaned) : '';

        if (mb_strlen($normalized, 'UTF-8') > $maxLength) {
            return mb_substr($normalized, 0, $maxLength, 'UTF-8') . '...';
        }

        return $normalized;
    }
}
