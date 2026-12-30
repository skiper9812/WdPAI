<?php

declare(strict_types=1);

use App\Auth\Authorization;
use App\Auth\Caller;
use App\Container;
use App\Controller\AdminController;
use App\Controller\AdminRoomController;
use App\Controller\ApiAdminController;
use App\Controller\ApiReservationController;
use App\Controller\AppController;
use App\Controller\DashboardController;
use App\Controller\LocaleController;
use App\Controller\ProfileController;
use App\Controller\ReservationController;
use App\Controller\SecurityController;
use App\Http\ErrorHandler;
use App\Routing;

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

    /** @var Authorization $authorization */
    $authorization = $container->get(Authorization::class);
    $routing = new Routing($container, $authorization);

    $routing->get('/', DashboardController::class, 'index', [
        'mode' => Routing::ACCESS_AUTHENTICATED,
        'action' => Authorization::ACTION_DASHBOARD_VIEW,
    ]);
    $routing->get('/main', DashboardController::class, 'index', [
        'mode' => Routing::ACCESS_AUTHENTICATED,
        'action' => Authorization::ACTION_DASHBOARD_VIEW,
    ]);
    $routing->get('/profile-settings', ProfileController::class, 'index', Routing::ACCESS_AUTHENTICATED);
    $routing->post('/profile-settings/password', ProfileController::class, 'changePassword', Routing::ACCESS_AUTHENTICATED);
    $routing->post('/profile-settings/delete', ProfileController::class, 'deleteAccount', Routing::ACCESS_AUTHENTICATED);
    $routing->get('/reservations', ReservationController::class, 'index', [
        'mode' => Routing::ACCESS_AUTHENTICATED,
        'action' => Authorization::ACTION_ROOM_READ,
    ]);
    $routing->get('/rooms/{id}', ReservationController::class, 'showRoom', [
        'mode' => Routing::ACCESS_AUTHENTICATED,
        'action' => Authorization::ACTION_ROOM_READ,
    ]);
    $routing->get('/api/rooms', ApiReservationController::class, 'listRooms', [
        'mode' => Routing::ACCESS_AUTHENTICATED,
        'action' => Authorization::ACTION_ROOM_READ,
    ]);
    $routing->get('/api/rooms/{id}', ApiReservationController::class, 'showRoom', [
        'mode' => Routing::ACCESS_AUTHENTICATED,
        'action' => Authorization::ACTION_ROOM_READ,
    ]);
    $routing->get('/api/reservations', ApiReservationController::class, 'listReservations', Routing::ACCESS_AUTHENTICATED);
    $routing->post('/api/reservations', ApiReservationController::class, 'createReservation', Routing::ACCESS_AUTHENTICATED);
    $routing->delete('/api/reservations/{id}', ApiReservationController::class, 'cancelReservation', Routing::ACCESS_AUTHENTICATED);
    $routing->get('/admin/users', AdminController::class, 'users', [
        'mode' => Routing::ACCESS_AUTHENTICATED,
        'roles' => [Caller::ROLE_ADMINISTRATION, Caller::ROLE_ADMIN],
    ]);
    $routing->get('/api/admin/users', ApiAdminController::class, 'listUsers', [
        'mode' => Routing::ACCESS_AUTHENTICATED,
        'roles' => [Caller::ROLE_ADMINISTRATION, Caller::ROLE_ADMIN],
    ]);
    $routing->patch('/api/admin/users/{id}/block', ApiAdminController::class, 'blockUser', [
        'mode' => Routing::ACCESS_AUTHENTICATED,
        'roles' => [Caller::ROLE_ADMINISTRATION, Caller::ROLE_ADMIN],
    ]);
    $routing->patch('/api/admin/users/{id}/role', ApiAdminController::class, 'changeRole', [
        'mode' => Routing::ACCESS_AUTHENTICATED,
        'roles' => [Caller::ROLE_ADMIN],
    ]);
    $routing->delete('/api/admin/users/{id}', ApiAdminController::class, 'deleteUser', [
        'mode' => Routing::ACCESS_AUTHENTICATED,
        'roles' => [Caller::ROLE_ADMIN],
    ]);
    $routing->get('/admin/rooms', AdminRoomController::class, 'index', [
        'mode' => Routing::ACCESS_AUTHENTICATED,
        'roles' => [Caller::ROLE_ADMINISTRATION, Caller::ROLE_ADMIN],
    ]);
    $routing->post('/admin/rooms/{id}/availability', AdminRoomController::class, 'updateAvailability', [
        'mode' => Routing::ACCESS_AUTHENTICATED,
        'roles' => [Caller::ROLE_ADMINISTRATION, Caller::ROLE_ADMIN],
    ]);
    $routing->post('/admin/rooms/{id}/metadata', AdminRoomController::class, 'updateMetadata', [
        'mode' => Routing::ACCESS_AUTHENTICATED,
        'roles' => [Caller::ROLE_ADMINISTRATION, Caller::ROLE_ADMIN],
    ]);
    $routing->post('/admin/rooms/{id}/photo', AdminRoomController::class, 'uploadPhoto', [
        'mode' => Routing::ACCESS_AUTHENTICATED,
        'roles' => [Caller::ROLE_ADMINISTRATION, Caller::ROLE_ADMIN],
    ]);
    $routing->post('/admin/rooms/{id}/status', AdminRoomController::class, 'updateActiveStatus', [
        'mode' => Routing::ACCESS_AUTHENTICATED,
        'roles' => [Caller::ROLE_ADMINISTRATION, Caller::ROLE_ADMIN],
    ]);
    $routing->post('/admin/rooms/rules', AdminRoomController::class, 'saveRule', [
        'mode' => Routing::ACCESS_AUTHENTICATED,
        'roles' => [Caller::ROLE_ADMINISTRATION, Caller::ROLE_ADMIN],
    ]);
    $routing->post('/admin/rooms/rules/{id}/toggle', AdminRoomController::class, 'toggleRule', [
        'mode' => Routing::ACCESS_AUTHENTICATED,
        'roles' => [Caller::ROLE_ADMINISTRATION, Caller::ROLE_ADMIN],
    ]);
    $routing->post('/admin/rooms/rules/{id}/delete', AdminRoomController::class, 'deleteRule', [
        'mode' => Routing::ACCESS_AUTHENTICATED,
        'roles' => [Caller::ROLE_ADMINISTRATION, Caller::ROLE_ADMIN],
    ]);
    $routing->get('/login', SecurityController::class, 'login', Routing::ACCESS_PUBLIC);
    $routing->post('/login', SecurityController::class, 'login', [
        'mode' => Routing::ACCESS_PUBLIC,
        'csrf' => false, // Validated inline in SecurityController::login() to render 403 form error.
    ]);
    $routing->get('/register', SecurityController::class, 'register', Routing::ACCESS_PUBLIC);
    $routing->post('/register', SecurityController::class, 'register', [
        'mode' => Routing::ACCESS_PUBLIC,
        'csrf' => false, // Validated inline in SecurityController::register() to render 403 form error.
    ]);
    $routing->get('/register/verify', SecurityController::class, 'verifyEmail', Routing::ACCESS_PUBLIC);
    $routing->get('/forgot-password', SecurityController::class, 'forgotPassword', Routing::ACCESS_PUBLIC);
    $routing->post('/forgot-password', SecurityController::class, 'forgotPassword', [
        'mode' => Routing::ACCESS_PUBLIC,
        'csrf' => false, // Validated inline in SecurityController::forgotPassword() to render 403 form error.
    ]);
    $routing->get('/reset-password', SecurityController::class, 'resetPassword', Routing::ACCESS_PUBLIC);
    $routing->post('/reset-password', SecurityController::class, 'resetPassword', [
        'mode' => Routing::ACCESS_PUBLIC,
        'csrf' => false, // Validated inline in SecurityController::resetPassword() to render 403 form error.
    ]);
    $routing->post('/login/magic-link', SecurityController::class, 'requestMagicLogin', Routing::ACCESS_PUBLIC);
    $routing->get('/login/magic', SecurityController::class, 'magicLogin', Routing::ACCESS_PUBLIC);
    $routing->post('/login/magic', SecurityController::class, 'magicLogin', [
        'mode' => Routing::ACCESS_PUBLIC,
        'csrf' => false, // Validated inline in SecurityController::magicLogin() to render 403 form error.
    ]);
    $routing->post('/logout', SecurityController::class, 'logout', [
        'mode' => Routing::ACCESS_AUTHENTICATED,
        'action' => Authorization::ACTION_AUTH_LOGOUT,
    ]);
    $routing->post('/locale', LocaleController::class, 'switch', Routing::ACCESS_PUBLIC);

    $routing->dispatch($requestMethod, $requestUri);
} catch (Throwable $exception) {
    $errorHandler->handle($exception, $requestMethod, $resolveErrorPath($requestUri));
}
