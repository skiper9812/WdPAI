<?php

declare(strict_types=1);

namespace App\Service;

use App\Auth\Authorization;
use App\Auth\Caller;
use App\Http\HttpException;
use App\Repository\AuditLogRepository;
use App\Repository\UserRepository;
use App\Support\CampusClock;
use App\Support\LogSanitizer;
use DateTimeImmutable;
use PDO;
use Throwable;

/**
 * Coordinates authenticated self-service profile mutations such as
 * password updates (with session_version eviction) and account self-deletion.
 */
final class ProfileService
{
    private readonly CampusClock $resolvedClock;

    public function __construct(
        private readonly PDO $connection,
        private readonly UserRepository $userRepository,
        private readonly AuthService $authService,
        private readonly Authorization $authorization,
        private readonly ?MailService $mailService = null,
        private readonly ?Translator $translator = null,
        private readonly ?AuditLogRepository $auditLogRepository = null,
        ?CampusClock $clock = null,
    ) {
        $this->resolvedClock = $clock ?? new CampusClock();
    }

    /**
     * Verify current password, apply shared password policy, persist new PASSWORD_ARGON2ID hash,
     * increment users.session_version to evict other sessions, rotate current session & CSRF token,
     * record secret-free audit log, and optionally send a localized security alert e-mail.
     *
     * @return array{
     *     status: string,
     *     errorKey: ?string,
     *     errorParams: array<string, string>,
     *     invalidFields: list<string>,
     *     sessionVersion: ?int
     * }
     */
    public function changePassword(
        Caller $caller,
        string $currentPassword,
        string $newPassword,
        string $newPasswordConfirm,
        string $ipAddress = 'unknown',
        string $userAgent = '',
    ): array {
        if (
            !$caller->isActive()
            || !$this->authorization->can($caller, Authorization::ACTION_PROFILE_MANAGE, ['userId' => $caller->userId])
        ) {
            throw HttpException::forbidden();
        }

        $fieldValues = [
            'current_password' => $currentPassword,
            'new_password' => $newPassword,
            'new_password_confirm' => $newPasswordConfirm,
        ];

        $badByteFields = [];
        foreach ($fieldValues as $field => $value) {
            if (str_contains($value, "\0") || !mb_check_encoding($value, 'UTF-8')) {
                $badByteFields[] = $field;
            }
        }
        if ($badByteFields !== []) {
            return $this->validationError('profile.security.err_invalid_input', [], $badByteFields);
        }

        $missingFields = [];
        foreach ($fieldValues as $field => $value) {
            if ($value === '') {
                $missingFields[] = $field;
            }
        }
        if ($missingFields !== []) {
            return $this->validationError('profile.security.err_missing', [], $missingFields);
        }

        // Enforce length limits before running Argon2id verification or hashing (Security Bingo D2).
        if (strlen($currentPassword) > AuthService::MAX_PASSWORD_LENGTH) {
            return $this->validationError(
                'auth.error.password_too_long',
                ['max' => (string) AuthService::MAX_PASSWORD_LENGTH],
                ['current_password'],
            );
        }
        if (strlen($newPassword) > AuthService::MAX_PASSWORD_LENGTH) {
            return $this->validationError('auth.register.error.password_length', [], ['new_password']);
        }
        if (strlen($newPasswordConfirm) > AuthService::MAX_PASSWORD_LENGTH) {
            return $this->validationError('auth.register.error.password_mismatch', [], ['new_password_confirm']);
        }

        $authUser = $this->userRepository->findForAuthenticationById($caller->userId);
        if ($authUser === null || $authUser->isBlocked() || !$authUser->isEmailVerified()) {
            $this->authService->destroySession();
            throw HttpException::unauthenticated();
        }

        if (!$authUser->verifyPassword($currentPassword)) {
            return $this->validationError('profile.security.err_current_wrong', [], ['current_password']);
        }

        $policyError = $this->authService->validateNewPasswordPolicy(
            $newPassword,
            $newPasswordConfirm,
            'new_password',
            'new_password_confirm',
        );
        if ($policyError !== null) {
            return $this->validationError($policyError['errorKey'], [], $policyError['invalidFields']);
        }

        if (hash_equals($currentPassword, $newPassword)) {
            return $this->validationError('profile.security.err_same_password', [], ['new_password']);
        }

        $newHash = $this->authService->hashPassword($newPassword);
        $now = $this->resolvedClock->now();

        $this->connection->beginTransaction();
        try {
            $newSessionVersion = $this->userRepository->updatePasswordAndBumpSessionVersion(
                $authUser->id(),
                $newHash,
            );
            if ($newSessionVersion === null) {
                $this->connection->rollBack();
                $this->authService->destroySession();
                throw HttpException::unauthenticated();
            }

            $this->auditLogRepository?->record(
                eventType: AuditLogRepository::EVENT_PASSWORD_CHANGED,
                ipAddress: $ipAddress,
                userId: $authUser->id(),
                actorUserId: $authUser->id(),
                dormitoryId: $authUser->dormitoryId(),
                identifierAttempted: $authUser->identifier(),
                userAgent: $userAgent,
                details: 'source=profile_settings',
                createdAt: $now,
            );

            $this->connection->commit();
        } catch (Throwable $exception) {
            if ($this->connection->inTransaction()) {
                $this->connection->rollBack();
            }

            throw $exception;
        }

        $updatedPrincipal = $this->userRepository->findAuthPrincipalById($authUser->id());
        if ($updatedPrincipal === null) {
            $this->authService->destroySession();
            throw HttpException::unauthenticated();
        }

        // Regenerate current session ID, rotate CSRF token, and sync incremented session_version.
        $this->authService->establishSession($updatedPrincipal);

        if ($updatedPrincipal->email() !== null) {
            $this->sendPasswordChangedEmail($updatedPrincipal->email(), $updatedPrincipal->fullName(), $now);
        }

        return [
            'status' => 'success',
            'errorKey' => null,
            'errorParams' => [],
            'invalidFields' => [],
            'sessionVersion' => $newSessionVersion,
        ];
    }

