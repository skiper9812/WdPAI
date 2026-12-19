<?php

declare(strict_types=1);

namespace App\Controller;

use App\Auth\Authorization;
use App\Repository\DormitoryRepository;
use App\Service\AuthService;
use App\Service\Translator;

final class SecurityController extends AppController
{
    public function __construct(
        private readonly DormitoryRepository $dormitoryRepository,
        private readonly AuthService $authService,
        Translator $translator,
        ?Authorization $authorization = null,
    ) {
        parent::__construct($translator, $authorization);
    }

    public function login(): void
    {
        if (($this->isGet() || $this->requestMethod() === 'HEAD') && $this->isAuthenticated()) {
            $sessionState = $this->authService->revalidateSession();
            $this->setNoStoreHeader();

            if ($sessionState['status'] === AuthService::SESSION_VALID) {
                $this->redirect('/');
            }

            // Session was destroyed for a blocked or missing user; redirect to start a clean CSRF session.
            $this->redirect('/login');
        }

        $dormitories = $this->dormitoryRepository->findAll();

        $flash = $this->consumeFlash('login_flash');
        $error = null;
        $invalidFields = [];
        $showMagicLinkOption = false;
        $oldInput = [
            'dormitory_id' => '',
            'identifier' => '',
            'remember' => false,
        ];

        if ($this->isPost()) {
            $this->setNoStoreHeader();

            $csrfToken = $_POST['csrf_token'] ?? '';
            $dormitoryIdRaw = is_string($_POST['dormitory_id'] ?? null) ? $_POST['dormitory_id'] : '';
            $dormitoryId = filter_var($dormitoryIdRaw, FILTER_VALIDATE_INT);
            $identifier = is_string($_POST['identifier'] ?? null) ? trim($_POST['identifier']) : '';
            $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
            $remember = isset($_POST['remember']);

            $oldInput = [
                'dormitory_id' => $dormitoryIdRaw,
                'identifier' => $identifier,
                'remember' => $remember,
            ];

            if (!is_string($csrfToken) || !$this->isCsrfTokenValid($csrfToken)) {
                http_response_code(403);
                $error = $this->trans('auth.error.csrf_expired');
            } elseif ($dormitoryId === false || $dormitoryId <= 0 || $identifier === '' || $password === '') {
                http_response_code(422);
                $error = $this->trans('auth.error.missing_fields');
                if ($dormitoryId === false || $dormitoryId <= 0) {
                    $invalidFields[] = 'dormitory_id';
                }
                if ($identifier === '') {
                    $invalidFields[] = 'identifier';
                }
                if ($password === '') {
                    $invalidFields[] = 'password';
                }
            } else {
                $authResult = $this->authService->authenticate($dormitoryId, $identifier, $password);

                if ($authResult->isAuthenticated() && $authResult->user !== null) {
                    $this->authService->establishSession($authResult->user);

                    $this->setNoStoreHeader();
                    $this->redirect('/');
                }

                if ($authResult->isBlocked()) {
                    unset($_SESSION['user']);
                    http_response_code(403);
                    $error = $this->trans('error.account_blocked');
                } elseif ($authResult->isEmailUnverified()) {
                    unset($_SESSION['user']);
                    http_response_code(403);
                    $error = $this->trans('auth.error.email_unverified');
                } else {
                    http_response_code(401);
                    $error = $this->trans('auth.error.invalid_credentials');
                    $invalidFields = ['dormitory_id', 'identifier', 'password'];
                    $showMagicLinkOption = true;
                }
            }
        }

        $this->render('login', [
            'pageTitle' => $this->trans('auth.login.page_title'),
            'metaDescription' => $this->trans('auth.login.meta_description'),
            'stylesheets' => ['/css/login.css'],
            'scripts' => ['/scripts/login.js'],
            'dormitories' => $dormitories,
            'csrfToken' => $this->csrfToken(),
            'flash' => $flash,
            'error' => $error,
            'invalidFields' => $invalidFields,
            'showMagicLinkOption' => $showMagicLinkOption,
            'oldInput' => $oldInput,
        ]);
    }

