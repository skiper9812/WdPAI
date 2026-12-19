<?php

declare(strict_types=1);

namespace App;

use App\Auth\Authorization;
use App\Auth\Caller;
use App\Controller\AppController;
use App\Http\HttpException;
use App\Service\AuthService;
use Closure;
use InvalidArgumentException;
use RuntimeException;

final class Routing
{
    public const ACCESS_PUBLIC = 'public';
    public const ACCESS_AUTHENTICATED = 'authenticated';

    private const MUTATING_METHODS = ['POST', 'PATCH', 'DELETE'];

    /**
     * @var list<array{
     *     method: string,
     *     pattern: string,
     *     intParams: array<string, true>,
     *     controller: class-string<AppController>,
     *     action: string,
     *     access: array{mode: string, roles: list<string>, action: ?string, csrf: bool}
     * }>
     */
    private array $routes = [];

    /** @var ?Closure(string): ?Caller */
    private ?Closure $callerResolver = null;

    private ?Authorization $resolvedAuthorization = null;

    public function __construct(
        private readonly Container $container,
        ?Authorization $authorization = null,
    ) {
        $this->resolvedAuthorization = $authorization;
    }

    /**
     * Register a custom caller resolver (e.g., for isolated tests without DB access).
     *
     * @param Closure(string): ?Caller $resolver
     */
    public function setCallerResolver(Closure $resolver): void
    {
        $this->callerResolver = $resolver;
    }

    /**
     * @param class-string<AppController> $controller
     * @param string|array{mode?: string, roles?: list<string>, action?: ?string, csrf?: bool} $access
     */
    public function get(
        string $path,
        string $controller,
        string $action,
        string|array $access = self::ACCESS_AUTHENTICATED,
    ): void {
        $this->add('GET', $path, $controller, $action, $access);
    }

    /**
     * @param class-string<AppController> $controller
     * @param string|array{mode?: string, roles?: list<string>, action?: ?string, csrf?: bool} $access
     */
    public function post(
        string $path,
        string $controller,
        string $action,
        string|array $access = self::ACCESS_AUTHENTICATED,
    ): void {
        $this->add('POST', $path, $controller, $action, $access);
    }

    /**
     * @param class-string<AppController> $controller
     * @param string|array{mode?: string, roles?: list<string>, action?: ?string, csrf?: bool} $access
     */
    public function patch(
        string $path,
        string $controller,
        string $action,
        string|array $access = self::ACCESS_AUTHENTICATED,
    ): void {
        $this->add('PATCH', $path, $controller, $action, $access);
    }

    /**
     * @param class-string<AppController> $controller
     * @param string|array{mode?: string, roles?: list<string>, action?: ?string, csrf?: bool} $access
     */
    public function delete(
        string $path,
        string $controller,
        string $action,
        string|array $access = self::ACCESS_AUTHENTICATED,
    ): void {
        $this->add('DELETE', $path, $controller, $action, $access);
    }

    public static function isApiPath(string $path): bool
    {
        return $path === '/api' || str_starts_with($path, '/api/');
    }

    public static function normalizePath(string $uri): string
    {
        if (str_contains($uri, "\0") || !str_starts_with($uri, '/') || str_starts_with($uri, '//')) {
            throw HttpException::badRequest('invalid_uri', messageKey: 'error.invalid_uri');
        }

        $parsed = parse_url($uri);
        if ($parsed === false || isset($parsed['scheme']) || isset($parsed['host'])) {
            throw HttpException::badRequest('invalid_uri', messageKey: 'error.invalid_uri');
        }

        $rawPath = $parsed['path'] ?? '/';
        if ($rawPath === '' || !str_starts_with($rawPath, '/') || str_starts_with($rawPath, '//')) {
            throw HttpException::badRequest('invalid_uri', messageKey: 'error.invalid_uri');
        }

        $trimmed = rtrim($rawPath, '/');

        return $trimmed === '' ? '/' : $trimmed;
    }

