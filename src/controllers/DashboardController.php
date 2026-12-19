<?php

declare(strict_types=1);

namespace App\Controller;

use App\Repository\UserRepository;
use App\Service\Translator;

final class DashboardController extends AppController
{
    public function __construct(
        private readonly UserRepository $userRepository,
        Translator $translator,
    ) {
        parent::__construct($translator);
    }

    public function index(): void
    {
        $this->requireLogin();

        $userId = (int) ($_SESSION['user']['id'] ?? 0);
        $user = $userId > 0 ? $this->userRepository->findById($userId) : null;

        if ($user === null) {
            $this->destroySession();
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
