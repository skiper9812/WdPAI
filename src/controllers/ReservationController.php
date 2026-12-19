<?php

declare(strict_types=1);

namespace App\Controller;

use App\Auth\Authorization;
use App\Service\AuthService;
use App\Service\Translator;

final class ReservationController extends AppController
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
        $this->authorize(Authorization::ACTION_ROOM_READ);

        $user = $this->authService->currentPrincipal();
        if ($user === null) {
            $this->setNoStoreHeader();
            $this->redirect('/login', 303);
        }

        $sessionUser = $user->toSessionArray();
        $_SESSION['user'] = $sessionUser;

        $this->render('reservations', [
            'pageTitle' => $this->trans('reservations.page_title'),
            'metaDescription' => $this->trans('reservations.meta_description'),
            'stylesheets' => ['/css/main.css', '/css/reservations.css'],
            'scripts' => ['/scripts/reservations.js'],
            'currentUser' => $this->normalizeUserViewContext($sessionUser),
        ]);
    }
}