    public function register(): void
    {
        if (($this->isGet() || $this->requestMethod() === 'HEAD') && $this->isAuthenticated()) {
            $sessionState = $this->authService->revalidateSession();
            $this->setNoStoreHeader();

            if ($sessionState['status'] === AuthService::SESSION_VALID) {
                $this->redirect('/');
            }

            $this->redirect('/register');
        }

        $dormitories = $this->dormitoryRepository->findAll();
        $flash = $this->consumeFlash('register_flash');
        $error = null;
        $invalidFields = [];
        $oldInput = [
            'full_name' => '',
            'email' => '',
            'identifier' => '',
            'dormitory_id' => '',
            'privacy_consent' => false,
        ];

        if ($this->isPost()) {
            $this->setNoStoreHeader();

            $csrfToken = $_POST['csrf_token'] ?? '';
            $fullName = is_string($_POST['full_name'] ?? null) ? trim($_POST['full_name']) : '';
            $email = is_string($_POST['email'] ?? null) ? trim($_POST['email']) : '';
            $identifier = is_string($_POST['identifier'] ?? null) ? trim($_POST['identifier']) : '';
            $dormitoryIdRaw = is_string($_POST['dormitory_id'] ?? null) ? $_POST['dormitory_id'] : '';
            $dormitoryId = filter_var($dormitoryIdRaw, FILTER_VALIDATE_INT);
            $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
            $passwordConfirm = is_string($_POST['password_confirm'] ?? null) ? $_POST['password_confirm'] : '';
            $privacyConsent = isset($_POST['privacy_consent']);

            $oldInput = [
                'full_name' => $fullName,
                'email' => $email,
                'identifier' => $identifier,
                'dormitory_id' => $dormitoryIdRaw,
                'privacy_consent' => $privacyConsent,
            ];

            if (!is_string($csrfToken) || !$this->isCsrfTokenValid($csrfToken)) {
                http_response_code(403);
                $error = $this->trans('auth.error.csrf_expired');
            } else {
                $result = $this->authService->registerStudent(
                    fullName: $fullName,
                    email: $email,
                    identifier: $identifier,
                    dormitoryId: $dormitoryId !== false ? $dormitoryId : null,
                    password: $password,
                    passwordConfirm: $passwordConfirm,
                    privacyConsent: $privacyConsent,
                    verificationBaseUrl: $this->resolveAppBaseUrl(),
                );

                if ($result->isSubmitted()) {
                    $_SESSION['register_flash'] = [
                        'type' => 'success',
                        'message' => $this->trans('auth.register.submitted_notice'),
                    ];
                    $this->redirect('/register', 303);
                }

                http_response_code(422);
                $error = $this->trans($result->errorKey ?? 'error.validation_failed');
                $invalidFields = $result->invalidFields;
            }
        }

        $this->render('register', [
            'pageTitle' => $this->trans('auth.register.page_title'),
            'metaDescription' => $this->trans('auth.register.meta_description'),
            'stylesheets' => ['/css/login.css', '/css/register.css'],
            'scripts' => ['/scripts/register.js'],
            'dormitories' => $dormitories,
            'csrfToken' => $this->csrfToken(),
            'flash' => $flash,
            'error' => $error,
            'invalidFields' => $invalidFields,
            'oldInput' => $oldInput,
        ]);
    }

    public function verifyEmail(): void
    {
        $this->setNoStoreHeader();
        $rawToken = is_string($_GET['token'] ?? null) ? $_GET['token'] : '';

        if ($this->authService->verifyRegistrationToken($rawToken)) {
            $_SESSION['login_flash'] = [
                'type' => 'success',
                'message' => $this->trans('auth.register.verify_success'),
            ];
            $this->redirect('/login', 303);
        }

        http_response_code(400);
        $this->render('login', [
            'pageTitle' => $this->trans('auth.login.page_title'),
            'metaDescription' => $this->trans('auth.login.meta_description'),
            'stylesheets' => ['/css/login.css'],
            'scripts' => ['/scripts/login.js'],
            'dormitories' => $this->dormitoryRepository->findAll(),
            'csrfToken' => $this->csrfToken(),
            'flash' => [
                'type' => 'error',
                'message' => $this->trans('auth.register.verify_invalid'),
            ],
            'error' => null,
            'invalidFields' => [],
            'showMagicLinkOption' => false,
            'oldInput' => [
                'dormitory_id' => '',
                'identifier' => '',
                'remember' => false,
            ],
        ]);
    }

