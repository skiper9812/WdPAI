<?php

declare(strict_types=1);

namespace App\Controller;

use App\Auth\Authorization;
use App\Service\AuthService;
use App\Service\Translator;

final class ProfileController extends AppController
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
        $caller = $this->requireCaller();
        $this->authorize(Authorization::ACTION_PROFILE_MANAGE, ['userId' => $caller->userId]);
        $user = $this->syncAuthenticatedUser($this->authService);

        $viewUser = $this->normalizeUserViewContext($user->toSessionArray());
        $flash = $this->pullFlash('profile');

        $this->render('profile-settings', [
            'pageTitle' => $this->trans('profile.page_title'),
            'metaDescription' => $this->trans('profile.meta_description'),
            'stylesheets' => ['/css/main.css', '/css/profile-settings.css'],
            'scripts' => ['/scripts/profile-settings.js'],
            'currentUser' => $viewUser,
            'profile' => [
                'full_name' => $viewUser['full_name'],
                'role_label' => $viewUser['role_label'],
                'status_badge' => $viewUser['status_badge'],
                'dormitory_label' => $viewUser['dormitory_label'],
                'room_label' => $viewUser['room_label'],
                'location_label' => $viewUser['location_label'],
                'identifier' => $viewUser['identifier'],
                'email' => $user->email(),
                'is_email_verified' => $user->isEmailVerified(),
            ],
            'flash' => $flash,
        ]);
    }
}
