<?php

declare(strict_types=1);

namespace App\Controller;

final class SecurityController extends AppController
{
    public function login(): void
    {
        if ($this->isPost()) {
            // TODO(task-3): Validate credentials against UserRepository and initialize session.
            $this->redirect('/');
        }

        $this->render('login', [
            'pageTitle' => 'Portal Mieszkańca PK - Logowanie',
            'metaDescription' => 'Portal Mieszkańca Domów Studenckich Politechniki Krakowskiej. Logowanie kontem uczelnianym PK lub danymi kwaterunkowymi.',
            'stylesheets' => ['/css/login.css'],
        ]);
    }

    public function logout(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }

        $_SESSION = [];
        session_destroy();

        $this->redirect('/login');
    }
}