    /**
     * Verify current password and explicit confirmation, enforce the transactional
     * last-active-admin safeguard, permanently delete the caller's user row, record
     * a secret-free audit event, destroy the active session, and optionally send a notice.
     *
     * @return array{
     *     status: string,
     *     errorKey: ?string,
     *     errorParams: array<string, string>,
     *     invalidFields: list<string>
     * }
     */
    public function deleteAccount(
        Caller $caller,
        string $currentPassword,
        bool $confirmed,
        string $ipAddress = 'unknown',
        string $userAgent = '',
    ): array {
        if (
            !$caller->isActive()
            || !$this->authorization->can($caller, Authorization::ACTION_PROFILE_MANAGE, ['userId' => $caller->userId])
        ) {
            throw HttpException::forbidden();
        }

        if (str_contains($currentPassword, "\0") || !mb_check_encoding($currentPassword, 'UTF-8')) {
            return $this->deleteResult('validation_failed', 'profile.danger.err_invalid_input', [], ['current_password']);
        }

        if ($currentPassword === '') {
            $invalidFields = ['current_password'];
            if (!$confirmed) {
                $invalidFields[] = 'confirm_delete';
            }

            return $this->deleteResult('validation_failed', 'profile.danger.err_password', [], $invalidFields);
        }

        // Enforce password length cap before running Argon2id verification (Security Bingo D2).
        if (strlen($currentPassword) > AuthService::MAX_PASSWORD_LENGTH) {
            return $this->deleteResult(
                'validation_failed',
                'auth.error.password_too_long',
                ['max' => (string) AuthService::MAX_PASSWORD_LENGTH],
                ['current_password'],
            );
        }

        if (!$confirmed) {
            return $this->deleteResult('validation_failed', 'profile.danger.err_confirm', [], ['confirm_delete']);
        }

        $authUser = $this->userRepository->findForAuthenticationById($caller->userId);
        if ($authUser === null || $authUser->isBlocked() || !$authUser->isEmailVerified()) {
            $this->authService->destroySession();
            throw HttpException::unauthenticated();
        }

        if (!$authUser->verifyPassword($currentPassword)) {
            return $this->deleteResult('validation_failed', 'profile.danger.err_current_wrong', [], ['current_password']);
        }

        $now = $this->resolvedClock->now();
        $userEmail = $authUser->email();
        $userFullName = $authUser->fullName();
        $userRole = $authUser->role();

        $this->connection->beginTransaction();
        try {
            if ($userRole === Caller::ROLE_ADMIN) {
                $activeAdminIds = $this->userRepository->lockActiveAdminIds();
                $hasAnotherActiveAdmin = false;
                foreach ($activeAdminIds as $adminId) {
                    if ($adminId !== $authUser->id()) {
                        $hasAnotherActiveAdmin = true;
                        break;
                    }
                }

                if (!$hasAnotherActiveAdmin) {
                    $this->connection->rollBack();

                    return $this->deleteResult('last_admin', 'profile.danger.err_last_admin', [], []);
                }
            }

            if (!$this->userRepository->deleteById($authUser->id())) {
                $this->connection->rollBack();
                $this->authService->destroySession();
                throw HttpException::unauthenticated();
            }

            $this->auditLogRepository?->record(
                eventType: AuditLogRepository::EVENT_ACCOUNT_SELF_DELETED,
                ipAddress: $ipAddress,
                userId: null,
                actorUserId: null,
                dormitoryId: $authUser->dormitoryId(),
                identifierAttempted: $authUser->identifier(),
                userAgent: $userAgent,
                details: 'source=profile_settings;role=' . $userRole,
                createdAt: $now,
            );

            $this->connection->commit();
        } catch (Throwable $exception) {
            if ($this->connection->inTransaction()) {
                $this->connection->rollBack();
            }

            throw $exception;
        }

        $this->authService->destroySession();

        if ($userEmail !== null) {
            $this->sendAccountDeletedEmail($userEmail, $userFullName, $now);
        }

        return [
            'status' => 'success',
            'errorKey' => null,
            'errorParams' => [],
            'invalidFields' => [],
        ];
    }

