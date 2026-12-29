<?php

declare(strict_types=1);

namespace App\Controller;

use App\Auth\Authorization;
use App\Auth\Caller;
use App\Http\HttpException;
use App\Model\User;
use App\Routing;
use App\Service\AuthService;
use App\Service\Translator;
use App\Support\CampusClock;
use App\Support\LogSanitizer;
use InvalidArgumentException;
use JsonException;
use RuntimeException;
use stdClass;
use Throwable;

abstract class AppController
{
    private const DEFAULT_MAX_JSON_BYTES = 65536;

    /** @var list<string> */
    protected const FLASH_TYPES = ['success', 'error', 'warning', 'info'];

    private const FLASH_SESSION_BUCKET = '_portal_flashes';
    private const DEFAULT_FLASH_CHANNEL = 'default';

    private readonly Authorization $authorization;

    private string $requestMethod = '';

    private string $requestPath = '/';

    /** @var array<string, mixed> */
    private array $queryParams = [];

    private ?Caller $caller = null;

    public function __construct(
        private readonly Translator $translator,
        ?Authorization $authorization = null,
    ) {
        $this->authorization = $authorization ?? new Authorization();
    }

    protected function authorization(): Authorization
    {
        return $this->authorization;
    }

    protected function translator(): Translator
    {
        return $this->translator;
    }

    protected function locale(): string
    {
        return $this->translator->locale();
    }

    /**
     * @param array<string, string|int|float> $params
     */
    protected function trans(string $key, array $params = [], ?string $locale = null): string
    {
        return $this->translator->trans($key, $params, $locale);
    }

    /**
     * Inject parsed HTTP request metadata and verified caller principal from the router
     * before action invocation.
     *
     * @param array<string, mixed> $queryParams
     */
    public function setRequestContext(
        string $method,
        string $path,
        array $queryParams,
        ?Caller $caller = null,
    ): void {
        $this->requestMethod = strtoupper($method);
        $this->requestPath = $path;
        $this->queryParams = $queryParams;
        $this->caller = $caller;
    }

    protected function caller(): ?Caller
    {
        return $this->caller;
    }

    protected function requireCaller(): Caller
    {
        if ($this->caller === null) {
            throw HttpException::unauthenticated();
        }

        if (!$this->caller->isActive()) {
            if ($this->caller->isBlocked) {
                if ($this->isApiRequest()) {
                    throw HttpException::forbidden(
                        'account_blocked',
                        messageKey: 'error.account_blocked',
                    );
                }

                throw HttpException::unauthenticated(messageKey: 'error.account_blocked');
            }

            throw HttpException::forbidden();
        }

        $this->setNoStoreHeader();

        return $this->caller;
    }

    /**
     * @param array<string, mixed> $resource
     */
    protected function can(string $action, array $resource = []): bool
    {
        return $this->caller !== null
            && $this->authorization->can($this->caller, $action, $resource);
    }

    /**
     * Enforce default-deny RBAC and resource ownership server-side.
     *
     * @param array<string, mixed> $resource
     */
    protected function authorize(string $action, array $resource = []): Caller
    {
        $caller = $this->requireCaller();

        if (!$this->authorization->can($caller, $action, $resource)) {
            throw HttpException::forbidden();
        }

        return $caller;
    }

    protected function requireRole(string ...$roles): Caller
    {
        $caller = $this->requireCaller();

        if ($roles === [] || !$caller->hasRole(...$roles)) {
            throw HttpException::forbidden();
        }

        return $caller;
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
            throw HttpException::badRequest('invalid_parameter', messageKey: 'error.invalid_query_param');
        }

        $trimmed = trim($value);
        if ($trimmed === '') {
            return $default;
        }

        if (mb_strlen($trimmed, 'UTF-8') > $maxLength) {
            throw HttpException::badRequest(
                'invalid_parameter',
                messageKey: 'error.query_param_too_long',
                messageParams: ['max' => $maxLength],
            );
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
        if ((!is_string($value) && !is_int($value)) || (is_string($value) && str_contains($value, "\0"))) {
            throw HttpException::badRequest('invalid_parameter', messageKey: 'error.invalid_numeric_param');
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
            throw HttpException::badRequest('invalid_parameter', messageKey: 'error.invalid_numeric_param');
        }

        return $parsed;
    }

