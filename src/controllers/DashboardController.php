<?php

declare(strict_types=1);

namespace App\Controller;

use App\Service\AuthService;
use App\Service\Translator;

final class DashboardController extends AppController
{
    public function __construct(
        private readonly AuthService $authService,
        Translator $translator,
    ) {
        parent::__construct($translator);
    }

    public function index(): void
    {
        $this->requireLogin();

        $user = $this->authService->currentPrincipal();
        if ($user === null) {
            $this->setNoStoreHeader();
            $this->redirect('/login', 303);
        }

        $sessionUser = $user->toSessionArray();
        $_SESSION['user'] = $sessionUser;

        $this->render('main', [
            'pageTitle' => $this->trans('dashboard.page_title'),
            'stylesheets' => ['/css/main.css'],
            'currentUser' => $this->normalizeUserViewContext($sessionUser),
        ]);
    }
}