    /**
     * @param array<string, string> $errorParams
     * @param list<string> $invalidFields
     * @return array{
     *     status: string,
     *     errorKey: string,
     *     errorParams: array<string, string>,
     *     invalidFields: list<string>
     * }
     */
    private function deleteResult(
        string $status,
        string $errorKey,
        array $errorParams,
        array $invalidFields,
    ): array {
        return [
            'status' => $status,
            'errorKey' => $errorKey,
            'errorParams' => $errorParams,
            'invalidFields' => $invalidFields,
        ];
    }

    /**
     * @param array<string, string> $errorParams
     * @param list<string> $invalidFields
     * @return array{
     *     status: string,
     *     errorKey: string,
     *     errorParams: array<string, string>,
     *     invalidFields: list<string>,
     *     sessionVersion: null
     * }
     */
    private function validationError(string $errorKey, array $errorParams, array $invalidFields): array
    {
        return [
            'status' => 'validation_failed',
            'errorKey' => $errorKey,
            'errorParams' => $errorParams,
            'invalidFields' => $invalidFields,
            'sessionVersion' => null,
        ];
    }

    private function sendPasswordChangedEmail(
        string $email,
        string $fullName,
        DateTimeImmutable $changedAt,
    ): void {
        if ($this->mailService === null) {
            return;
        }

        $timestamp = $changedAt->format('Y-m-d H:i');
        $subject = $this->translate(
            'profile.security.mail_subject',
            [],
            'Portal Mieszkańca PK — Powiadomienie o zmianie hasła',
        );
        $textBody = $this->translate(
            'profile.security.mail_text',
            [
                'name' => $fullName,
                'time' => $timestamp,
            ],
            sprintf(
                "Cześć %s,\n\nHasło do Twojego konta w Portalu Mieszkańca PK zostało zmienione (%s).\n"
                . "Wszystkie pozostałe aktywne sesje na innych urządzeniach zostały wylogowane.\n"
                . "Jeśli to nie Ty dokonałeś tej zmiany, skontaktuj się niezwłocznie z administracją (akademiki@pk.edu.pl).\n",
                $fullName,
                $timestamp,
            ),
        );

        $escapedName = htmlspecialchars($fullName, ENT_QUOTES, 'UTF-8');
        $escapedTime = htmlspecialchars($timestamp, ENT_QUOTES, 'UTF-8');
        $htmlBody = $this->translate(
            'profile.security.mail_html',
            [
                'name' => $escapedName,
                'time' => $escapedTime,
            ],
            sprintf(
                '<p>Cześć <strong>%s</strong>,</p>'
                . '<p>Hasło do Twojego konta w Portalu Mieszkańca PK zostało zmienione (%s).</p>'
                . '<p>Wszystkie pozostałe aktywne sesje na innych urządzeniach zostały wylogowane.</p>'
                . '<p>Jeśli to nie Ty dokonałeś tej zmiany, skontaktuj się niezwłocznie z administracją (akademiki@pk.edu.pl).</p>',
                $escapedName,
                $escapedTime,
            ),
        );

        $this->sendBestEffortSecurityEmail(
            email: $email,
            subject: $subject,
            textBody: $textBody,
            htmlBody: $htmlBody,
            failureEvent: 'password_changed_mail_failed',
        );
    }