    /**
     * Read and strictly validate a query parameter against an explicit allowlist.
     *
     * Matches case-insensitively and returns the canonical allowlisted value.
     * When $allowAll is true, 'all' is also permitted and returned as 'all'
     * (unless explicitly present in $allowedValues).
     *
     * @param list<string> $allowedValues
     */
    protected function queryEnum(
        string $key,
        array $allowedValues,
        ?string $default = null,
        bool $allowAll = false,
    ): ?string {
        $maxLength = 64;
        $lookup = [];

        foreach ($allowedValues as $allowed) {
            $trimmedAllowed = trim($allowed);
            if ($trimmedAllowed === '') {
                continue;
            }

            $maxLength = max($maxLength, mb_strlen($trimmedAllowed, 'UTF-8'));
            $normalizedKey = mb_strtolower($trimmedAllowed, 'UTF-8');
            if (!array_key_exists($normalizedKey, $lookup)) {
                $lookup[$normalizedKey] = $trimmedAllowed;
            }
        }

        if ($allowAll && !array_key_exists('all', $lookup)) {
            $lookup['all'] = 'all';
        }

        $raw = $this->queryString($key, null, $maxLength);
        if ($raw === null) {
            return $default;
        }

        $normalized = mb_strtolower($raw, 'UTF-8');
        if (!array_key_exists($normalized, $lookup)) {
            throw HttpException::badRequest(
                'invalid_parameter',
                messageKey: 'error.invalid_query_param',
            );
        }

        return $lookup[$normalized];
    }

    /**
     * Read and strictly validate a calendar-valid YYYY-MM-DD query parameter.
     */
    protected function queryDate(string $key, ?string $default = null): ?string
    {
        $raw = $this->queryString($key, null, 20);
        if ($raw === null) {
            return $default;
        }

        if (!CampusClock::isValidDateString($raw)) {
            throw HttpException::badRequest(
                'invalid_parameter',
                messageKey: 'error.invalid_query_param',
            );
        }

        return $raw;
    }

    /**
     * Store a one-time PRG flash message in session matching public/views/partials/flash.php.
     */
    protected function setFlash(
        string $type,
        string $message,
        ?string $title = null,
        string $channel = self::DEFAULT_FLASH_CHANNEL,
    ): void {
        $trimmedMessage = trim($message);
        if ($trimmedMessage === '') {
            return;
        }

        $normalizedType = strtolower(trim($type));
        if (!in_array($normalizedType, self::FLASH_TYPES, true)) {
            $normalizedType = 'info';
        }

        $payload = [
            'type' => $normalizedType,
            'message' => $trimmedMessage,
        ];

        if ($title !== null && trim($title) !== '') {
            $payload['title'] = trim($title);
        }

        $normalizedChannel = trim($channel);
        if ($normalizedChannel === '') {
            $normalizedChannel = self::DEFAULT_FLASH_CHANNEL;
        }

        if (!isset($_SESSION[self::FLASH_SESSION_BUCKET]) || !is_array($_SESSION[self::FLASH_SESSION_BUCKET])) {
            $_SESSION[self::FLASH_SESSION_BUCKET] = [];
        }

        $_SESSION[self::FLASH_SESSION_BUCKET][$normalizedChannel] = $payload;
    }

