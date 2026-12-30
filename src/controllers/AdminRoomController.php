<?php

declare(strict_types=1);

namespace App\Controller;

use App\Auth\Authorization;
use App\Auth\Caller;
use App\Http\HttpException;
use App\Model\CommonRoom;
use App\Model\RoomBookingRule;
use App\Service\AuthService;
use App\Service\RoomRuleService;
use App\Service\Translator;

final class AdminRoomController extends AppController
{
    public function __construct(
        private readonly AuthService $authService,
        private readonly RoomRuleService $roomRuleService,
        Translator $translator,
        ?Authorization $authorization = null,
    ) {
        parent::__construct($translator, $authorization);
    }

    public function index(): void
    {
        [$caller, $isGlobalAdmin] = $this->resolveCallerAndScope();

        $search = $this->queryString('q', null, RoomRuleService::MAX_SEARCH_LENGTH);
        $dormitory = $this->queryString('dormitory', null, 50);
        $category = $this->queryEnum('category', CommonRoom::VALID_CATEGORIES, 'all', allowAll: true) ?? 'all';
        $availability = $this->queryEnum(
            'availability',
            RoomRuleService::ALLOWED_AVAILABILITY_FILTERS,
            'all',
        ) ?? 'all';
        $page = $this->queryInt('page', 1, 1, 10000) ?? 1;
        $editRuleId = $this->queryInt('edit_rule', null, 1);

        $editingRule = null;
        if ($editRuleId !== null) {
            $editingRule = $this->roomRuleService->getManageableRule($caller, $editRuleId);
        }

        $this->renderView(
            caller: $caller,
            isGlobalAdmin: $isGlobalAdmin,
            filters: [
                'q' => $search,
                'dormitory' => $dormitory,
                'category' => $category,
                'availability' => $availability,
                'page' => $page,
            ],
            flash: $this->pullFlash('admin_rooms'),
            editingRule: $editingRule,
        );
    }

    public function updateAvailability(int $id): void
    {
        [$caller, $isGlobalAdmin] = $this->resolveCallerAndScope();
        $this->requireFormCsrf();

        $filters = $this->extractPostedFilters();
        $rawStatus = is_string($_POST['availability_status'] ?? null) ? $_POST['availability_status'] : '';

        try {
            $updated = $this->roomRuleService->updateAvailability($caller, $id, $rawStatus);
        } catch (HttpException $exception) {
            if ($exception->statusCode === 422) {
                http_response_code(422);
                $this->renderView(
                    caller: $caller,
                    isGlobalAdmin: $isGlobalAdmin,
                    filters: $filters,
                    flash: ['type' => 'error', 'message' => $this->resolveExceptionMessage($exception)],
                );

                return;
            }
            throw $exception;
        }

        $statusLabel = $this->trans('admin.rooms.status_' . $updated->availabilityStatus());
        if ($updated->availabilityStatus() === CommonRoom::STATUS_MAINTENANCE) {
            $upcomingCount = $this->roomRuleService->countUpcomingConfirmedForRoom($updated->id());
            if ($upcomingCount > 0) {
                $this->setFlash(
                    'warning',
                    $this->trans('admin.rooms.flash_availability_maintenance_upcoming', [
                        'room' => $updated->name(),
                        'status' => $statusLabel,
                        'count' => $upcomingCount,
                    ]),
                    channel: 'admin_rooms',
                );

                $this->redirect($this->buildReturnPath($filters, 'room-' . $updated->id()), 303);
            }
        }

        $this->setFlash(
            'success',
            $this->trans('admin.rooms.flash_availability_updated', [
                'room' => $updated->name(),
                'status' => $statusLabel,
            ]),
            channel: 'admin_rooms',
        );

        $this->redirect($this->buildReturnPath($filters, 'room-' . $updated->id()), 303);
    }

