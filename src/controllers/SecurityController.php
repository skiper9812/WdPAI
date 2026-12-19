<?php

declare(strict_types=1);

namespace App\Controller;

use App\Http\HttpException;
use App\Repository\DormitoryRepository;
use App\Service\AuthService;
use App\Service\Translator;

final class SecurityController extends AppController
{
    public function __construct(
        private readonly DormitoryRepository $dormitoryRepository,
        private readonly AuthService $authService,
        Translator $translator,
    ) {
        parent::__construct($translator);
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

        $error = null;
        $invalidFields = [];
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
                } else {
                    http_response_code(401);
                    $error = $this->trans('auth.error.invalid_credentials');
                    $invalidFields = ['dormitory_id', 'identifier', 'password'];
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
            'error' => $error,
            'invalidFields' => $invalidFields,
            'oldInput' => $oldInput,
        ]);
    }

    public function logout(): void
    {
        $this->requireLogin();

        $csrfToken = $_POST['csrf_token'] ?? '';
        if (!is_string($csrfToken) || !$this->isCsrfTokenValid($csrfToken)) {
            throw HttpException::forbidden('csrf_invalid', messageKey: 'error.csrf_invalid');
        }

        $this->authService->destroySession();
        $this->setNoStoreHeader();
        $this->redirect('/login', 303);
    }
}