    /**
     * Consume and return a one-time PRG flash message formatted for public/views/partials/flash.php.
     *
     * @return array{type: string, message: string, title?: string}|null
     */
    protected function pullFlash(string $channel = self::DEFAULT_FLASH_CHANNEL): ?array
    {
        $normalizedChannel = trim($channel);
        if ($normalizedChannel === '') {
            $normalizedChannel = self::DEFAULT_FLASH_CHANNEL;
        }

        if (
            !isset($_SESSION[self::FLASH_SESSION_BUCKET])
            || !is_array($_SESSION[self::FLASH_SESSION_BUCKET])
            || !array_key_exists($normalizedChannel, $_SESSION[self::FLASH_SESSION_BUCKET])
        ) {
            return null;
        }

        $raw = $_SESSION[self::FLASH_SESSION_BUCKET][$normalizedChannel];
        unset($_SESSION[self::FLASH_SESSION_BUCKET][$normalizedChannel]);

        if ($_SESSION[self::FLASH_SESSION_BUCKET] === []) {
            unset($_SESSION[self::FLASH_SESSION_BUCKET]);
        }

        if (!is_array($raw) || !isset($raw['message']) || !is_string($raw['message'])) {
            return null;
        }

        $trimmedMessage = trim($raw['message']);
        if ($trimmedMessage === '') {
            return null;
        }

        $rawType = isset($raw['type']) && is_string($raw['type']) ? strtolower(trim($raw['type'])) : 'info';
        $type = in_array($rawType, self::FLASH_TYPES, true) ? $rawType : 'info';

        $flash = [
            'type' => $type,
            'message' => $trimmedMessage,
        ];

        if (isset($raw['title']) && is_string($raw['title']) && trim($raw['title']) !== '') {
            $flash['title'] = trim($raw['title']);
        }

        return $flash;
    }

    /**
     * Load the DB-revalidated authenticated User principal, sync $_SESSION['user'],
     * and enforce non-cacheable headers on authenticated responses.
     *
     * Throws 403 account_blocked on /api/* (or 401 -> 303 /login on SSR) when the
     * account was blocked, and 401 unauthenticated otherwise.
     */
    protected function syncAuthenticatedUser(AuthService $authService): User
    {
        $this->setNoStoreHeader();

        $user = $authService->currentPrincipal();
        if ($user === null) {
            $sessionStatus = $authService->lastSessionStatus();
            if ($sessionStatus === AuthService::SESSION_UNAUTHENTICATED) {
                $sessionStatus = $authService->revalidateSession()['status'];
            }

            if ($sessionStatus === AuthService::SESSION_ACCOUNT_BLOCKED) {
                if ($this->isApiRequest()) {
                    throw HttpException::forbidden(
                        'account_blocked',
                        messageKey: 'error.account_blocked',
                    );
                }

                throw HttpException::unauthenticated(messageKey: 'error.account_blocked');
            }

            throw HttpException::unauthenticated();
        }

        $_SESSION['user'] = $user->toSessionArray();

        return $user;
    }

    /**
     * Resolve client IP address safely without trusting spoofable X-Forwarded-For headers
     * unless REMOTE_ADDR matches an explicitly configured TRUSTED_PROXIES entry.
     */
    protected function clientIpAddress(): string
    {
        $remoteAddr = trim((string) ($_SERVER['REMOTE_ADDR'] ?? ''));
        $validRemote = ($remoteAddr !== '' && filter_var($remoteAddr, FILTER_VALIDATE_IP) !== false)
            ? $remoteAddr
            : '';

        $trustedRaw = trim((string) (getenv('TRUSTED_PROXIES') ?: ''));
        if ($validRemote !== '' && $trustedRaw !== '') {
            $trustedProxies = array_values(array_filter(
                array_map('trim', explode(',', $trustedRaw)),
                static fn (string $ip): bool => $ip !== '' && filter_var($ip, FILTER_VALIDATE_IP) !== false,
            ));

            if (in_array($validRemote, $trustedProxies, true)) {
                $forwardedFor = trim((string) ($_SERVER['HTTP_X_FORWARDED_FOR'] ?? ''));
                if ($forwardedFor !== '') {
                    $hops = array_values(array_filter(
                        array_map('trim', explode(',', $forwardedFor)),
                        static fn (string $hop): bool => $hop !== '' && filter_var($hop, FILTER_VALIDATE_IP) !== false,
                    ));

                    for ($i = count($hops) - 1; $i >= 0; $i--) {
                        if (!in_array($hops[$i], $trustedProxies, true)) {
                            return $hops[$i];
                        }
                    }

                    if ($hops !== []) {
                        return $hops[0];
                    }
                }
            }
        }

        return $validRemote !== '' ? $validRemote : 'unknown';
    }

    protected function clientUserAgent(): string
    {
        $rawAgent = is_string($_SERVER['HTTP_USER_AGENT'] ?? null) ? $_SERVER['HTTP_USER_AGENT'] : '';

        return LogSanitizer::redactAndSanitize($rawAgent, 255);
    }