    public function updateMetadata(int $id): void
    {
        [$caller, $isGlobalAdmin] = $this->resolveCallerAndScope();
        $this->requireFormCsrf();

        $filters = $this->extractPostedFilters();
        $submitted = [
            'name' => is_string($_POST['name'] ?? null) ? $_POST['name'] : '',
            'location' => is_string($_POST['location'] ?? null) ? $_POST['location'] : '',
            'description' => is_string($_POST['description'] ?? null) ? $_POST['description'] : '',
            'capacity' => is_string($_POST['capacity'] ?? null) ? $_POST['capacity'] : '',
            'slot_minutes' => is_string($_POST['slot_minutes'] ?? null) ? $_POST['slot_minutes'] : '',
        ];

        try {
            $updated = $this->roomRuleService->updateRoomMetadata($caller, $id, $submitted);
        } catch (HttpException $exception) {
            if ($exception->statusCode === 422) {
                http_response_code(422);
                $message = $this->resolveExceptionMessage($exception);
                $this->renderView(
                    caller: $caller,
                    isGlobalAdmin: $isGlobalAdmin,
                    filters: $filters,
                    flash: ['type' => 'error', 'message' => $message],
                    metadataFormError: [
                        'roomId' => $id,
                        'message' => $message,
                        'fields' => $exception->fields ?? [],
                        'old' => $submitted,
                    ],
                );

                return;
            }
            throw $exception;
        }

        $this->setFlash(
            'success',
            $this->trans('admin.rooms.flash_metadata_updated', ['room' => $updated->name()]),
            channel: 'admin_rooms',
        );

        $this->redirect($this->buildReturnPath($filters, 'room-' . $updated->id()), 303);
    }

    public function uploadPhoto(int $id): void
    {
        [$caller, $isGlobalAdmin] = $this->resolveCallerAndScope();
        $this->requireFormCsrf();

        $filters = $this->extractPostedFilters();
        $file = isset($_FILES['photo']) && is_array($_FILES['photo']) ? $_FILES['photo'] : null;

        try {
            $updated = $this->roomRuleService->replaceRoomPhoto($caller, $id, $file);
        } catch (HttpException $exception) {
            if ($exception->statusCode === 422) {
                http_response_code(422);
                $message = $this->resolveExceptionMessage($exception);
                $this->renderView(
                    caller: $caller,
                    isGlobalAdmin: $isGlobalAdmin,
                    filters: $filters,
                    flash: ['type' => 'error', 'message' => $message],
                    photoFormError: [
                        'roomId' => $id,
                        'message' => $message,
                    ],
                );

                return;
            }
            throw $exception;
        }

        $this->setFlash(
            'success',
            $this->trans('admin.rooms.flash_photo_updated', ['room' => $updated->name()]),
            channel: 'admin_rooms',
        );

        $this->redirect($this->buildReturnPath($filters, 'room-' . $updated->id()), 303);
    }

