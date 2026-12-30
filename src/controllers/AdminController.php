<?php

declare(strict_types=1);

namespace App\Controller;

use App\Auth\Authorization;
use App\Auth\Caller;
use App\Service\AdminUserService;
use App\Service\AuthService;
use App\Service\Translator;

final class AdminController extends AppController
{
    public function __construct(
        private readonly AuthService $authService,
        private readonly AdminUserService $adminUserService,
        Translator $translator,
        ?Authorization $authorization = null,
    ) {
        parent::__construct($translator, $authorization);
    }

    public function users(): void
    {
        $user = $this->syncAuthenticatedUser($this->authService);
        $caller = $this->requireCaller();

        $isGlobalAdmin = $caller->role === Caller::ROLE_ADMIN;
        $listResource = $isGlobalAdmin ? [] : ['dormitoryId' => $caller->dormitoryId];
        $this->authorize(Authorization::ACTION_ADMIN_USERS_LIST, $listResource);

        $search = $this->queryString('q', null, AdminUserService::MAX_SEARCH_LENGTH);
        $dormitory = $this->queryString('dormitory', null, 50);
        $role = $this->queryEnum('role', Caller::CANONICAL_ROLES, 'all', allowAll: true) ?? 'all';
        $status = $this->queryEnum('status', AdminUserService::ALLOWED_STATUS_FILTERS, 'all') ?? 'all';
        $page = $this->queryInt('page', 1, 1, 10000) ?? 1;
        $perPage = $this->queryInt(
            'per_page',
            AdminUserService::DEFAULT_PAGE_SIZE,
            1,
            AdminUserService::MAX_PAGE_SIZE,
        ) ?? AdminUserService::DEFAULT_PAGE_SIZE;

        $initialData = $this->adminUserService->listUsers(
            caller: $caller,
            dormitoryFilter: $dormitory,
            roleFilter: $role,
            statusFilter: $status,
            search: $search,
            page: $page,
            perPage: $perPage,
        );

        $dormitories = $this->adminUserService->listVisibleDormitories($caller);
        $dormitoryList = [];
        $resolvedDormCode = null;
        foreach ($dormitories as $dorm) {
            $dormitoryList[] = [
                'id' => $dorm->id(),
                'code' => $dorm->code(),
                'name' => $dorm->name(),
                'campus' => $dorm->campus(),
            ];
            if (
                $dormitory !== null
                && strtolower($dormitory) !== 'all'
                && ((string) $dorm->id() === $dormitory || strtoupper($dorm->code()) === strtoupper($dormitory))
            ) {
                $resolvedDormCode = strtoupper($dorm->code());
            }
        }

        $effectiveDormFilter = $isGlobalAdmin
            ? ($resolvedDormCode ?? 'all')
            : strtoupper($user->dormitoryCode());
        $effectiveRoleFilter = $isGlobalAdmin ? $role : Caller::ROLE_STUDENT;

        $this->render('admin-users', [
            'pageTitle' => $this->trans('admin.users.page_title'),
            'metaDescription' => $this->trans('admin.users.meta_description'),
            'stylesheets' => ['/css/main.css', '/css/admin.css'],
            'scripts' => ['/scripts/admin-users.js'],
            'currentPath' => '/admin/users',
            'dormitories' => $dormitoryList,
            'initialData' => $initialData,
            'initialFilters' => [
                'q' => $search ?? '',
                'dormitory' => $effectiveDormFilter,
                'role' => $effectiveRoleFilter,
                'status' => $status,
                'page' => $initialData['meta']['page'],
                'per_page' => $initialData['meta']['per_page'],
            ],
            'isGlobalAdmin' => $isGlobalAdmin,
        ]);
    }
}