    protected function redirect(string $path, int $statusCode = 303): never
    {
        if (
            preg_match('/[\x00-\x1F\x7F]/', $path) === 1
            || str_contains($path, '\\')
            || !str_starts_with($path, '/')
            || str_starts_with($path, '//')
        ) {
            throw new InvalidArgumentException('Redirect target must be a safe internal relative path.');
        }

        header('Location: ' . $path, true, $statusCode);
        exit;
    }

    public static function isHttpsRequest(): bool
    {
        $https = strtolower(trim((string) ($_SERVER['HTTPS'] ?? '')));
        if ($https !== '' && $https !== 'off') {
            return true;
        }

        $appEnv = strtolower(trim((string) (getenv('APP_ENV') ?: 'production')));
        if ($appEnv === 'production') {
            return true;
        }

        $forwardedProto = trim((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''));
        if ($forwardedProto !== '') {
            $remoteAddr = trim((string) ($_SERVER['REMOTE_ADDR'] ?? ''));
            $isTrustedProxyIp = $remoteAddr !== ''
                && filter_var($remoteAddr, FILTER_VALIDATE_IP) !== false
                && filter_var(
                    $remoteAddr,
                    FILTER_VALIDATE_IP,
                    FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE,
                ) === false;

            if ($isTrustedProxyIp) {
                $hops = array_values(array_filter(
                    array_map('trim', explode(',', $forwardedProto)),
                    static fn (string $value): bool => $value !== '',
                ));
                $lastHop = $hops !== [] ? strtolower((string) end($hops)) : '';
                if ($lastHop === 'https') {
                    return true;
                }
            }
        }

        return false;
    }

    protected function isAuthenticated(): bool
    {
        if (!isset($_SESSION['user']) || !is_array($_SESSION['user'])) {
            return false;
        }

        $userId = $_SESSION['user']['id'] ?? null;

        return is_int($userId) && $userId > 0;
    }

    protected function setNoStoreHeader(bool $private = true): void
    {
        if (!headers_sent()) {
            header($private ? 'Cache-Control: no-store, private' : 'Cache-Control: no-store');
        }
    }

    protected function requireLogin(): void
    {
        $this->requireCaller();
    }

    protected function csrfToken(): string
    {
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }

