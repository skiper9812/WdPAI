<?php

declare(strict_types=1);

namespace App\Controller;

use App\Repository\DormitoryRepository;
use App\Repository\UserRepository;
use App\Service\Translator;

final class SecurityController extends AppController
{
    public function __construct(
        private readonly DormitoryRepository $dormitoryRepository,
        private readonly UserRepository $userRepository,
        Translator $translator,
    ) {
        parent::__construct($translator);
    }

    public function login(): void
    {
        if (($this->isGet() || $this->requestMethod() === 'HEAD') && $this->isAuthenticated()) {
            $this->setNoStoreHeader();
            $this->redirect('/');
        }

        $dormitories = $this->dormitoryRepository->findAll();

        $error = null;
        $debugPayload = null;
        $oldInput = [
            'dormitory_id' => '',
            'identifier' => '',
            'remember' => false,
        ];

        if ($this->isPost()) {
            $csrfToken = (string) ($_POST['csrf_token'] ?? '');
            $dormitoryIdRaw = (string) ($_POST['dormitory_id'] ?? '');
            $dormitoryId = filter_var($dormitoryIdRaw, FILTER_VALIDATE_INT);
            $identifier = trim((string) ($_POST['identifier'] ?? ''));
            $password = (string) ($_POST['password'] ?? '');
            $remember = isset($_POST['remember']);

            $oldInput = [
                'dormitory_id' => $dormitoryIdRaw,
                'identifier' => $identifier,
                'remember' => $remember,
            ];

            $debugPayload = [
                'dormitory_id' => $dormitoryId !== false ? $dormitoryId : null,
                'identifier' => $identifier,
                'remember' => $remember,
                'password_provided' => $password !== '',
            ];

            if (!$this->isCsrfTokenValid($csrfToken)) {
                http_response_code(403);
                $error = $this->trans('auth.error.csrf_expired');
            } elseif ($dormitoryId === false || $dormitoryId <= 0 || $identifier === '' || $password === '') {
                $error = $this->trans('auth.error.missing_fields');
            } else {
                $user = $this->userRepository->findByDormitoryAndIdentifier($dormitoryId, $identifier);

                if ($user !== null && $user->verifyPassword($password)) {
                    session_regenerate_id(true);
                    $_SESSION['user'] = $user->toSessionArray();

                    $this->setNoStoreHeader();
                    $this->redirect('/');
                }

                $error = $this->trans('auth.error.invalid_credentials');
            }
        }

        $this->render('login', [
            'pageTitle' => $this->trans('auth.login.page_title'),
            'metaDescription' => $this->trans('auth.login.meta_description'),
            'stylesheets' => ['/css/login.css'],
            'dormitories' => $dormitories,
            'csrfToken' => $this->csrfToken(),
            'error' => $error,
            'oldInput' => $oldInput,
            'debugPayload' => $debugPayload,
        ]);
    }

    public function logout(): void
    {
        $_SESSION = [];
        session_destroy();

        $this->redirect('/login', 302);
    }
}
