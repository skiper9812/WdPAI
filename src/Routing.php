<?php

declare(strict_types=1);

namespace App;

use App\Controller\AppController;
use App\Http\HttpException;
use Closure;
use InvalidArgumentException;
use RuntimeException;

final class Routing
{
    public const ACCESS_PUBLIC = 'public';
    public const ACCESS_AUTHENTICATED = 'authenticated';

    private const ALLOWED_ROLES = ['student', 'porter', 'administration', 'admin'];

    /**
     * @var list<array{
     *     method: string,
     *     pattern: string,
     *     intParams: array<string, true>,
     *     controller: class-string<AppController>,
     *     action: string,
     *     access: array{mode: string, roles: list<string>, action: ?string}
     * }>
     */
    private array $routes = [];

    /** @var ?Closure(array{mode: string, roles: list<string>, action: ?string}, string, string): void */
    private ?Closure $accessGuard = null;

    public function __construct(
        private readonly Container $container,
    ) {
    }

    /**
     * Register a custom route-level authorization guard (e.g., per-request DB principal + RBAC).
     *
     * @param Closure(array{mode: string, roles: list<string>, action: ?string}, string, string): void $guard
     */
    public function setAccessGuard(Closure $guard): void
    {
        $this->accessGuard = $guard;
    }

    /**
     * @param class-string<AppController> $controller
     * @param string|array{mode?: string, roles?: list<string>, action?: ?string} $access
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
     * @param string|array{mode?: string, roles?: list<string>, action?: ?string} $access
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
     * @param string|array{mode?: string, roles?: list<string>, action?: ?string} $access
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
     * @param string|array{mode?: string, roles?: list<string>, action?: ?string} $access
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

            $this->enforceAccess($route['access'], $normalizedMethod, $path);
            $parameters = $this->extractParameters($matches, $route['intParams']);

            $controller = $this->container->get($route['controller']);
            if (!$controller instanceof AppController) {
                throw new RuntimeException('Invalid controller: ' . $route['controller']);
            }

            $controller->setRequestContext($normalizedMethod, $path, $resolvedQuery);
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
     * @param string|array{mode?: string, roles?: list<string>, action?: ?string} $access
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
            'access' => $this->normalizeAccess($access),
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
     * @param string|array{mode?: string, roles?: list<string>, action?: ?string} $access
     * @return array{mode: string, roles: list<string>, action: ?string}
     */
    private function normalizeAccess(string|array $access): array
    {
        if (is_string($access)) {
            if ($access !== self::ACCESS_PUBLIC && $access !== self::ACCESS_AUTHENTICATED) {
                throw new InvalidArgumentException('Unsupported route access mode: ' . $access);
            }

            return [
                'mode' => $access,
                'roles' => [],
                'action' => null,
            ];
        }

        $mode = $access['mode'] ?? self::ACCESS_AUTHENTICATED;
        if ($mode !== self::ACCESS_PUBLIC && $mode !== self::ACCESS_AUTHENTICATED) {
            throw new InvalidArgumentException('Unsupported route access mode: ' . $mode);
        }

        $roles = [];
        foreach ($access['roles'] ?? [] as $role) {
            if (!is_string($role) || !in_array($role, self::ALLOWED_ROLES, true)) {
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

        return [
            'mode' => $mode,
            'roles' => $roles,
            'action' => $policyAction,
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
     * @param array{mode: string, roles: list<string>, action: ?string} $access
     */
    private function enforceAccess(array $access, string $method, string $path): void
    {
        if ($this->accessGuard !== null) {
            ($this->accessGuard)($access, $method, $path);

            return;
        }

        if ($access['mode'] === self::ACCESS_PUBLIC) {
            return;
        }

        if (empty($_SESSION['user']['id'])) {
            throw HttpException::unauthenticated();
        }

        if ($access['action'] !== null) {
            throw HttpException::forbidden();
        }

        if ($access['roles'] !== []) {
            $callerRole = (string) ($_SESSION['user']['role'] ?? '');
            if (!in_array($callerRole, $access['roles'], true)) {
                throw HttpException::forbidden();
            }
        }
    }
}
