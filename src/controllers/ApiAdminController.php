<?php

declare(strict_types=1);

namespace App\Controller;

use App\Auth\Authorization;
use App\Auth\Caller;
use App\Http\HttpException;
use App\Service\AdminUserService;
use App\Service\Translator;

final class ApiAdminController extends AppController
{
    public function __construct(
        private readonly AdminUserService $adminUserService,
        Translator $translator,
        ?Authorization $authorization = null,
    ) {
        parent::__construct($translator, $authorization);
    }

    public function listUsers(): void
    {
        $caller = $this->requireCaller();

        $listResource = $caller->role === Caller::ROLE_ADMIN ? [] : ['dormitoryId' => $caller->dormitoryId];
        $this->authorize(Authorization::ACTION_ADMIN_USERS_LIST, $listResource);

        $search = $this->queryString('q', null, AdminUserService::MAX_SEARCH_LENGTH);
        $dormitory = $this->queryString('dormitory', null, 50);
        $role = $this->queryEnum('role', Caller::CANONICAL_ROLES, 'all', allowAll: true);
        $status = $this->queryEnum('status', AdminUserService::ALLOWED_STATUS_FILTERS, 'all');
        $page = $this->queryInt('page', 1, 1, 10000) ?? 1;
        $perPage = $this->queryInt(
            'per_page',
            AdminUserService::DEFAULT_PAGE_SIZE,
            1,
            AdminUserService::MAX_PAGE_SIZE,
        ) ?? AdminUserService::DEFAULT_PAGE_SIZE;

        $result = $this->adminUserService->listUsers(
            caller: $caller,
            dormitoryFilter: $dormitory,
            roleFilter: $role,
            statusFilter: $status,
            search: $search,
            page: $page,
            perPage: $perPage,
        );

        $this->jsonData($result['items'], 200, $result['meta']);
    }

    public function blockUser(int $id): void
    {
        $caller = $this->requireCaller();
        $this->requireApiCsrf();

        $body = $this->readJsonBody();
        $fields = [];

        if (!array_key_exists('is_blocked', $body) || !is_bool($body['is_blocked'])) {
            $fields['is_blocked'] = $this->trans('admin.users.error.is_blocked_required');
        }

        $reason = null;
        if (array_key_exists('reason', $body) && $body['reason'] !== null) {
            if (!is_string($body['reason'])) {
                $fields['reason'] = $this->trans('admin.users.error.reason_invalid');
            } else {
                $reason = $body['reason'];
            }
        }

        if ($fields !== []) {
            throw HttpException::unprocessableEntity(
                $fields,
                reset($fields),
                'validation_failed',
            );
        }

        $updated = $this->adminUserService->setUserBlocked(
            caller: $caller,
            targetUserId: $id,
            isBlocked: (bool) $body['is_blocked'],
            reason: $reason,
            ipAddress: $this->clientIpAddress(),
            userAgent: $this->clientUserAgent(),
        );

        $this->jsonData($updated);
    }

    public function changeRole(int $id): void
    {
        $caller = $this->requireCaller();
        $this->requireApiCsrf();

        $body = $this->readJsonBody();

        if (!array_key_exists('role', $body) || !is_string($body['role']) || trim($body['role']) === '') {
            $message = $this->trans('admin.users.error.invalid_role');
            throw HttpException::unprocessableEntity(['role' => $message], $message, 'validation_failed');
        }

        $updated = $this->adminUserService->changeUserRole(
            caller: $caller,
            targetUserId: $id,
            newRole: $body['role'],
            ipAddress: $this->clientIpAddress(),
            userAgent: $this->clientUserAgent(),
        );

        $this->jsonData($updated);
    }

    public function deleteUser(int $id): void
    {
        $caller = $this->requireCaller();
        $this->requireApiCsrf();

        $this->adminUserService->deleteUser(
            caller: $caller,
            targetUserId: $id,
            ipAddress: $this->clientIpAddress(),
            userAgent: $this->clientUserAgent(),
        );

        $this->noContent();
    }
}