    /**
     * Dispatch an incoming HTTP request to a matched controller resolved via the DI container.
     *
     * @param array<string, mixed>|null $queryParams Optional query override (primarily for tests).
     */
    public function dispatch(string $method, string $uri, ?array $queryParams = null): void
    {
        $normalizedMethod = strtoupper(trim($method));
        if ($normalizedMethod === '' || !preg_match('/^[A-Z]+$/', $normalizedMethod)) {
            throw HttpException::badRequest('invalid_method', messageKey: 'error.invalid_method');
        }

        $path = self::normalizePath($uri);
        $resolvedQuery = $queryParams ?? $this->parseQueryString($uri);

        $allowedMethods = [];

        foreach ($this->routes as $route) {
            if (!preg_match($route['pattern'], $path, $matches)) {
                continue;
            }

            $allowedMethods[] = $route['method'];

            $methodMatches = $route['method'] === $normalizedMethod
                || ($normalizedMethod === 'HEAD' && $route['method'] === 'GET');

            if (!$methodMatches) {
                continue;
            }

            $caller = $this->enforceAccess($route['access'], $path);
            $parameters = $this->extractParameters($matches, $route['intParams']);

            $controller = $this->container->get($route['controller']);
            if (!$controller instanceof AppController) {
                throw new RuntimeException('Invalid controller: ' . $route['controller']);
            }

            $controller->setRequestContext($normalizedMethod, $path, $resolvedQuery, $caller);
            $controller->{$route['action']}(...array_values($parameters));

            return;
        }

        if ($allowedMethods !== []) {
            $uniqueMethods = array_values(array_unique($allowedMethods));
            if (in_array('GET', $uniqueMethods, true) && !in_array('HEAD', $uniqueMethods, true)) {
                $getIndex = array_search('GET', $uniqueMethods, true);
                array_splice($uniqueMethods, (int) $getIndex + 1, 0, ['HEAD']);
            }

            throw HttpException::methodNotAllowed($uniqueMethods);
        }

        throw HttpException::notFound();
    }

    /**
     * @param class-string<AppController> $controller
     * @param string|array{mode?: string, roles?: list<string>, action?: ?string, csrf?: bool} $access
     */
    private function add(
        string $method,
        string $path,
        string $controller,
        string $action,
        string|array $access,
    ): void {
        $compiled = $this->compilePattern($path);

        $this->routes[] = [
            'method' => $method,
            'pattern' => $compiled['pattern'],
            'intParams' => $compiled['intParams'],
            'controller' => $controller,
            'action' => $action,
            'access' => $this->normalizeAccess($method, $access),
        ];
    }

    /**
     * Split a route path into segments, compiling static segments safely and
     * converting `{id}`, `{id:int}`, or `{name:regex}` placeholders into named
     * regex capture groups.
     *
     * @return array{pattern: string, intParams: array<string, true>}
     */
    private function compilePattern(string $path): array
    {
        $normalized = '/' . ltrim($path, '/');
        $normalized = rtrim($normalized, '/');
        if ($normalized === '') {
            $normalized = '/';
        }

        if ($normalized === '/') {
            return [
                'pattern' => '~^/$~',
                'intParams' => [],
            ];
        }

        $parts = explode('/', $normalized);
        $intParams = [];
        $seenParams = [];

        foreach ($parts as &$part) {
            if ($part === '') {
                continue;
            }

            if (preg_match('/^\{([a-zA-Z_][a-zA-Z0-9_]*)(?::(.+))?\}$/', $part, $tokenMatch) === 1) {
                $parameterName = $tokenMatch[1];
                $rawConstraint = $tokenMatch[2] ?? null;

                if (isset($seenParams[$parameterName])) {
                    throw new InvalidArgumentException('Duplicate route parameter: ' . $parameterName);
                }
                $seenParams[$parameterName] = true;

                if ($rawConstraint === null || $rawConstraint === 'int') {
                    $constraint = '\d+';
                    $intParams[$parameterName] = true;
                } else {
                    if ($rawConstraint === '' || str_contains($rawConstraint, '~')) {
                        throw new InvalidArgumentException('Invalid route regex constraint for parameter: ' . $parameterName);
                    }

                    if (@preg_match('~^(?:' . $rawConstraint . ')$~', '') === false) {
                        throw new InvalidArgumentException('Malformed route regex constraint for parameter: ' . $parameterName);
                    }

                    $constraint = $rawConstraint;
                }

                $part = '(?P<' . $parameterName . '>' . $constraint . ')';
                continue;
            }

            if (str_contains($part, '{') || str_contains($part, '}')) {
                throw new InvalidArgumentException('Invalid route parameter syntax in segment: ' . $part);
            }

            $part = preg_quote($part, '~');
        }
        unset($part);

        $pattern = '~^' . implode('/', $parts) . '$~';
        if (@preg_match($pattern, '') === false) {
            throw new InvalidArgumentException('Compiled route pattern is invalid: ' . $path);
        }

        return [
            'pattern' => $pattern,
            'intParams' => $intParams,
        ];
    }

