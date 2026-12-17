<?php

declare(strict_types=1);

namespace App\Controller;

use App\Repository\DormitoryRepository;
use App\Repository\UserRepository;

final class SecurityController extends AppController
{
    public function __construct(
        private readonly DormitoryRepository $dormitoryRepository,
        private readonly UserRepository $userRepository,
    ) {
    }

    public function login(): void
    {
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
                $error = 'Sesja formularza wygasła. Odśwież stronę i spróbuj ponownie.';
            } elseif ($dormitoryId === false || $dormitoryId <= 0 || $identifier === '' || $password === '') {
                $error = 'Wybierz dom studencki oraz podaj identyfikator i hasło.';
            } else {
                $user = $this->userRepository->findByDormitoryAndIdentifier($dormitoryId, $identifier);

                if ($user !== null && $user->verifyPassword($password)) {
                    session_regenerate_id(true);
                    $_SESSION['user'] = $user->toSessionArray();

                    $this->redirect('/');
                }

                $error = 'Nieprawidłowy dom studencki, identyfikator lub hasło.';
            }
        }

        $this->render('login', [
            'pageTitle' => 'Portal Mieszkańca PK - Logowanie',
            'metaDescription' => 'Portal Mieszkańca Domów Studenckich Politechniki Krakowskiej. Logowanie kontem uczelnianym PK lub danymi kwaterunkowymi.',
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