    private function sendAccountDeletedEmail(
        string $email,
        string $fullName,
        DateTimeImmutable $deletedAt,
    ): void {
        if ($this->mailService === null) {
            return;
        }

        $timestamp = $deletedAt->format('Y-m-d H:i');
        $subject = $this->translate(
            'profile.danger.mail_subject',
            [],
            'Portal Mieszkańca PK — Potwierdzenie usunięcia konta',
        );
        $textBody = $this->translate(
            'profile.danger.mail_text',
            [
                'name' => $fullName,
                'time' => $timestamp,
            ],
            sprintf(
                "Cześć %s,\n\nTwoje konto w Portalu Mieszkańca Domów Studenckich PK zostało trwale usunięte (%s).\n"
                . "Wszystkie aktywne sesje zostały zakończone, a Twoje rezerwacje zostały usunięte.\n"
                . "Jeśli to nie Ty usunąłeś konto, skontaktuj się niezwłocznie z administracją (akademiki@pk.edu.pl).\n",
                $fullName,
                $timestamp,
            ),
        );

        $escapedName = htmlspecialchars($fullName, ENT_QUOTES, 'UTF-8');
        $escapedTime = htmlspecialchars($timestamp, ENT_QUOTES, 'UTF-8');
        $htmlBody = $this->translate(
            'profile.danger.mail_html',
            [
                'name' => $escapedName,
                'time' => $escapedTime,
            ],
            sprintf(
                '<p>Cześć <strong>%s</strong>,</p>'
                . '<p>Twoje konto w Portalu Mieszkańca Domów Studenckich PK zostało trwale usunięte (%s).</p>'
                . '<p>Wszystkie aktywne sesje zostały zakończone, a Twoje rezerwacje zostały usunięte.</p>'
                . '<p>Jeśli to nie Ty usunąłeś konto, skontaktuj się niezwłocznie z administracją (akademiki@pk.edu.pl).</p>',
                $escapedName,
                $escapedTime,
            ),
        );

        $this->sendBestEffortSecurityEmail(
            email: $email,
            subject: $subject,
            textBody: $textBody,
            htmlBody: $htmlBody,
            failureEvent: 'account_deleted_mail_failed',
        );
    }

    private function sendBestEffortSecurityEmail(
        string $email,
        string $subject,
        string $textBody,
        string $htmlBody,
        string $failureEvent,
    ): void {
        if ($this->mailService === null) {
            return;
        }

        try {
            $this->mailService->send($email, $subject, $textBody, $htmlBody);
        } catch (Throwable $exception) {
            error_log(sprintf(
                '[Portal][Profile] event=%s error=%s',
                $failureEvent,
                LogSanitizer::redactAndSanitize($exception->getMessage(), 200),
            ));
        }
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
}