    public function forgotPassword(): void
    {
        if (($this->isGet() || $this->requestMethod() === 'HEAD') && $this->isAuthenticated()) {
            $sessionState = $this->authService->revalidateSession();
            $this->setNoStoreHeader();

            if ($sessionState['status'] === AuthService::SESSION_VALID) {
                $this->redirect('/');
            }

            $this->redirect('/forgot-password');
        }

        $flash = $this->consumeFlash('forgot_password_flash');
        $error = null;
        $invalidFields = [];
        $oldEmail = '';

        if ($this->isPost()) {
            $this->setNoStoreHeader();

            $csrfToken = $_POST['csrf_token'] ?? '';
            $email = is_string($_POST['email'] ?? null) ? trim($_POST['email']) : '';
            $oldEmail = $email;

            if (!is_string($csrfToken) || !$this->isCsrfTokenValid($csrfToken)) {
                http_response_code(403);
                $error = $this->trans('auth.error.csrf_expired');
            } else {
                $result = $this->authService->requestPasswordReset($email, $this->resolveAppBaseUrl());
                if ($result['submitted']) {
                    $_SESSION['forgot_password_flash'] = [
                        'type' => 'success',
                        'message' => $this->trans('auth.forgot_password.submitted_notice'),
                    ];
                    $this->redirect('/forgot-password', 303);
                }

                http_response_code(422);
                $error = $this->trans($result['errorKey'] ?? 'error.validation_failed');
                $invalidFields = $result['invalidFields'];
            }
        }

        $this->render('forgot-password', [
            'pageTitle' => $this->trans('auth.forgot_password.page_title'),
            'metaDescription' => $this->trans('auth.forgot_password.meta_description'),
            'csrfToken' => $this->csrfToken(),
            'flash' => $flash,
            'error' => $error,
            'invalidFields' => $invalidFields,
            'oldEmail' => $oldEmail,
        ]);
    }

    public function resetPassword(): void
    {
        $this->setNoStoreHeader();

        $rawToken = $this->isPost()
            ? (is_string($_POST['token'] ?? null) ? $_POST['token'] : '')
            : (is_string($_GET['token'] ?? null) ? $_GET['token'] : '');

        $error = null;
        $invalidFields = [];
        $tokenValid = $this->authService->isPasswordResetTokenValid($rawToken);

        if ($this->isPost()) {
            $csrfToken = $_POST['csrf_token'] ?? '';
            $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
            $passwordConfirm = is_string($_POST['password_confirm'] ?? null) ? $_POST['password_confirm'] : '';

            if (!is_string($csrfToken) || !$this->isCsrfTokenValid($csrfToken)) {
                http_response_code(403);
                $error = $this->trans('auth.error.csrf_expired');
            } else {
                $result = $this->authService->resetPasswordWithToken($rawToken, $password, $passwordConfirm);

                if ($result['status'] === 'success') {
                    $_SESSION['login_flash'] = [
                        'type' => 'success',
                        'message' => $this->trans('auth.reset_password.success'),
                    ];
                    $this->redirect('/login', 303);
                }

                if ($result['status'] === 'invalid_token') {
                    $tokenValid = false;
                    http_response_code(400);
                    $error = $this->trans($result['errorKey'] ?? 'auth.reset_password.invalid_token');
                } else {
                    http_response_code(422);
                    $error = $this->trans($result['errorKey'] ?? 'error.validation_failed');
                    $invalidFields = $result['invalidFields'];
                }
            }
        } elseif (!$tokenValid) {
            http_response_code(400);
            $error = $this->trans('auth.reset_password.invalid_token');
        }

        $this->render('reset-password', [
            'pageTitle' => $this->trans('auth.reset_password.page_title'),
            'metaDescription' => $this->trans('auth.reset_password.meta_description'),
            'scripts' => ['/scripts/reset-password.js'],
            'csrfToken' => $this->csrfToken(),
            'token' => $rawToken,
            'tokenValid' => $tokenValid,
            'error' => $error,
            'invalidFields' => $invalidFields,
        ]);
    }

