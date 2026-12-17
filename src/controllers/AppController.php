<?php

declare(strict_types=1);

namespace App\Controller;

use App\Http\HttpException;
use App\Routing;
use InvalidArgumentException;
use JsonException;
use RuntimeException;
use stdClass;
use Throwable;

abstract class AppController
{
    private const DEFAULT_MAX_JSON_BYTES = 65536;

    private string $requestMethod = '';

    private string $requestPath = '/';

    /** @var array<string, mixed> */
    private array $queryParams = [];

    /**
     * Inject parsed HTTP request metadata from the router before action invocation.
     *
     * @param array<string, mixed> $queryParams
     */
    public function setRequestContext(string $method, string $path, array $queryParams): void
    {
        $this->requestMethod = strtoupper($method);
        $this->requestPath = $path;
        $this->queryParams = $queryParams;
    }

    protected function requestMethod(): string
    {
        if ($this->requestMethod !== '') {
            return $this->requestMethod;
        }

        return strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? ''));
    }

    protected function requestPath(): string
    {
        return $this->requestPath;
    }

    protected function isApiRequest(): bool
    {
        return Routing::isApiPath($this->requestPath);
    }

    protected function isGet(): bool
    {
        return $this->requestMethod() === 'GET';
    }

    protected function isPost(): bool
    {
        return $this->requestMethod() === 'POST';
    }

    protected function isPatch(): bool
    {
        return $this->requestMethod() === 'PATCH';
    }

    protected function isDelete(): bool
    {
        return $this->requestMethod() === 'DELETE';
    }

    /**
     * @return array<string, mixed>
     */
    protected function queryParams(): array
    {
        return $this->queryParams;
    }

    protected function queryString(string $key, ?string $default = null, int $maxLength = 255): ?string
    {
        if (!array_key_exists($key, $this->queryParams)) {
            return $default;
        }

        $value = $this->queryParams[$key];
        if (!is_string($value) || str_contains($value, "\0")) {
            throw HttpException::badRequest('invalid_parameter', 'Nieprawidłowy parametr zapytania.');
        }

        $trimmed = trim($value);
        if ($trimmed === '') {
            return $default;
        }

        if (mb_strlen($trimmed, 'UTF-8') > $maxLength) {
            throw HttpException::badRequest('invalid_parameter', 'Parametr zapytania przekracza dozwoloną długość.');
        }

        return $trimmed;
    }

    protected function queryInt(
        string $key,
        ?int $default = null,
        int $min = 1,
        ?int $max = null,
    ): ?int {
        if (!array_key_exists($key, $this->queryParams)) {
            return $default;
        }

        $value = $this->queryParams[$key];
        if (!is_string($value) && !is_int($value)) {
            throw HttpException::badRequest('invalid_parameter', 'Nieprawidłowy parametr liczbowy.');
        }

        $trimmed = trim((string) $value);
        if ($trimmed === '') {
            return $default;
        }

        $options = ['min_range' => $min];
        if ($max !== null) {
            $options['max_range'] = $max;
        }

        $parsed = filter_var($trimmed, FILTER_VALIDATE_INT, ['options' => $options]);
        if ($parsed === false) {
            throw HttpException::badRequest('invalid_parameter', 'Nieprawidłowy parametr liczbowy.');
        }

        return $parsed;
    }

    protected function redirect(string $path, int $statusCode = 303): never
    {
        if (
            str_contains($path, "\r")
            || str_contains($path, "\n")
            || str_contains($path, "\0")
            || !str_starts_with($path, '/')
            || str_starts_with($path, '//')
        ) {
            throw new InvalidArgumentException('Redirect target must be a safe internal relative path.');
        }

        header('Location: ' . $path, true, $statusCode);
        exit;
    }

    protected function setNoStoreHeader(bool $private = true): void
    {
        if (!headers_sent()) {
            header($private ? 'Cache-Control: no-store, private' : 'Cache-Control: no-store');
        }
    }

    protected function requireLogin(): void
    {
        if (empty($_SESSION['user']['id'])) {
            if ($this->isApiRequest()) {
                throw HttpException::unauthenticated();
            }

            $this->redirect('/login');
        }
    }

    protected function csrfToken(): string
    {
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }

        return (string) $_SESSION['csrf_token'];
    }

    protected function isCsrfTokenValid(string $token): bool
    {
        return isset($_SESSION['csrf_token'])
            && is_string($_SESSION['csrf_token'])
            && $_SESSION['csrf_token'] !== ''
            && hash_equals($_SESSION['csrf_token'], $token);
    }

    protected function csrfHeaderToken(): string
    {
        return (string) ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    }

    protected function requireApiCsrf(): void
    {
        if (!$this->isCsrfTokenValid($this->csrfHeaderToken())) {
            throw HttpException::forbidden(
                'csrf_invalid',
                'Nieprawidłowy lub brakujący token CSRF.',
            );
        }
    }

    /**
     * Decode a JSON request object strictly into an associative array.
     *
     * @return array<string, mixed>
     */
    protected function readJsonBody(int $maxBytes = self::DEFAULT_MAX_JSON_BYTES): array
    {
        $contentType = (string) ($_SERVER['CONTENT_TYPE'] ?? '');
        $mediaType = strtolower(trim(explode(';', $contentType, 2)[0]));
        if ($mediaType !== 'application/json') {
            throw HttpException::badRequest(
                'invalid_content_type',
                'Wymagany nagłówek Content-Type: application/json.',
            );
        }

        $raw = file_get_contents('php://input', false, null, 0, $maxBytes + 1);
        if ($raw === false || trim($raw) === '') {
            throw HttpException::badRequest('invalid_json', 'Treść żądania JSON jest pusta lub nieprawidłowa.');
        }

        if (strlen($raw) > $maxBytes) {
            throw new HttpException(
                statusCode: 413,
                errorCode: 'payload_too_large',
                message: 'Treść żądania przekracza maksymalny dozwolony rozmiar.',
            );
        }

        try {
            $decodedObject = json_decode($raw, false, 16, JSON_THROW_ON_ERROR);
            if (!$decodedObject instanceof stdClass) {
                throw HttpException::badRequest('invalid_json', 'Treść żądania musi być obiektem JSON.');
            }

            /** @var array<string, mixed> $decodedArray */
            $decodedArray = json_decode($raw, true, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw HttpException::badRequest('invalid_json', 'Nieprawidłowy format JSON w treści żądania.');
        }

        return $decodedArray;
    }

    /**
     * @param array<string, mixed> $payload
     * @param array<string, string> $headers
     */
    protected function json(array $payload, int $statusCode = 200, array $headers = []): void
    {
        if (!headers_sent()) {
            header('Content-Type: application/json; charset=utf-8');
            header('Cache-Control: no-store');

            foreach ($headers as $name => $value) {
                $this->emitSafeHeader($name, $value);
            }

            http_response_code($statusCode);
        }

        if ($this->requestMethod() === 'HEAD') {
            return;
        }

        echo json_encode(
            $payload,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR,
        );
    }

    /**
     * @param array<string, mixed>|null $meta
     * @param array<string, string> $headers
     */
    protected function jsonData(
        mixed $data,
        int $statusCode = 200,
        ?array $meta = null,
        array $headers = [],
    ): void {
        $payload = ['data' => $data];
        if ($meta !== null) {
            $payload['meta'] = $meta;
        }

        $this->json($payload, $statusCode, $headers);
    }

    /**
     * @param array<string, string>|null $fields
     * @param array<string, string> $headers
     */
    protected function jsonError(
        int $statusCode,
        string $code,
        string $message,
        ?array $fields = null,
        array $headers = [],
    ): void {
        $error = [
            'code' => $code,
            'message' => $message,
        ];

        if ($fields !== null && $fields !== []) {
            $error['fields'] = $fields;
        }

        $this->json(['error' => $error], $statusCode, $headers);
    }

    /**
     * @param array<string, string> $headers
     */
    protected function noContent(array $headers = []): void
    {
        if (!headers_sent()) {
            header('Cache-Control: no-store');

            foreach ($headers as $name => $value) {
                $this->emitSafeHeader($name, $value);
            }

            http_response_code(204);
        }
    }

    /**
     * @param array<string, mixed> $variables
     */
    protected function render(string $template, array $variables = []): void
    {
        if (preg_match('/^[a-zA-Z0-9\/_-]+$/', $template) !== 1 || str_contains($template, '..')) {
            throw new InvalidArgumentException('Invalid template name.');
        }

        $viewsPath = dirname(__DIR__, 2) . '/public/views';
        $templatePath = $viewsPath . '/' . $template . '.html.php';
        $layoutPath = $viewsPath . '/layout.html.php';

        if (!is_file($templatePath)) {
            throw new RuntimeException('View not found: ' . $template);
        }

        if (!is_file($layoutPath)) {
            throw new RuntimeException('Layout not found');
        }

        extract($variables, EXTR_SKIP);

        ob_start();
        try {
            require $templatePath;
            $content = (string) ob_get_clean();
        } catch (Throwable $e) {
            ob_end_clean();
            throw $e;
        }

        require $layoutPath;
    }

    private function emitSafeHeader(string $name, string $value): void
    {
        if (preg_match('/^[A-Za-z0-9-]+$/', $name) !== 1) {
            return;
        }

        $safeValue = str_replace(["\r", "\n", "\0"], '', $value);
        header($name . ': ' . $safeValue);
    }
}