    public function updateActiveStatus(int $id): void
    {
        [$caller, $isGlobalAdmin] = $this->resolveCallerAndScope();
        $this->requireFormCsrf();

        $filters = $this->extractPostedFilters();
        $rawIsActive = is_string($_POST['is_active'] ?? null) ? strtolower(trim($_POST['is_active'])) : '';
        $desiredActive = match ($rawIsActive) {
            '1', 'true' => true,
            '0', 'false' => false,
            default => null,
        };

        if ($desiredActive === null) {
            $message = $this->trans('admin.rooms.error.invalid_active_status');
            http_response_code(422);
            $this->renderView(
                caller: $caller,
                isGlobalAdmin: $isGlobalAdmin,
                filters: $filters,
                flash: ['type' => 'error', 'message' => $message],
            );

            return;
        }

        $confirmCancelBookings = isset($_POST['confirm_cancel_bookings'])
            && $_POST['confirm_cancel_bookings'] === '1';

        try {
            $result = $this->roomRuleService->updateActiveStatus(
                $caller,
                $id,
                $desiredActive,
                $confirmCancelBookings,
            );
        } catch (HttpException $exception) {
            if (in_array($exception->statusCode, [409, 422], true)) {
                http_response_code($exception->statusCode);
                $message = $this->resolveExceptionMessage($exception);
                $deactivationConfirmError = $exception->statusCode === 409
                    ? [
                        'roomId' => $id,
                        'message' => $message,
                        'count' => (int) ($exception->messageParams['count'] ?? 0),
                    ]
                    : null;

                $this->renderView(
                    caller: $caller,
                    isGlobalAdmin: $isGlobalAdmin,
                    filters: $filters,
                    flash: ['type' => 'error', 'message' => $message],
                    deactivationConfirmError: $deactivationConfirmError,
                );

                return;
            }

            throw $exception;
        }

        $updated = $result['room'];
        if ($updated->isActive()) {
            $flashMessage = $this->trans('admin.rooms.flash_room_reactivated', [
                'room' => $updated->name(),
            ]);
        } elseif ($result['cancelled_count'] > 0) {
            $flashMessage = $this->trans('admin.rooms.flash_room_deactivated_cancelled', [
                'room' => $updated->name(),
                'count' => $result['cancelled_count'],
            ]);
        } else {
            $flashMessage = $this->trans('admin.rooms.flash_room_deactivated', [
                'room' => $updated->name(),
            ]);
        }

        $this->setFlash('success', $flashMessage, channel: 'admin_rooms');
        $this->redirect($this->buildReturnPath($filters, 'room-' . $updated->id()), 303);
    }

    public function saveRule(): void
    {
        [$caller, $isGlobalAdmin] = $this->resolveCallerAndScope();
        $this->requireFormCsrf();

        $filters = $this->extractPostedFilters();
        $submitted = [
            'rule_id' => is_string($_POST['rule_id'] ?? null) ? trim($_POST['rule_id']) : '',
            'target_type' => is_string($_POST['target_type'] ?? null) ? trim($_POST['target_type']) : 'category',
            'dormitory_id' => is_string($_POST['dormitory_id'] ?? null) ? trim($_POST['dormitory_id']) : '',
            'category' => is_string($_POST['category'] ?? null) ? trim($_POST['category']) : '',
            'room_id' => is_string($_POST['room_id'] ?? null) ? trim($_POST['room_id']) : '',
            'rule_key' => is_string($_POST['rule_key'] ?? null) ? trim($_POST['rule_key']) : '',
            'rule_value' => is_string($_POST['rule_value'] ?? null) ? trim($_POST['rule_value']) : '',
            'description' => is_string($_POST['description'] ?? null) ? $_POST['description'] : '',
            'is_active' => isset($_POST['is_active']) && $_POST['is_active'] === '1',
        ];

        try {
            $result = $this->roomRuleService->saveRule($caller, $submitted);
        } catch (HttpException $exception) {
            if (in_array($exception->statusCode, [409, 422], true)) {
                http_response_code($exception->statusCode);
                $message = $this->resolveExceptionMessage($exception);
                $this->renderView(
                    caller: $caller,
                    isGlobalAdmin: $isGlobalAdmin,
                    filters: $filters,
                    flash: ['type' => 'error', 'message' => $message],
                    ruleFormError: [
                        'message' => $message,
                        'fields' => $exception->fields ?? [],
                        'old' => $submitted,
                    ],
                );

                return;
            }
            throw $exception;
        }

        $flashKey = $result['is_new']
            ? 'admin.rooms.flash_rule_created'
            : 'admin.rooms.flash_rule_updated';

        $this->setFlash('success', $this->trans($flashKey), channel: 'admin_rooms');
        $this->redirect($this->buildReturnPath($filters, 'booking-rules'), 303);
    }