    /**
     * @param string|array{mode?: string, roles?: list<string>, action?: ?string, csrf?: bool} $access
     * @return array{mode: string, roles: list<string>, action: ?string, csrf: bool}
     */
    private function normalizeAccess(string $method, string|array $access): array
    {
        $isMutatingMethod = in_array($method, self::MUTATING_METHODS, true);

        if (is_string($access)) {
            if ($access !== self::ACCESS_PUBLIC && $access !== self::ACCESS_AUTHENTICATED) {
                throw new InvalidArgumentException('Unsupported route access mode: ' . $access);
            }

            return [
                'mode' => $access,
                'roles' => [],
                'action' => null,
                'csrf' => $isMutatingMethod,
            ];
        }

        $allowedKeys = ['mode', 'roles', 'action', 'csrf'];
        foreach (array_keys($access) as $key) {
            if (!in_array($key, $allowedKeys, true)) {
                throw new InvalidArgumentException('Unsupported route access option: ' . (string) $key);
            }
        }

        $mode = $access['mode'] ?? self::ACCESS_AUTHENTICATED;
        if ($mode !== self::ACCESS_PUBLIC && $mode !== self::ACCESS_AUTHENTICATED) {
            throw new InvalidArgumentException('Unsupported route access mode: ' . $mode);
        }

        $rawRoles = $access['roles'] ?? [];
        if (!is_array($rawRoles)) {
            throw new InvalidArgumentException('Route access roles must be a list of canonical role names.');
        }

        $roles = [];
        foreach ($rawRoles as $role) {
            if (!is_string($role) || !in_array($role, Caller::CANONICAL_ROLES, true)) {
                throw new InvalidArgumentException('Unsupported route access role.');
            }
            $roles[] = $role;
        }
        $roles = array_values(array_unique($roles));

        if ($mode === self::ACCESS_PUBLIC && $roles !== []) {
            throw new InvalidArgumentException('Public routes cannot declare role restrictions.');
        }

        $policyAction = $access['action'] ?? null;
        if ($policyAction !== null && (!is_string($policyAction) || trim($policyAction) === '')) {
            throw new InvalidArgumentException('Route policy action must be a non-empty string or null.');
        }

        if ($mode === self::ACCESS_PUBLIC && $policyAction !== null) {
            throw new InvalidArgumentException('Public routes cannot declare policy action restrictions.');
        }

        $csrf = $access['csrf'] ?? $isMutatingMethod;
        if (!is_bool($csrf)) {
            throw new InvalidArgumentException('Route CSRF flag must be a boolean.');
        }

        if (!$isMutatingMethod && $csrf) {
            throw new InvalidArgumentException('Safe GET routes cannot require CSRF tokens.');
        }

        return [
            'mode' => $mode,
            'roles' => $roles,
            'action' => $policyAction,
            'csrf' => $csrf,
        ];
    }

