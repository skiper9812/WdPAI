<?php

declare(strict_types=1);

namespace App\Service;

use App\Model\Dormitory;
use App\Model\User;
use App\Repository\AuditLogRepository;
use App\Repository\DormitoryRepository;
use App\Repository\UserRepository;
use App\Support\CampusClock;
use App\Support\LogSanitizer;
use DateTimeImmutable;
use DateTimeZone;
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

    public const MAX_IDENTIFIER_LENGTH = 64;
    public const MIN_PASSWORD_LENGTH = 8;
    public const MAX_PASSWORD_LENGTH = 128;

    private const MAX_FULL_NAME_LENGTH = 120;
    private const MIN_FULL_NAME_LENGTH = 2;
    private const MAX_EMAIL_LENGTH = 255;
    private const MIN_IDENTIFIER_LENGTH = 3;
    private const VERIFICATION_TTL_HOURS = 24;
    private const PASSWORD_RESET_TTL_MINUTES = 60;
    private const MAGIC_LOGIN_TTL_MINUTES = 15;

    /**
     * Precomputed Argon2id hash (m=65536,t=4,p=1) verified when no user row matches
     * so unknown-account and wrong-password login paths stay timing-balanced (BINGO B1).
     */
    private const DUMMY_ARGON2ID_HASH = '$argon2id$v=19$m=65536,t=4,p=1$NVJHL2ZIeXNDTWhBNlVCbw$hq8tz+hFbc92npZfcIgASuHrF8Ro17QE94I4acflKsc';

    private ?User $currentPrincipal = null;
    private string $lastSessionStatus = self::SESSION_UNAUTHENTICATED;

    public function __construct(
        private readonly UserRepository $userRepository,
        private readonly ?DormitoryRepository $dormitoryRepository = null,
        private readonly ?MailService $mailService = null,
        private readonly ?Translator $translator = null,
        private readonly ?AuditLogRepository $auditLogRepository = null,
        private readonly ?RateLimiter $rateLimiter = null,
        private readonly ?CampusClock $clock = null,
    ) {
    }

    public function hashPassword(string $plainPassword): string
    {
        if (!defined('PASSWORD_ARGON2ID')) {
            throw new RuntimeException('PASSWORD_ARGON2ID is not available in this PHP runtime.');
        }

        return password_hash($plainPassword, PASSWORD_ARGON2ID);
    }

    public function authenticate(
        int $dormitoryId,
        string $identifier,
        string $password,
        string $ipAddress = 'unknown',
        string $userAgent = '',
    ): AuthResult {
        $identifierInvalidBytes = str_contains($identifier, "\0") || !mb_check_encoding($identifier, 'UTF-8');
        $passwordInvalidBytes = str_contains($password, "\0") || !mb_check_encoding($password, 'UTF-8');
        if ($identifierInvalidBytes || $passwordInvalidBytes) {
            $invalidFields = [];
            if ($identifierInvalidBytes) {
                $invalidFields[] = 'identifier';
            }
            if ($passwordInvalidBytes) {
                $invalidFields[] = 'password';
            }

            $reason = (str_contains($identifier, "\0") || str_contains($password, "\0"))
                ? 'reason=nul_byte'
                : 'reason=invalid_utf8';

            $this->recordAuthAudit(
                eventType: AuditLogRepository::EVENT_LOGIN_INPUT_REJECTED,
                ipAddress: $ipAddress,
                userId: null,
                dormitoryId: $dormitoryId > 0 ? $dormitoryId : null,
                identifierAttempted: $identifier,
                userAgent: $userAgent,
                details: $reason,
                emitServerLog: true,
            );

            return AuthResult::invalidInput('auth.error.invalid_input', $invalidFields);
        }

        $cleanIdentifier = trim($identifier);
        $identifierTooLong = strlen($cleanIdentifier) > self::MAX_IDENTIFIER_LENGTH
            || mb_strlen($cleanIdentifier, 'UTF-8') > self::MAX_IDENTIFIER_LENGTH;
        $passwordTooLong = strlen($password) > self::MAX_PASSWORD_LENGTH;

        if ($identifierTooLong || $passwordTooLong) {
            $invalidFields = [];
            if ($identifierTooLong) {
                $invalidFields[] = 'identifier';
            }
            if ($passwordTooLong) {
                $invalidFields[] = 'password';
            }

            $errorKey = match (true) {
                $identifierTooLong && $passwordTooLong => 'auth.error.input_too_long',
                $identifierTooLong => 'auth.error.identifier_too_long',
                default => 'auth.error.password_too_long',
            };

            $this->recordAuthAudit(
                eventType: AuditLogRepository::EVENT_LOGIN_INPUT_REJECTED,
                ipAddress: $ipAddress,
                userId: null,
                dormitoryId: $dormitoryId > 0 ? $dormitoryId : null,
                identifierAttempted: $cleanIdentifier,
                userAgent: $userAgent,
                details: 'reason=length_exceeded',
                emitServerLog: true,
            );

            return AuthResult::invalidInput($errorKey, $invalidFields);
        }

        if ($dormitoryId <= 0 || $cleanIdentifier === '' || $password === '') {
            $invalidFields = [];
            if ($dormitoryId <= 0) {
                $invalidFields[] = 'dormitory_id';
            }
            if ($cleanIdentifier === '') {
                $invalidFields[] = 'identifier';
            }
            if ($password === '') {
                $invalidFields[] = 'password';
            }

            return AuthResult::invalidInput('auth.error.missing_fields', $invalidFields);
        }

        if ($this->rateLimiter !== null) {
            $limitState = $this->rateLimiter->checkLoginAttempt($dormitoryId, $cleanIdentifier, $ipAddress);
            if (!$limitState['allowed']) {
                $retryAfter = max(1, $limitState['retry_after']);
                $this->recordAuthAudit(
                    eventType: AuditLogRepository::EVENT_LOGIN_RATE_LIMITED,
                    ipAddress: $ipAddress,
                    userId: null,
                    dormitoryId: $dormitoryId,
                    identifierAttempted: $cleanIdentifier,
                    userAgent: $userAgent,
                    details: sprintf('scope=%s;retry_after=%d', $limitState['scope'] ?? 'unknown', $retryAfter),
                    emitServerLog: true,
                );

                return AuthResult::rateLimited($retryAfter);
            }
        }

        $user = $this->userRepository->findForAuthentication($dormitoryId, $cleanIdentifier);

        if ($user === null) {
            // Execute constant-cost Argon2id dummy verification so unknown accounts match wrong-password timing.
            password_verify($password, self::DUMMY_ARGON2ID_HASH);

            $this->recordAuthAudit(
                eventType: AuditLogRepository::EVENT_LOGIN_FAILED,
                ipAddress: $ipAddress,
                userId: null,
                dormitoryId: $dormitoryId,
                identifierAttempted: $cleanIdentifier,
                userAgent: $userAgent,
                details: 'reason=invalid_credentials',
                emitServerLog: true,
            );

            return AuthResult::invalidCredentials();
        }

        if (!$user->verifyPassword($password)) {
            $this->recordAuthAudit(
                eventType: AuditLogRepository::EVENT_LOGIN_FAILED,
                ipAddress: $ipAddress,
                userId: $user->id(),
                dormitoryId: $dormitoryId,
                identifierAttempted: $cleanIdentifier,
                userAgent: $userAgent,
                details: 'reason=invalid_credentials',
                emitServerLog: true,
            );

            return AuthResult::invalidCredentials();
        }

        // Check block and verification status only after valid password verification to avoid enumeration.
        if ($user->isBlocked()) {
            $this->recordAuthAudit(
                eventType: AuditLogRepository::EVENT_LOGIN_BLOCKED,
                ipAddress: $ipAddress,
                userId: $user->id(),
                dormitoryId: $user->dormitoryId(),
                identifierAttempted: $cleanIdentifier,
                userAgent: $userAgent,
                details: 'reason=account_blocked',
                emitServerLog: true,
            );

            return AuthResult::accountBlocked();
        }

        if (!$user->isEmailVerified()) {
            $this->recordAuthAudit(
                eventType: AuditLogRepository::EVENT_LOGIN_UNVERIFIED,
                ipAddress: $ipAddress,
                userId: $user->id(),
                dormitoryId: $user->dormitoryId(),
                identifierAttempted: $cleanIdentifier,
                userAgent: $userAgent,
                details: 'reason=email_unverified',
                emitServerLog: true,
            );

            return AuthResult::emailUnverified();
        }

        if (defined('PASSWORD_ARGON2ID') && $user->passwordNeedsRehash(PASSWORD_ARGON2ID)) {
            $upgradedHash = $this->hashPassword($password);
            $this->userRepository->updatePasswordHash($user->id(), $upgradedHash);
        }

        $this->recordAuthAudit(
            eventType: AuditLogRepository::EVENT_LOGIN_SUCCESS,
            ipAddress: $ipAddress,
            userId: $user->id(),
            dormitoryId: $user->dormitoryId(),
            identifierAttempted: $cleanIdentifier,
            userAgent: $userAgent,
            details: '',
            emitServerLog: false,
        );

        return AuthResult::authenticated($user);
    }

    public function recordLogout(
        int $userId,
        int $dormitoryId,
        string $identifier,
        string $ipAddress = 'unknown',
        string $userAgent = '',
    ): void {
        $this->recordAuthAudit(
            eventType: AuditLogRepository::EVENT_LOGOUT,
            ipAddress: $ipAddress,
            userId: $userId,
            dormitoryId: $dormitoryId,
            identifierAttempted: $identifier !== '' ? $identifier : null,
            userAgent: $userAgent,
            details: '',
            emitServerLog: false,
        );
    }

    public function establishSession(User $user): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }

        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        $_SESSION['user'] = $user->toSessionArray();
        $this->currentPrincipal = $user->withoutPasswordHash();
        $this->lastSessionStatus = self::SESSION_VALID;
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
            $this->lastSessionStatus = self::SESSION_UNAUTHENTICATED;

            return [
                'status' => self::SESSION_UNAUTHENTICATED,
                'user' => null,
            ];
        }

        $principal = $this->userRepository->findAuthPrincipalById($userId);
        if ($principal === null) {
            $this->destroySession();
            $this->lastSessionStatus = self::SESSION_USER_MISSING;

            return [
                'status' => self::SESSION_USER_MISSING,
                'user' => null,
            ];
        }

        if ($principal->isBlocked()) {
            $this->destroySession();
            $this->lastSessionStatus = self::SESSION_ACCOUNT_BLOCKED;

            return [
                'status' => self::SESSION_ACCOUNT_BLOCKED,
                'user' => null,
            ];
        }

        if (!$principal->isEmailVerified()) {
            $this->destroySession();
            $this->lastSessionStatus = self::SESSION_UNAUTHENTICATED;

            return [
                'status' => self::SESSION_UNAUTHENTICATED,
                'user' => null,
            ];
        }

        $sessionVersion = $_SESSION['user']['session_version'] ?? null;
        if (!is_int($sessionVersion) || $sessionVersion !== $principal->sessionVersion()) {
            $this->destroySession();
            $this->lastSessionStatus = self::SESSION_UNAUTHENTICATED;

            return [
                'status' => self::SESSION_UNAUTHENTICATED,
                'user' => null,
            ];
        }

        $_SESSION['user'] = $principal->toSessionArray();
        $this->currentPrincipal = $principal;
        $this->lastSessionStatus = self::SESSION_VALID;

        return [
            'status' => self::SESSION_VALID,
            'user' => $principal,
        ];
    }

    public function lastSessionStatus(): string
    {
        return $this->lastSessionStatus;
    }

    public function currentPrincipal(): ?User
    {
        $userId = $this->sessionUserId();
        if ($userId === null) {
            $this->currentPrincipal = null;
            if ($this->lastSessionStatus === self::SESSION_VALID) {
                $this->lastSessionStatus = self::SESSION_UNAUTHENTICATED;
            }

            return null;
        }

        if ($this->currentPrincipal !== null && $this->currentPrincipal->id() === $userId) {
            $this->lastSessionStatus = self::SESSION_VALID;

            return $this->currentPrincipal;
        }

        return $this->revalidateSession()['user'];
    }

    public function destroySession(): void
    {
        $_SESSION = [];
        $this->currentPrincipal = null;
        $this->lastSessionStatus = self::SESSION_UNAUTHENTICATED;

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

    public function registerStudent(
        string $fullName,
        string $email,
        string $identifier,
        ?int $dormitoryId,
        string $password,
        string $passwordConfirm,
        bool $privacyConsent,
        string $verificationBaseUrl,
    ): RegistrationResult {
        $inputs = [$fullName, $email, $identifier, $password, $passwordConfirm];
        foreach ($inputs as $rawValue) {
            if (str_contains($rawValue, "\0")) {
                return RegistrationResult::validationFailed('auth.register.error.invalid_input', []);
            }
        }

        $cleanName = preg_replace('/\s+/u', ' ', trim($fullName)) ?? '';
        $cleanEmail = mb_strtolower(trim($email), 'UTF-8');
        $cleanIdentifier = trim($identifier);

        $missingFields = [];
        if ($cleanName === '') {
            $missingFields[] = 'full_name';
        }
        if ($cleanEmail === '') {
            $missingFields[] = 'email';
        }
        if ($cleanIdentifier === '') {
            $missingFields[] = 'identifier';
        }
        if ($dormitoryId === null || $dormitoryId <= 0) {
            $missingFields[] = 'dormitory_id';
        }
        if ($password === '') {
            $missingFields[] = 'password';
        }
        if ($passwordConfirm === '') {
            $missingFields[] = 'password_confirm';
        }

        if ($missingFields !== []) {
            return RegistrationResult::validationFailed('auth.register.error.missing_fields', $missingFields);
        }

        if (mb_strlen($cleanName, 'UTF-8') < self::MIN_FULL_NAME_LENGTH
            || mb_strlen($cleanName, 'UTF-8') > self::MAX_FULL_NAME_LENGTH
        ) {
            return RegistrationResult::validationFailed('auth.register.error.full_name_length', ['full_name']);
        }

        if (strlen($cleanEmail) > self::MAX_EMAIL_LENGTH
            || filter_var($cleanEmail, FILTER_VALIDATE_EMAIL) === false
        ) {
            return RegistrationResult::validationFailed('auth.register.error.invalid_email', ['email']);
        }

        if (strlen($cleanIdentifier) < self::MIN_IDENTIFIER_LENGTH
            || strlen($cleanIdentifier) > self::MAX_IDENTIFIER_LENGTH
            || preg_match('/^[A-Za-z0-9_-]{3,64}$/', $cleanIdentifier) !== 1
        ) {
            return RegistrationResult::validationFailed('auth.register.error.invalid_identifier', ['identifier']);
        }

        $dormitory = $dormitoryId !== null ? $this->dormitoryRepository?->findById($dormitoryId) : null;
        if ($dormitory === null) {
            return RegistrationResult::validationFailed('auth.register.error.invalid_dormitory', ['dormitory_id']);
        }

        $passwordPolicyError = $this->validateNewPasswordPolicy($password, $passwordConfirm);
        if ($passwordPolicyError !== null) {
            return RegistrationResult::validationFailed(
                $passwordPolicyError['errorKey'],
                $passwordPolicyError['invalidFields'],
            );
        }

        if (!$privacyConsent) {
            return RegistrationResult::validationFailed('auth.register.error.privacy_consent', ['privacy_consent']);
        }

        // Hash before checking uniqueness so duplicate submissions take comparable Argon2id time (C4).
        $passwordHash = $this->hashPassword($password);

        if ($this->userRepository->existsByEmailOrDormitoryIdentifier($cleanEmail, $dormitory->id(), $cleanIdentifier)) {
            return RegistrationResult::submitted();
        }

        $rawToken = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $rawToken);
        $expiresAt = (new DateTimeImmutable(sprintf('+%d hours', self::VERIFICATION_TTL_HOURS), new DateTimeZone('UTC')))
            ->format('Y-m-d H:i:sP');

        $createdUser = $this->userRepository->createStudent(
            dormitoryId: $dormitory->id(),
            identifier: $cleanIdentifier,
            email: $cleanEmail,
            passwordHash: $passwordHash,
            fullName: $cleanName,
            verificationTokenHash: $tokenHash,
            verificationExpiresAt: $expiresAt,
        );

        if ($createdUser !== null) {
            $this->sendVerificationEmail($cleanEmail, $cleanName, $dormitory, $rawToken, $verificationBaseUrl);
        }

        return RegistrationResult::submitted();
    }

    public function verifyRegistrationToken(string $rawToken): bool
    {
        $normalizedToken = strtolower(trim($rawToken));
        if (preg_match('/^[a-f0-9]{64}$/', $normalizedToken) !== 1) {
            return false;
        }

        $tokenHash = hash('sha256', $normalizedToken);

        return $this->userRepository->verifyEmailByTokenHash($tokenHash);
    }

    /**
     * @return array{submitted: bool, errorKey: ?string, invalidFields: list<string>}
     */
    public function requestPasswordReset(string $email, string $baseUrl): array
    {
        if (str_contains($email, "\0")) {
            return [
                'submitted' => false,
                'errorKey' => 'auth.register.error.invalid_input',
                'invalidFields' => ['email'],
            ];
        }

        $cleanEmail = mb_strtolower(trim($email), 'UTF-8');
        if ($cleanEmail === ''
            || strlen($cleanEmail) > self::MAX_EMAIL_LENGTH
            || filter_var($cleanEmail, FILTER_VALIDATE_EMAIL) === false
        ) {
            return [
                'submitted' => false,
                'errorKey' => 'auth.register.error.invalid_email',
                'invalidFields' => ['email'],
            ];
        }

        $user = $this->userRepository->findActiveAccountByEmail($cleanEmail);
        if ($user !== null && $user->email() !== null) {
            $rawToken = bin2hex(random_bytes(32));
            $tokenHash = hash('sha256', $rawToken);
            $expiresAt = (new DateTimeImmutable(
                sprintf('+%d minutes', self::PASSWORD_RESET_TTL_MINUTES),
                new DateTimeZone('UTC'),
            ))->format('Y-m-d H:i:sP');

            if ($this->userRepository->setPasswordResetToken($user->id(), $tokenHash, $expiresAt)) {
                $this->sendPasswordResetEmail($user->email(), $user->fullName(), $rawToken, $baseUrl);
            }
        }

        return [
            'submitted' => true,
            'errorKey' => null,
            'invalidFields' => [],
        ];
    }

    public function isPasswordResetTokenValid(string $rawToken): bool
    {
        $normalizedToken = strtolower(trim($rawToken));
        if (preg_match('/^[a-f0-9]{64}$/', $normalizedToken) !== 1) {
            return false;
        }

        return $this->userRepository->hasValidPasswordResetToken(hash('sha256', $normalizedToken));
    }

    /**
     * Validate a new password + confirmation against the shared portal policy
     * (valid UTF-8 without NUL bytes, 8-128 length, at least one letter and one digit, exact match).
     *
     * @return array{errorKey: string, invalidFields: list<string>}|null
     */
    public function validateNewPasswordPolicy(
        string $password,
        string $passwordConfirm,
        string $passwordField = 'password',
        string $confirmField = 'password_confirm',
    ): ?array {
        $passwordBadBytes = str_contains($password, "\0") || !mb_check_encoding($password, 'UTF-8');
        $confirmBadBytes = str_contains($passwordConfirm, "\0") || !mb_check_encoding($passwordConfirm, 'UTF-8');
        if ($passwordBadBytes || $confirmBadBytes) {
            $invalidFields = [];
            if ($passwordBadBytes) {
                $invalidFields[] = $passwordField;
            }
            if ($confirmBadBytes) {
                $invalidFields[] = $confirmField;
            }

            return [
                'errorKey' => 'auth.register.error.invalid_input',
                'invalidFields' => $invalidFields,
            ];
        }

        $passwordLength = mb_strlen($password, 'UTF-8');
        if ($passwordLength < self::MIN_PASSWORD_LENGTH || strlen($password) > self::MAX_PASSWORD_LENGTH) {
            return [
                'errorKey' => 'auth.register.error.password_length',
                'invalidFields' => [$passwordField],
            ];
        }

        if (preg_match('/\p{L}/u', $password) !== 1 || preg_match('/[0-9]/', $password) !== 1) {
            return [
                'errorKey' => 'auth.register.error.password_strength',
                'invalidFields' => [$passwordField],
            ];
        }

        if (strlen($passwordConfirm) > self::MAX_PASSWORD_LENGTH || !hash_equals($password, $passwordConfirm)) {
            return [
                'errorKey' => 'auth.register.error.password_mismatch',
                'invalidFields' => [$confirmField],
            ];
        }

        return null;
    }

    /**
     * @return array{status: string, errorKey: ?string, invalidFields: list<string>}
     */
    public function resetPasswordWithToken(
        string $rawToken,
        string $password,
        string $passwordConfirm,
    ): array {
        if (str_contains($rawToken, "\0") || str_contains($password, "\0") || str_contains($passwordConfirm, "\0")) {
            return [
                'status' => 'validation_failed',
                'errorKey' => 'auth.register.error.invalid_input',
                'invalidFields' => [],
            ];
        }

        $normalizedToken = strtolower(trim($rawToken));
        if (preg_match('/^[a-f0-9]{64}$/', $normalizedToken) !== 1) {
            return [
                'status' => 'invalid_token',
                'errorKey' => 'auth.reset_password.invalid_token',
                'invalidFields' => [],
            ];
        }

        $missingFields = [];
        if ($password === '') {
            $missingFields[] = 'password';
        }
        if ($passwordConfirm === '') {
            $missingFields[] = 'password_confirm';
        }
        if ($missingFields !== []) {
            return [
                'status' => 'validation_failed',
                'errorKey' => 'auth.register.error.missing_fields',
                'invalidFields' => $missingFields,
            ];
        }

        $passwordPolicyError = $this->validateNewPasswordPolicy($password, $passwordConfirm);
        if ($passwordPolicyError !== null) {
            return [
                'status' => 'validation_failed',
                'errorKey' => $passwordPolicyError['errorKey'],
                'invalidFields' => $passwordPolicyError['invalidFields'],
            ];
        }

        $passwordHash = $this->hashPassword($password);
        $updated = $this->userRepository->resetPasswordByTokenHash(hash('sha256', $normalizedToken), $passwordHash);
        if (!$updated) {
            return [
                'status' => 'invalid_token',
                'errorKey' => 'auth.reset_password.invalid_token',
                'invalidFields' => [],
            ];
        }

        return [
            'status' => 'success',
            'errorKey' => null,
            'invalidFields' => [],
        ];
    }

    public function requestMagicLoginLink(int $dormitoryId, string $identifier, string $baseUrl): void
    {
        $cleanIdentifier = trim($identifier);
        if ($dormitoryId <= 0 || $cleanIdentifier === '' || str_contains($cleanIdentifier, "\0")
            || !mb_check_encoding($cleanIdentifier, 'UTF-8')
            || strlen($cleanIdentifier) > self::MAX_IDENTIFIER_LENGTH
        ) {
            return;
        }

        $user = $this->userRepository->findActiveAccountForMagicLogin($dormitoryId, $cleanIdentifier);
        if ($user === null || $user->email() === null) {
            return;
        }

        $rawToken = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $rawToken);
        $expiresAt = (new DateTimeImmutable(
            sprintf('+%d minutes', self::MAGIC_LOGIN_TTL_MINUTES),
            new DateTimeZone('UTC'),
        ))->format('Y-m-d H:i:sP');

        if ($this->userRepository->setMagicLoginToken($user->id(), $tokenHash, $expiresAt)) {
            $this->sendMagicLoginEmail($user->email(), $user->fullName(), $rawToken, $baseUrl);
        }
    }

    public function isMagicLoginTokenValid(string $rawToken): bool
    {
        $normalizedToken = strtolower(trim($rawToken));
        if (preg_match('/^[a-f0-9]{64}$/', $normalizedToken) !== 1) {
            return false;
        }

        return $this->userRepository->hasValidMagicLoginToken(hash('sha256', $normalizedToken));
    }

    public function authenticateWithMagicToken(string $rawToken): ?User
    {
        $normalizedToken = strtolower(trim($rawToken));
        if (preg_match('/^[a-f0-9]{64}$/', $normalizedToken) !== 1) {
            return null;
        }

        return $this->userRepository->consumeMagicLoginToken(hash('sha256', $normalizedToken));
    }

    private function sendPasswordResetEmail(
        string $email,
        string $fullName,
        string $rawToken,
        string $baseUrl,
    ): void {
        if ($this->mailService === null) {
            return;
        }

        $resetUrl = rtrim($baseUrl, '/') . '/reset-password?token=' . urlencode($rawToken);
        $subject = $this->translate('auth.forgot_password.mail_subject', [], 'Portal Mieszkańca PK — Reset hasła');
        $textBody = $this->translate(
            'auth.forgot_password.mail_text',
            [
                'name' => $fullName,
                'url' => $resetUrl,
                'minutes' => (string) self::PASSWORD_RESET_TTL_MINUTES,
            ],
            sprintf(
                "Cześć %s,\n\nOtrzymaliśmy prośbę o zmianę hasła w Portalu Mieszkańca PK.\n"
                . "Aby ustawić nowe hasło, otwórz poniższy link (ważny przez %d min):\n%s\n",
                $fullName,
                self::PASSWORD_RESET_TTL_MINUTES,
                $resetUrl,
            ),
        );

        $escapedName = htmlspecialchars($fullName, ENT_QUOTES, 'UTF-8');
        $escapedUrl = htmlspecialchars($resetUrl, ENT_QUOTES, 'UTF-8');
        $htmlBody = $this->translate(
            'auth.forgot_password.mail_html',
            [
                'name' => $escapedName,
                'url' => $escapedUrl,
                'minutes' => (string) self::PASSWORD_RESET_TTL_MINUTES,
            ],
            sprintf(
                '<p>Cześć <strong>%s</strong>,</p><p>Aby ustawić nowe hasło, kliknij poniższy link (ważny przez %d min):</p>'
                . '<p><a href="%s">Ustaw nowe hasło</a></p>',
                $escapedName,
                self::PASSWORD_RESET_TTL_MINUTES,
                $escapedUrl,
            ),
        );

        $this->mailService->send($email, $subject, $textBody, $htmlBody);
    }

    private function sendMagicLoginEmail(
        string $email,
        string $fullName,
        string $rawToken,
        string $baseUrl,
    ): void {
        if ($this->mailService === null) {
            return;
        }

        $magicUrl = rtrim($baseUrl, '/') . '/login/magic?token=' . urlencode($rawToken);
        $subject = $this->translate('auth.magic_login.mail_subject', [], 'Portal Mieszkańca PK — Jednorazowy link logowania');
        $textBody = $this->translate(
            'auth.magic_login.mail_text',
            [
                'name' => $fullName,
                'url' => $magicUrl,
                'minutes' => (string) self::MAGIC_LOGIN_TTL_MINUTES,
            ],
            sprintf(
                "Cześć %s,\n\nOto Twój jednorazowy link do logowania w Portalu Mieszkańca PK (ważny przez %d min):\n%s\n",
                $fullName,
                self::MAGIC_LOGIN_TTL_MINUTES,
                $magicUrl,
            ),
        );

        $escapedName = htmlspecialchars($fullName, ENT_QUOTES, 'UTF-8');
        $escapedUrl = htmlspecialchars($magicUrl, ENT_QUOTES, 'UTF-8');
        $htmlBody = $this->translate(
            'auth.magic_login.mail_html',
            [
                'name' => $escapedName,
                'url' => $escapedUrl,
                'minutes' => (string) self::MAGIC_LOGIN_TTL_MINUTES,
            ],
            sprintf(
                '<p>Cześć <strong>%s</strong>,</p><p>Kliknij poniższy jednorazowy link, aby się zalogować (ważny przez %d min):</p>'
                . '<p><a href="%s">Zaloguj się do portalu</a></p>',
                $escapedName,
                self::MAGIC_LOGIN_TTL_MINUTES,
                $escapedUrl,
            ),
        );

        $this->mailService->send($email, $subject, $textBody, $htmlBody);
    }

    private function sendVerificationEmail(
        string $email,
        string $fullName,
        Dormitory $dormitory,
        string $rawToken,
        string $verificationBaseUrl,
    ): void {
        if ($this->mailService === null) {
            return;
        }

        $verificationUrl = rtrim($verificationBaseUrl, '/') . '/register/verify?token=' . urlencode($rawToken);
        $dormLabel = $dormitory->displayLabel();

        $subject = $this->translate('auth.register.mail_subject', [], 'Portal Mieszkańca PK — Aktywacja konta');
        $textBody = $this->translate(
            'auth.register.mail_text',
            [
                'name' => $fullName,
                'dormitory' => $dormLabel,
                'url' => $verificationUrl,
                'hours' => (string) self::VERIFICATION_TTL_HOURS,
            ],
            sprintf(
                "Cześć %s,\n\nDziękujemy za rejestrację w Portalu Mieszkańca Domów Studenckich PK (%s).\n"
                . "Aby aktywować konto, otwórz poniższy link (ważny przez %d godz.):\n%s\n",
                $fullName,
                $dormLabel,
                self::VERIFICATION_TTL_HOURS,
                $verificationUrl,
            ),
        );

        $escapedName = htmlspecialchars($fullName, ENT_QUOTES, 'UTF-8');
        $escapedDorm = htmlspecialchars($dormLabel, ENT_QUOTES, 'UTF-8');
        $escapedUrl = htmlspecialchars($verificationUrl, ENT_QUOTES, 'UTF-8');
        $htmlBody = $this->translate(
            'auth.register.mail_html',
            [
                'name' => $escapedName,
                'dormitory' => $escapedDorm,
                'url' => $escapedUrl,
                'hours' => (string) self::VERIFICATION_TTL_HOURS,
            ],
            sprintf(
                '<p>Cześć %s,</p><p>Dziękujemy za rejestrację w Portalu Mieszkańca Domów Studenckich PK (%s).</p>'
                . '<p><a href="%s">Aktywuj konto mieszkańca</a> (link ważny przez %d godz.).</p>',
                $escapedName,
                $escapedDorm,
                $escapedUrl,
                self::VERIFICATION_TTL_HOURS,
            ),
        );

        $this->mailService->send($email, $subject, $textBody, $htmlBody);
    }

    /**
     * @param array<string, string> $params
     */
    private function translate(string $key, array $params, string $fallback): string
    {
        if ($this->translator === null) {
            return $fallback;
        }

        $translated = $this->translator->trans($key, $params);

        return $translated === $key ? $fallback : $translated;
    }

    private function recordAuthAudit(
        string $eventType,
        string $ipAddress,
        ?int $userId,
        ?int $dormitoryId,
        ?string $identifierAttempted,
        string $userAgent,
        string $details,
        bool $emitServerLog,
    ): void {
        $now = $this->clock?->now();

        $this->auditLogRepository?->record(
            eventType: $eventType,
            ipAddress: $ipAddress,
            userId: $userId,
            actorUserId: null,
            dormitoryId: $dormitoryId,
            identifierAttempted: $identifierAttempted,
            userAgent: $userAgent,
            details: $details,
            createdAt: $now,
        );

        if ($emitServerLog) {
            $safeIdentifier = $identifierAttempted !== null
                ? LogSanitizer::redactAndSanitize($identifierAttempted, self::MAX_IDENTIFIER_LENGTH)
                : '';
            $safeIp = LogSanitizer::sanitizeSingleLine($ipAddress, 45);
            $safeDetails = LogSanitizer::redactAndSanitize($details, 120);

            error_log(sprintf(
                '[Portal][Auth] event=%s dorm_id=%s identifier=%s ip=%s%s',
                $eventType,
                $dormitoryId !== null ? (string) $dormitoryId : 'none',
                $safeIdentifier !== '' ? $safeIdentifier : 'none',
                $safeIp !== '' ? $safeIp : 'unknown',
                $safeDetails !== '' ? ' ' . $safeDetails : '',
            ));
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