    public function toggleRule(int $id): void
    {
        [$caller] = $this->resolveCallerAndScope();
        $this->requireFormCsrf();

        $filters = $this->extractPostedFilters();
        $desiredActive = null;
        if (isset($_POST['desired_active']) && is_string($_POST['desired_active'])) {
            $raw = trim($_POST['desired_active']);
            if ($raw === '1') {
                $desiredActive = true;
            } elseif ($raw === '0') {
                $desiredActive = false;
            }
        }

        $updated = $this->roomRuleService->toggleRule($caller, $id, $desiredActive);

        $this->setFlash(
            'success',
            $this->trans(
                $updated->isActive()
                    ? 'admin.rooms.flash_rule_enabled'
                    : 'admin.rooms.flash_rule_disabled',
            ),
            channel: 'admin_rooms',
        );

        $this->redirect($this->buildReturnPath($filters, 'booking-rules'), 303);
    }

    public function deleteRule(int $id): void
    {
        [$caller] = $this->resolveCallerAndScope();
        $this->requireFormCsrf();

        $filters = $this->extractPostedFilters();
        $this->roomRuleService->deleteRule($caller, $id);

        $this->setFlash('success', $this->trans('admin.rooms.flash_rule_deleted'), channel: 'admin_rooms');
        $this->redirect($this->buildReturnPath($filters, 'booking-rules'), 303);
    }

    /**
     * @return array{0: Caller, 1: bool}
     */
    private function resolveCallerAndScope(): array
    {
        $this->syncAuthenticatedUser($this->authService);
        $caller = $this->requireCaller();

        $isGlobalAdmin = $caller->role === Caller::ROLE_ADMIN;
        $listResource = $isGlobalAdmin ? [] : ['dormitoryId' => $caller->dormitoryId];
        $this->authorize(Authorization::ACTION_ROOM_MANAGE, $listResource);

        return [$caller, $isGlobalAdmin];
    }

