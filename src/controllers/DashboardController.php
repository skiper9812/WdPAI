<?php

declare(strict_types=1);

namespace App\Controller;

use App\Auth\Authorization;
use App\Service\AuthService;
use App\Service\Translator;

final class DashboardController extends AppController
{
    public function __construct(
        private readonly AuthService $authService,
        Translator $translator,
        ?Authorization $authorization = null,
    ) {
        parent::__construct($translator, $authorization);
    }

    public function index(): void
    {
        $this->authorize(Authorization::ACTION_DASHBOARD_VIEW);
        $user = $this->syncAuthenticatedUser($this->authService);

        $this->render('main', [
            'pageTitle' => $this->trans('dashboard.page_title'),
            'stylesheets' => ['/css/main.css'],
            'currentUser' => $this->normalizeUserViewContext($user->toSessionArray()),
        ]);
    }
}
