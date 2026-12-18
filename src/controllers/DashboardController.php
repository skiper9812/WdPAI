<?php

declare(strict_types=1);

namespace App\Controller;

final class DashboardController extends AppController
{
    public function index(): void
    {
        $this->requireLogin();

        $this->render('main', [
            'pageTitle' => $this->trans('dashboard.page_title'),
            'stylesheets' => ['/css/main.css'],
            'currentUser' => $_SESSION['user'] ?? null,
        ]);
    }
}
