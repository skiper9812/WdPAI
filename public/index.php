<?php

declare(strict_types=1);

use App\Container;
use App\Controller\AppController;
use App\Controller\DashboardController;
use App\Controller\LocaleController;
use App\Controller\SecurityController;
use App\Http\ErrorHandler;
use App\Http\HttpException;
use App\Routing;
use App\Service\AuthService;

require_once dirname(__DIR__) . '/vendor/autoload.php';

set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
    if ((error_reporting() & $severity) === 0) {
        return false;
    }

    throw new ErrorException($message, 0, $severity, $file, $line);
});

$requestMethod = (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET');
$requestUri = (string) ($_SERVER['REQUEST_URI'] ?? '/');

$resolveErrorPath = static function (string $uri): string {
    $withoutQuery = explode('?', $uri, 2)[0];
    if (str_starts_with($withoutQuery, '//') || !str_starts_with($withoutQuery, '/')) {
        $trimmed = ltrim($withoutQuery, '/');

        return ($trimmed === 'api' || str_starts_with($trimmed, 'api/')) ? '/api' : '/';
    }

    $parsedPath = parse_url($uri, PHP_URL_PATH);
    if (is_string($parsedPath) && $parsedPath !== '') {
        return $parsedPath;
    }

    return ($withoutQuery === '/api' || str_starts_with($withoutQuery, '/api/')) ? '/api' : '/';
};

$container = Container::createDefault();
/** @var ErrorHandler $errorHandler */
$errorHandler = $container->get(ErrorHandler::class);

register_shutdown_function(static function () use ($errorHandler, $requestMethod, $requestUri, $resolveErrorPath): void {
    $fatalError = error_get_last();
    if ($fatalError === null) {
        return;
    }

    $fatalTypes = [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR];
    if (!in_array($fatalError['type'], $fatalTypes, true)) {
        return;
    }

    $errorHandler->handle(
        new ErrorException(
            $fatalError['message'],
            0,
            $fatalError['type'],
            $fatalError['file'],
            $fatalError['line'],
        ),
        $requestMethod,
        $resolveErrorPath($requestUri),
    );
});

try {
    $isHttps = AppController::isHttpsRequest();

    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }

    $routing = new Routing($container);
    $routing->setAccessGuard(static function (array $access, string $method, string $path) use ($container): void {
        if ($access['mode'] === Routing::ACCESS_PUBLIC) {
            return;
        }

        /** @var AuthService $authService */
        $authService = $container->get(AuthService::class);
        $sessionState = $authService->revalidateSession();

        if ($sessionState['status'] === AuthService::SESSION_ACCOUNT_BLOCKED) {
            if (Routing::isApiPath($path)) {
                throw HttpException::forbidden(
                    'account_blocked',
                    messageKey: 'error.account_blocked',
                );
            }

            throw HttpException::unauthenticated(messageKey: 'error.account_blocked');
        }

        $principal = $sessionState['user'];
        if ($principal === null) {
            throw HttpException::unauthenticated();
        }

        if ($access['action'] !== null) {
            throw HttpException::forbidden();
        }

        if ($access['roles'] !== [] && !$principal->hasRole(...$access['roles'])) {
            throw HttpException::forbidden();
        }
    });

    $routing->get('/', DashboardController::class, 'index', Routing::ACCESS_AUTHENTICATED);
    $routing->get('/main', DashboardController::class, 'index', Routing::ACCESS_AUTHENTICATED);
    $routing->get('/login', SecurityController::class, 'login', Routing::ACCESS_PUBLIC);
    $routing->post('/login', SecurityController::class, 'login', Routing::ACCESS_PUBLIC);
    $routing->post('/logout', SecurityController::class, 'logout', Routing::ACCESS_AUTHENTICATED);
    $routing->post('/locale', LocaleController::class, 'switch', Routing::ACCESS_PUBLIC);

    $routing->dispatch($requestMethod, $requestUri);
} catch (Throwable $exception) {
    $errorHandler->handle($exception, $requestMethod, $resolveErrorPath($requestUri));
}