        return (string) $_SESSION['csrf_token'];
    }

    public static function verifyCsrfToken(string $token): bool
    {
        return isset($_SESSION['csrf_token'])
            && is_string($_SESSION['csrf_token'])
            && $_SESSION['csrf_token'] !== ''
            && hash_equals($_SESSION['csrf_token'], $token);
    }

    protected function isCsrfTokenValid(string $token): bool
    {
        return self::verifyCsrfToken($token);
    }

    protected function csrfHeaderToken(): string
    {
        $rawToken = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';

        return is_string($rawToken) ? $rawToken : '';
    }

    protected function requireFormCsrf(): void
    {
        $rawToken = $_POST['csrf_token'] ?? '';
        if (!is_string($rawToken) || !$this->isCsrfTokenValid($rawToken)) {
            throw HttpException::forbidden(
                'csrf_invalid',
                messageKey: 'error.csrf_invalid',
            );
        }
    }

    protected function requireApiCsrf(): void
    {
        if (!$this->isCsrfTokenValid($this->csrfHeaderToken())) {
            throw HttpException::forbidden(
                'csrf_invalid',
                messageKey: 'error.csrf_invalid',
            );
        }
    }

    protected function requireCsrf(): void
    {
        if ($this->isApiRequest()) {
            $this->requireApiCsrf();

            return;
        }

        $this->requireFormCsrf();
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
                messageKey: 'error.invalid_content_type',
            );
        }

        $raw = file_get_contents('php://input', false, null, 0, $maxBytes + 1);
        if ($raw === false || trim($raw) === '') {
            throw HttpException::badRequest('invalid_json', messageKey: 'error.empty_json');
        }

        if (strlen($raw) > $maxBytes) {
            throw HttpException::payloadTooLarge();
        }

        try {
            $decodedObject = json_decode($raw, false, 16, JSON_THROW_ON_ERROR);
            if (!$decodedObject instanceof stdClass) {
                throw HttpException::badRequest('invalid_json', messageKey: 'error.json_object_required');
            }

            /** @var array<string, mixed> $decodedArray */
            $decodedArray = json_decode($raw, true, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw HttpException::badRequest('invalid_json', messageKey: 'error.invalid_json');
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

        if ($this->isAuthenticated()) {
            $this->setNoStoreHeader();
        }

        $defaultCurrentUser = $this->isAuthenticated()
            ? $this->normalizeUserViewContext($_SESSION['user'])
            : null;

        $viewVariables = array_merge([
            'translator' => $this->translator,
            'locale' => $this->translator->locale(),
            't' => fn (string $key, array $params = []): string => $this->translator->trans($key, $params),
            'csrfToken' => $this->csrfToken(),
            'currentPath' => $this->requestPath(),
            'currentUser' => $defaultCurrentUser,
        ], $variables);

        extract($viewVariables, EXTR_SKIP);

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

    /**
     * Normalize raw session or model user data into localized, view-safe metadata.
     *
     * @param array<string, mixed> $rawUser
     * @return array<string, mixed>
     */
    protected function normalizeUserViewContext(array $rawUser): array
    {
        $fullName = trim((string) ($rawUser['full_name'] ?? ''));
        if ($fullName === '') {
            $fullName = $this->trans('user.unknown');
        }

        $nameParts = preg_split('/\s+/u', $fullName, 2, PREG_SPLIT_NO_EMPTY);
        $firstName = (is_array($nameParts) && isset($nameParts[0])) ? $nameParts[0] : $fullName;

        $dormitoryCode = trim((string) ($rawUser['dormitory_code'] ?? ''));
        $dormitoryName = trim((string) ($rawUser['dormitory_name'] ?? ''));
        $dormitoryLabel = trim($dormitoryCode . ' ' . $dormitoryName);
        $dormitoryCampus = trim((string) ($rawUser['dormitory_campus'] ?? ''));
        if ($dormitoryCampus === '') {
            $dormitoryCampus = 'Czyżyny';
        }

        $roomNumber = isset($rawUser['room_number']) && is_string($rawUser['room_number'])
            ? trim($rawUser['room_number'])
            : '';

        $roomLabel = '';
        if ($roomNumber !== '') {
            $roomLabel = preg_match('/^\d/', $roomNumber) === 1
                ? $this->trans('user.room_prefix', ['room' => $roomNumber])
                : $roomNumber;
        }

        $locationLabel = $roomLabel !== '' && $dormitoryLabel !== ''
            ? $roomLabel . ' • ' . $dormitoryLabel
            : ($dormitoryLabel !== '' ? $dormitoryLabel : $roomLabel);

        $role = (string) ($rawUser['role'] ?? Caller::ROLE_STUDENT);
        $roleKey = in_array($role, Caller::CANONICAL_ROLES, true)
            ? $role
            : Caller::ROLE_STUDENT;

        return [
            'id' => isset($rawUser['id']) ? (int) $rawUser['id'] : 0,
            'identifier' => trim((string) ($rawUser['identifier'] ?? '')),
            'full_name' => $fullName,
            'first_name' => $firstName,
            'room_number' => $roomNumber !== '' ? $roomNumber : null,
            'room_label' => $roomLabel,
            'role' => $role,
            'role_label' => $this->trans('role.' . $roleKey),
            'status_badge' => $this->trans('greeting.status_' . $roleKey),
            'is_staff' => in_array(
                $role,
                [Caller::ROLE_PORTER, Caller::ROLE_ADMINISTRATION, Caller::ROLE_ADMIN],
                true,
            ),
            'can_access_admin_panel' => in_array(
                $role,
                [Caller::ROLE_ADMINISTRATION, Caller::ROLE_ADMIN],
                true,
            ),
            'dormitory_id' => isset($rawUser['dormitory_id']) ? (int) $rawUser['dormitory_id'] : 0,
            'dormitory_code' => $dormitoryCode,
            'dormitory_name' => $dormitoryName,
            'dormitory_label' => $dormitoryLabel,
            'dormitory_campus' => $dormitoryCampus,
            'location_label' => $locationLabel,
        ];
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
