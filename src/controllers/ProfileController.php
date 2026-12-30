<?php

declare(strict_types=1);

namespace App\Controller;

use App\Auth\Authorization;
use App\Model\User;
use App\Service\AuthService;
use App\Service\ProfileService;
use App\Service\Translator;

final class ProfileController extends AppController
{
    public function __construct(
        private readonly AuthService $authService,
        private readonly ProfileService $profileService,
        Translator $translator,
        ?Authorization $authorization = null,
    ) {
        parent::__construct($translator, $authorization);
    }

    public function index(): void
    {
        $caller = $this->requireCaller();
        $this->authorize(Authorization::ACTION_PROFILE_MANAGE, ['userId' => $caller->userId]);
        $user = $this->syncAuthenticatedUser($this->authService);

        $this->renderProfileView($user, $this->pullFlash('profile'));
    }

    public function changePassword(): void
    {
        $caller = $this->requireCaller();
        $this->authorize(Authorization::ACTION_PROFILE_MANAGE, ['userId' => $caller->userId]);
        $this->requireFormCsrf();
        $user = $this->syncAuthenticatedUser($this->authService);

        $currentPassword = is_string($_POST['current_password'] ?? null) ? $_POST['current_password'] : '';
        $newPassword = is_string($_POST['new_password'] ?? null) ? $_POST['new_password'] : '';
        $newPasswordConfirm = is_string($_POST['new_password_confirm'] ?? null) ? $_POST['new_password_confirm'] : '';

        $result = $this->profileService->changePassword(
            caller: $caller,
            currentPassword: $currentPassword,
            newPassword: $newPassword,
            newPasswordConfirm: $newPasswordConfirm,
            ipAddress: $this->clientIpAddress(),
            userAgent: $this->clientUserAgent(),
        );

        if ($result['status'] === 'success') {
            $this->setFlash('success', $this->trans('profile.security.success_flash'), channel: 'profile');
            $this->redirect('/profile-settings', 303);
        }

        if ($result['status'] === 'rate_limited') {
            $retryAfter = max(1, $result['retryAfterSeconds']);
            if (!headers_sent()) {
                header('Retry-After: ' . $retryAfter);
            }
            http_response_code(429);
        } else {
            http_response_code(422);
        }

        $errorMessage = $this->trans($result['errorKey'] ?? 'error.validation_failed', $result['errorParams']);
        $this->renderProfileView(
            user: $user,
            flash: null,
            passwordError: $errorMessage,
            passwordInvalidFields: $result['invalidFields'],
        );
    }

    public function deleteAccount(): void
    {
        $caller = $this->requireCaller();
        $this->authorize(Authorization::ACTION_PROFILE_MANAGE, ['userId' => $caller->userId]);
        $this->requireFormCsrf();
        $user = $this->syncAuthenticatedUser($this->authService);

        $currentPassword = is_string($_POST['current_password'] ?? null) ? $_POST['current_password'] : '';
        $confirmed = is_string($_POST['confirm_delete'] ?? null) && $_POST['confirm_delete'] === '1';
        $activeLocale = $this->locale();
        $successFlash = $this->trans('profile.danger.success_flash');

        $result = $this->profileService->deleteAccount(
            caller: $caller,
            currentPassword: $currentPassword,
            confirmed: $confirmed,
            ipAddress: $this->clientIpAddress(),
            userAgent: $this->clientUserAgent(),
        );

        if ($result['status'] === 'success') {
            if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
                session_start();
                session_regenerate_id(true);
                $_SESSION[Translator::SESSION_KEY] = $activeLocale;
                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
            }

            $this->setFlash('success', $successFlash, channel: 'login');
            $this->setNoStoreHeader();
            $this->redirect('/login', 303);
        }

        if ($result['status'] === 'rate_limited') {
            $retryAfter = max(1, $result['retryAfterSeconds']);
            if (!headers_sent()) {
                header('Retry-After: ' . $retryAfter);
            }
            $statusCode = 429;
        } elseif ($result['status'] === 'last_admin' || $result['status'] === 'delete_conflict') {
            $statusCode = 409;
        } else {
            $statusCode = 422;
        }

        http_response_code($statusCode);
        $errorMessage = $this->trans($result['errorKey'] ?? 'error.validation_failed', $result['errorParams']);
        $this->renderProfileView(
            user: $user,
            flash: null,
            deleteError: $errorMessage,
            deleteInvalidFields: $result['invalidFields'],
        );
    }

    /**
     * @param array{type: string, message: string, title?: string}|null $flash
     * @param list<string> $passwordInvalidFields
     * @param list<string> $deleteInvalidFields
     */
    private function renderProfileView(
        User $user,
        ?array $flash = null,
        ?string $passwordError = null,
        array $passwordInvalidFields = [],
        ?string $deleteError = null,
        array $deleteInvalidFields = [],
    ): void {
        $viewUser = $this->normalizeUserViewContext($user->toSessionArray());

        $this->render('profile-settings', [
            'pageTitle' => $this->trans('profile.page_title'),
            'metaDescription' => $this->trans('profile.meta_description'),
            'currentPath' => '/profile-settings',
            'stylesheets' => ['/css/main.css', '/css/profile-settings.css'],
            'scripts' => ['/scripts/profile-settings.js'],
            'currentUser' => $viewUser,
            'profile' => [
                'full_name' => $viewUser['full_name'],
                'role_label' => $viewUser['role_label'],
                'status_badge' => $viewUser['status_badge'],
                'dormitory_label' => $viewUser['dormitory_label'],
                'room_label' => $viewUser['room_label'],
                'location_label' => $viewUser['location_label'],
                'identifier' => $viewUser['identifier'],
                'email' => $user->email(),
                'is_email_verified' => $user->isEmailVerified(),
            ],
            'flash' => $flash,
            'passwordError' => $passwordError,
            'passwordInvalidFields' => $passwordInvalidFields,
            'deleteError' => $deleteError,
            'deleteInvalidFields' => $deleteInvalidFields,
        ]);
    }
}