    /**
     * @param array{q: ?string, dormitory: ?string, category: string, availability: string, page: int} $filters
     * @param array{type: string, message: string, title?: string}|null $flash
     * @param array{roomId: int, message: string, fields: array<string, string>, old: array<string, string>}|null $metadataFormError
     * @param array{roomId: int, message: string}|null $photoFormError
     * @param array{message: string, fields: array<string, string>, old: array<string, mixed>}|null $ruleFormError
     * @param array{roomId: int, message: string, count: int}|null $deactivationConfirmError
     */
    private function renderView(
        Caller $caller,
        bool $isGlobalAdmin,
        array $filters,
        ?array $flash = null,
        ?RoomBookingRule $editingRule = null,
        ?array $metadataFormError = null,
        ?array $photoFormError = null,
        ?array $ruleFormError = null,
        ?array $deactivationConfirmError = null,
    ): void {
        $roomsData = $this->roomRuleService->listRooms(
            caller: $caller,
            dormitoryFilter: $filters['dormitory'],
            categoryFilter: $filters['category'],
            availabilityFilter: $filters['availability'],
            search: $filters['q'],
            page: $filters['page'],
        );

        $dormitories = $this->roomRuleService->listVisibleDormitories($caller);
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
                $filters['dormitory'] !== null
                && strtolower($filters['dormitory']) !== 'all'
                && (
                    (string) $dorm->id() === $filters['dormitory']
                    || strtoupper($dorm->code()) === strtoupper($filters['dormitory'])
                )
            ) {
                $resolvedDormCode = strtoupper($dorm->code());
            }
        }

        $effectiveDormFilter = $isGlobalAdmin
            ? ($resolvedDormCode ?? 'all')
            : ($dormitoryList[0]['code'] ?? 'DS');

        $manageableRooms = $this->roomRuleService->listManageableRoomsForSelect($caller);
        $rules = $this->roomRuleService->listRules($caller);

        $this->render('admin-rooms', [
            'pageTitle' => $this->trans('admin.rooms.page_title'),
            'metaDescription' => $this->trans('admin.rooms.meta_description'),
            'stylesheets' => ['/css/main.css', '/css/admin.css'],
            'scripts' => ['/scripts/admin-rooms.js'],
            'currentPath' => '/admin/rooms',
            'dormitories' => $dormitoryList,
            'ownDormitoryId' => $caller->dormitoryId,
            'roomsData' => $roomsData,
            'manageableRooms' => $manageableRooms,
            'rulesList' => $rules,
            'activeFilters' => [
                'q' => $filters['q'] ?? '',
                'dormitory' => $effectiveDormFilter,
                'category' => $filters['category'],
                'availability' => $filters['availability'],
                'page' => $roomsData['meta']['page'],
            ],
            'isGlobalAdmin' => $isGlobalAdmin,
            'flash' => $flash,
            'editingRule' => $editingRule,
            'metadataFormError' => $metadataFormError,
            'photoFormError' => $photoFormError,
            'ruleFormError' => $ruleFormError,
            'deactivationConfirmError' => $deactivationConfirmError,
        ]);
    }

    /**
     * @return array{q: ?string, dormitory: ?string, category: string, availability: string, page: int}
     */
    private function extractPostedFilters(): array
    {
        $rawSearch = is_string($_POST['_q'] ?? null) ? trim($_POST['_q']) : '';
        $q = ($rawSearch !== '' && !str_contains($rawSearch, "\0") && mb_check_encoding($rawSearch, 'UTF-8'))
            ? mb_substr($rawSearch, 0, RoomRuleService::MAX_SEARCH_LENGTH, 'UTF-8')
            : null;

        $rawDorm = is_string($_POST['_dormitory'] ?? null) ? trim($_POST['_dormitory']) : '';
        $dormitory = ($rawDorm !== '' && !str_contains($rawDorm, "\0") && mb_strlen($rawDorm, 'UTF-8') <= 50)
            ? $rawDorm
            : null;

        $rawCat = is_string($_POST['_category'] ?? null) ? strtolower(trim($_POST['_category'])) : 'all';
        $category = in_array($rawCat, CommonRoom::VALID_CATEGORIES, true) ? $rawCat : 'all';

        $rawAvail = is_string($_POST['_availability'] ?? null) ? strtolower(trim($_POST['_availability'])) : 'all';
        $availability = in_array($rawAvail, RoomRuleService::ALLOWED_AVAILABILITY_FILTERS, true)
            ? $rawAvail
            : 'all';

        $rawPage = is_string($_POST['_page'] ?? null) ? trim($_POST['_page']) : '1';
        $page = filter_var($rawPage, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 10000]]);

        return [
            'q' => $q,
            'dormitory' => $dormitory,
            'category' => $category,
            'availability' => $availability,
            'page' => $page !== false ? $page : 1,
        ];
    }

    /**
     * @param array{q: ?string, dormitory: ?string, category: string, availability: string, page: int} $filters
     */
    private function buildReturnPath(array $filters, ?string $fragment = null): string
    {
        $query = [];
        if ($filters['q'] !== null && $filters['q'] !== '') {
            $query['q'] = $filters['q'];
        }
        if ($filters['dormitory'] !== null && $filters['dormitory'] !== '' && strtolower($filters['dormitory']) !== 'all') {
            $query['dormitory'] = $filters['dormitory'];
        }
        if ($filters['category'] !== 'all') {
            $query['category'] = $filters['category'];
        }
        if ($filters['availability'] !== 'all') {
            $query['availability'] = $filters['availability'];
        }
        if ($filters['page'] > 1) {
            $query['page'] = $filters['page'];
        }

        $path = '/admin/rooms';
        if ($query !== []) {
            $path .= '?' . http_build_query($query);
        }

        if ($fragment !== null && preg_match('/^[a-zA-Z0-9_-]+$/', $fragment) === 1) {
            $path .= '#' . $fragment;
        }

        return $path;
    }

    private function resolveExceptionMessage(HttpException $exception): string
    {
        if ($exception->messageKey !== null) {
            return $this->trans($exception->messageKey, $exception->messageParams);
        }

        return $exception->getMessage();
    }
}
