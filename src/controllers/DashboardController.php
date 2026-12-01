<?php

declare(strict_types=1);

namespace App\Controller;

final class DashboardController extends AppController
{
    public function index(): void
    {
        $this->render('main', [
            'pageTitle' => 'Portal Mieszkańca PK - Pulpit Główny',
            'stylesheets' => ['/css/main.css'],
            'currentUser' => $_SESSION['user'] ?? null,
        ]);
    }
}
