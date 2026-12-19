<?php

declare(strict_types=1);

namespace App\Service;

use App\Model\User;
use App\Repository\UserRepository;
use RuntimeException;

/**
 * Coordinates password hashing (PASSWORD_ARGON2ID), credential verification,
 * transparent hash upgrades, and per-request session principal revalidation.
 */
final class AuthService
{
    public const SESSION_VALID = 'valid';
    public const SESSION_UNAUTHENTICATED = 'unauthenticated';
    public const SESSION_USER_MISSING = 'user_missing';
    public const SESSION_ACCOUNT_BLOCKED = 'account_blocked';

    private ?User $currentPrincipal = null;

    public function __construct(
        private readonly UserRepository $userRepository,
    ) {
    }

    public function hashPassword(string $plainPassword): string
    {
        if (!defined('PASSWORD_ARGON2ID')) {
            throw new RuntimeException('PASSWORD_ARGON2ID is not available in this PHP runtime.');
        }

        return password_hash($plainPassword, PASSWORD_ARGON2ID);
    }

    public function authenticate(int $dormitoryId, string $identifier, string $password): AuthResult
    {
        $user = $this->userRepository->findForAuthentication($dormitoryId, $identifier);

        if ($user === null || !$user->verifyPassword($password)) {
            return AuthResult::invalidCredentials();
        }

        // Check block status only after valid password verification to avoid account enumeration.
        if ($user->isBlocked()) {
            return AuthResult::accountBlocked();
        }

        if (defined('PASSWORD_ARGON2ID') && $user->passwordNeedsRehash(PASSWORD_ARGON2ID)) {
            $upgradedHash = $this->hashPassword($password);
            $this->userRepository->updatePasswordHash($user->id(), $upgradedHash);
        }

        return AuthResult::authenticated($user);
    }

    public function establishSession(User $user): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }

        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        $_SESSION['user'] = $user->toSessionArray();
        $this->currentPrincipal = $user->withoutPasswordHash();
    }

    /**
     * Revalidate the active session against PostgreSQL (omitting password_hash).
     * Immediately destroys the session if the account was deleted or blocked.
     *
     * @return array{status: string, user: ?User}
     */
    public function revalidateSession(): array
    {
        $userId = $this->sessionUserId();
        if ($userId === null) {
            $this->currentPrincipal = null;

            return [
                'status' => self::SESSION_UNAUTHENTICATED,
                'user' => null,
            ];
        }

        $principal = $this->userRepository->findAuthPrincipalById($userId);
        if ($principal === null) {
            $this->destroySession();

            return [
                'status' => self::SESSION_USER_MISSING,
                'user' => null,
            ];
        }

        if ($principal->isBlocked()) {
            $this->destroySession();

            return [
                'status' => self::SESSION_ACCOUNT_BLOCKED,
                'user' => null,
            ];
        }

        $_SESSION['user'] = $principal->toSessionArray();
        $this->currentPrincipal = $principal;

        return [
            'status' => self::SESSION_VALID,
            'user' => $principal,
        ];
    }

    public function currentPrincipal(): ?User
    {
        $userId = $this->sessionUserId();
        if ($userId === null) {
            $this->currentPrincipal = null;

            return null;
        }

        if ($this->currentPrincipal !== null && $this->currentPrincipal->id() === $userId) {
            return $this->currentPrincipal;
        }

        return $this->revalidateSession()['user'];
    }

    public function destroySession(): void
    {
        $_SESSION = [];
        $this->currentPrincipal = null;

        if (filter_var(ini_get('session.use_cookies'), FILTER_VALIDATE_BOOLEAN)) {
            $sessionName = session_name();
            if (is_string($sessionName) && $sessionName !== '') {
                $params = session_get_cookie_params();
                $cookieOptions = [
                    'expires' => time() - 42000,
                    'path' => $params['path'],
                    'domain' => $params['domain'],
                    'secure' => (bool) $params['secure'],
                    'httponly' => (bool) $params['httponly'],
                ];

                if ($params['samesite'] !== '') {
                    $cookieOptions['samesite'] = $params['samesite'];
                }

                if (!headers_sent()) {
                    setcookie($sessionName, '', $cookieOptions);
                }
            }
        }

        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
    }

    private function sessionUserId(): ?int
    {
        if (!isset($_SESSION['user']) || !is_array($_SESSION['user'])) {
            return null;
        }

        $userId = $_SESSION['user']['id'] ?? null;

        return is_int($userId) && $userId > 0 ? $userId : null;
    }
}