    public function requestMagicLogin(): void
    {
        $this->setNoStoreHeader();
        $this->requireFormCsrf();

        $dormitoryIdRaw = is_string($_POST['dormitory_id'] ?? null) ? $_POST['dormitory_id'] : '';
        $dormitoryId = filter_var($dormitoryIdRaw, FILTER_VALIDATE_INT);
        $identifier = is_string($_POST['identifier'] ?? null) ? trim($_POST['identifier']) : '';

        if ($dormitoryId !== false && $dormitoryId > 0 && $identifier !== '') {
            $this->authService->requestMagicLoginLink($dormitoryId, $identifier, $this->resolveAppBaseUrl());
        }

        $_SESSION['login_flash'] = [
            'type' => 'info',
            'message' => $this->trans('auth.magic_login.submitted_notice'),
        ];
        $this->redirect('/login', 303);
    }

    public function magicLogin(): void
    {
        $this->setNoStoreHeader();

        $rawToken = $this->isPost()
            ? (is_string($_POST['token'] ?? null) ? $_POST['token'] : '')
            : (is_string($_GET['token'] ?? null) ? $_GET['token'] : '');

        $error = null;
        $tokenValid = $this->authService->isMagicLoginTokenValid($rawToken);

        if ($this->isPost()) {
            $csrfToken = $_POST['csrf_token'] ?? '';
            if (!is_string($csrfToken) || !$this->isCsrfTokenValid($csrfToken)) {
                http_response_code(403);
                $error = $this->trans('auth.error.csrf_expired');
            } else {
                $user = $this->authService->authenticateWithMagicToken($rawToken);
                if ($user !== null) {
                    $this->authService->establishSession($user);
                    $this->redirect('/', 303);
                }

                $tokenValid = false;
                http_response_code(400);
                $error = $this->trans('auth.magic_login.invalid_token');
            }
        } elseif (!$tokenValid) {
            http_response_code(400);
            $error = $this->trans('auth.magic_login.invalid_token');
        }

        $this->render('magic-login', [
            'pageTitle' => $this->trans('auth.magic_login.page_title'),
            'metaDescription' => $this->trans('auth.magic_login.meta_description'),
            'csrfToken' => $this->csrfToken(),
            'token' => $rawToken,
            'tokenValid' => $tokenValid,
            'error' => $error,
        ]);
    }

    /**
     * @return array{type: string, message: string}|null
     */
    private function consumeFlash(string $sessionKey): ?array
    {
        $flash = $_SESSION[$sessionKey] ?? null;
        unset($_SESSION[$sessionKey]);

        return is_array($flash) && isset($flash['message']) ? $flash : null;
    }

    private function resolveAppBaseUrl(): string
    {
        $configured = getenv('APP_URL');
        if (is_string($configured) && trim($configured) !== '') {
            return rtrim(trim($configured), '/');
        }

        $scheme = self::isHttpsRequest() ? 'https' : 'http';
        $host = is_string($_SERVER['HTTP_HOST'] ?? null) ? trim($_SERVER['HTTP_HOST']) : '';
        if ($host !== '' && preg_match('/^[a-zA-Z0-9.\-:]+$/', $host) === 1) {
            return $scheme . '://' . $host;
        }

        return 'http://localhost:8080';
    }

    public function logout(): void
    {
        $this->authorize(Authorization::ACTION_AUTH_LOGOUT);
        $this->requireFormCsrf();

        $this->authService->destroySession();
        $this->setNoStoreHeader();
        $this->redirect('/login', 303);
    }
}