    /**
     * @param array<int|string, string> $matches
     * @param array<string, true> $intParams
     * @return array<string, int|string>
     */
    private function extractParameters(array $matches, array $intParams): array
    {
        $parameters = [];

        foreach ($matches as $key => $value) {
            if (!is_string($key)) {
                continue;
            }

            if (isset($intParams[$key])) {
                $intValue = filter_var($value, FILTER_VALIDATE_INT);
                if ($intValue === false) {
                    throw HttpException::badRequest(
                        'invalid_parameter',
                        messageKey: 'error.invalid_path_param',
                    );
                }

                $parameters[$key] = $intValue;
                continue;
            }

            $parameters[$key] = $value;
        }

        return $parameters;
    }

    /**
     * @return array<string, mixed>
     */
    private function parseQueryString(string $uri): array
    {
        $query = parse_url($uri, PHP_URL_QUERY);
        if (!is_string($query) || $query === '') {
            return [];
        }

        $parsed = [];
        parse_str($query, $parsed);

        return $parsed;
    }

    /**
     * Enforce default-deny authentication, account blocking, CSRF, role, and policy checks.
     *
     * @param array{mode: string, roles: list<string>, action: ?string, csrf: bool} $access
     */
    private function enforceAccess(array $access, string $path): ?Caller
    {
        $caller = null;

        if ($access['mode'] !== self::ACCESS_PUBLIC) {
            $caller = $this->resolveCaller($path);
            if ($caller === null) {
                throw HttpException::unauthenticated();
            }

            if (!$caller->isActive()) {
                if ($caller->isBlocked) {
                    if (self::isApiPath($path)) {
                        throw HttpException::forbidden(
                            'account_blocked',
                            messageKey: 'error.account_blocked',
                        );
                    }

                    throw HttpException::unauthenticated(messageKey: 'error.account_blocked');
                }

                throw HttpException::forbidden();
            }
        }

        if ($access['csrf']) {
            $this->enforceCsrf($path);
        }

        if ($caller !== null) {
            if ($access['roles'] !== [] && !$caller->hasRole(...$access['roles'])) {
                throw HttpException::forbidden();
            }

            if ($access['action'] !== null && !$this->authorization()->can($caller, $access['action'])) {
                throw HttpException::forbidden();
            }
        }

        return $caller;
    }

    private function resolveCaller(string $path): ?Caller
    {
        if ($this->callerResolver !== null) {
            return ($this->callerResolver)($path);
        }

        if ($this->container->has(AuthService::class)) {
            /** @var AuthService $authService */
            $authService = $this->container->get(AuthService::class);
            $sessionState = $authService->revalidateSession();

            if ($sessionState['status'] === AuthService::SESSION_ACCOUNT_BLOCKED) {
                if (self::isApiPath($path)) {
                    throw HttpException::forbidden(
                        'account_blocked',
                        messageKey: 'error.account_blocked',
                    );
                }

                throw HttpException::unauthenticated(messageKey: 'error.account_blocked');
            }

            $principal = $sessionState['user'];

            return $principal !== null ? Caller::fromUser($principal) : null;
        }

        return null;
    }

    private function enforceCsrf(string $path): void
    {
        if (self::isApiPath($path)) {
            $rawToken = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
        } else {
            $rawToken = $_POST['csrf_token'] ?? '';
        }

        $token = is_string($rawToken) ? $rawToken : '';
        if (!AppController::verifyCsrfToken($token)) {
            throw HttpException::forbidden(
                'csrf_invalid',
                messageKey: 'error.csrf_invalid',
            );
        }
    }

    private function authorization(): Authorization
    {
        if ($this->resolvedAuthorization !== null) {
            return $this->resolvedAuthorization;
        }

        if ($this->container->has(Authorization::class)) {
            /** @var Authorization $authorization */
            $authorization = $this->container->get(Authorization::class);
            $this->resolvedAuthorization = $authorization;

            return $authorization;
        }

        $this->resolvedAuthorization = new Authorization();

        return $this->resolvedAuthorization;
    }
}
