<?php

use App\Model\CommonRoom;
use App\Model\RoomBookingRule;

$user = is_array($currentUser ?? null) ? $currentUser : [];
$dormitoriesList = is_array($dormitories ?? null) ? $dormitories : [];
$ownDormId = (int) ($ownDormitoryId ?? ($user['dormitory_id'] ?? 0));
$globalAdmin = !empty($isGlobalAdmin);

$roomsPayload = is_array($roomsData ?? null) ? $roomsData : ['items' => [], 'meta' => []];
$rooms = is_array($roomsPayload['items'] ?? null) ? $roomsPayload['items'] : [];
$meta = is_array($roomsPayload['meta'] ?? null) ? $roomsPayload['meta'] : [];
$summary = is_array($meta['summary'] ?? null)
    ? $meta['summary']
    : ['total' => 0, 'available' => 0, 'maintenance' => 0, 'inactive' => 0];
$upcomingCounts = is_array($roomsPayload['upcoming_counts'] ?? null) ? $roomsPayload['upcoming_counts'] : [];

$filters = is_array($activeFilters ?? null) ? $activeFilters : [];
$activeSearch = (string) ($filters['q'] ?? '');
$activeDorm = (string) ($filters['dormitory'] ?? 'all');
$activeCategory = (string) ($filters['category'] ?? 'all');
$activeAvailability = (string) ($filters['availability'] ?? 'all');
$activePage = max(1, (int) ($meta['page'] ?? 1));
$totalPages = max(1, (int) ($meta['total_pages'] ?? 1));
$perPage = max(1, (int) ($meta['per_page'] ?? 10));
$filteredTotal = max(0, (int) ($meta['total'] ?? count($rooms)));

$manageableRoomsList = is_array($manageableRooms ?? null) ? $manageableRooms : [];
$rulesItems = is_array($rulesList ?? null) ? $rulesList : [];

$ownDormLabel = trim(((string) ($user['dormitory_code'] ?? '')) . ' ' . ((string) ($user['dormitory_name'] ?? '')));
if ($ownDormLabel === '') {
    $ownDormLabel = (string) ($user['dormitory_code'] ?? 'DS');
}

$escapedCsrf = htmlspecialchars((string) ($csrfToken ?? ''), ENT_QUOTES, 'UTF-8');

$categoryLabels = [
    'laundry' => $t('admin.rooms.cat_laundry'),
    'billiards' => $t('admin.rooms.cat_billiards'),
    'tabletennis' => $t('admin.rooms.cat_tabletennis'),
    'cinema' => $t('admin.rooms.cat_cinema'),
    'boardgames' => $t('admin.rooms.cat_boardgames'),
    'chillout' => $t('admin.rooms.cat_chillout'),
    'study' => $t('admin.rooms.cat_study'),
    'other' => $t('admin.rooms.cat_other'),
];

$ruleKeyLabels = [
    RoomBookingRule::RULE_MAX_DURATION_HOURS => $t('admin.rooms.rule_key.max_duration_hours'),
    RoomBookingRule::RULE_MAX_DAILY_HOURS => $t('admin.rooms.rule_key.max_daily_hours'),
    RoomBookingRule::RULE_MAX_WEEKLY_BOOKINGS => $t('admin.rooms.rule_key.max_weekly_bookings'),
    RoomBookingRule::RULE_MIN_ADVANCE_MINUTES => $t('admin.rooms.rule_key.min_advance_minutes'),
    RoomBookingRule::RULE_MAX_ADVANCE_DAYS => $t('admin.rooms.rule_key.max_advance_days'),
    RoomBookingRule::RULE_RESTRICT_TO_RESIDENT_DORMITORY => $t('admin.rooms.rule_key.restrict_to_resident_dormitory'),
];

$ruleHints = [
    RoomBookingRule::RULE_MAX_DURATION_HOURS => $t('admin.rooms.rule_hint.max_duration_hours'),
    RoomBookingRule::RULE_MAX_DAILY_HOURS => $t('admin.rooms.rule_hint.max_daily_hours'),
    RoomBookingRule::RULE_MAX_WEEKLY_BOOKINGS => $t('admin.rooms.rule_hint.max_weekly_bookings'),
    RoomBookingRule::RULE_MIN_ADVANCE_MINUTES => $t('admin.rooms.rule_hint.min_advance_minutes'),
    RoomBookingRule::RULE_MAX_ADVANCE_DAYS => $t('admin.rooms.rule_hint.max_advance_days'),
    RoomBookingRule::RULE_RESTRICT_TO_RESIDENT_DORMITORY => $t('admin.rooms.rule_hint.restrict_to_resident_dormitory'),
];

$fallbackPhotosByCategory = [
    'laundry' => '/img/room-laundry.jpg',
    'billiards' => '/img/room-billiards.jpg',
    'tabletennis' => '/img/room-tabletennis.jpg',
    'cinema' => '/img/room-cinema.jpg',
    'boardgames' => '/img/room-boardgames.jpg',
    'chillout' => '/img/room-cinema.jpg',
    'study' => '/img/room-coworking.jpg',
    'other' => '/img/room-tabletennis.jpg',
];

$resolveRoomPhoto = static function (?string $rawPath, string $category) use ($fallbackPhotosByCategory): string {
    $fallback = $fallbackPhotosByCategory[$category] ?? '/img/room-tabletennis.jpg';
    if (!is_string($rawPath)) {
        return $fallback;
    }

    $trimmed = trim($rawPath);
    if (
        $trimmed === ''
        || !str_starts_with($trimmed, '/')
        || str_starts_with($trimmed, '//')
        || str_contains($trimmed, '..')
        || str_contains($trimmed, '\\')
        || preg_match('/[\x00-\x1F\x7F]/', $trimmed) === 1
    ) {
        return $fallback;
    }

    return $trimmed;
};

$renderFilterHiddenFields = static function () use ($activeSearch, $activeDorm, $activeCategory, $activeAvailability, $activePage): void {
    ?>
    <input type="hidden" name="_q" value="<?= htmlspecialchars($activeSearch, ENT_QUOTES, 'UTF-8') ?>" />
    <input type="hidden" name="_dormitory" value="<?= htmlspecialchars($activeDorm, ENT_QUOTES, 'UTF-8') ?>" />
    <input type="hidden" name="_category" value="<?= htmlspecialchars($activeCategory, ENT_QUOTES, 'UTF-8') ?>" />
    <input type="hidden" name="_availability" value="<?= htmlspecialchars($activeAvailability, ENT_QUOTES, 'UTF-8') ?>" />
    <input type="hidden" name="_page" value="<?= (int) $activePage ?>" />
    <?php
};

$buildPageUrl = static function (int $targetPage) use ($activeSearch, $activeDorm, $activeCategory, $activeAvailability, $globalAdmin): string {
    $params = [];
    if ($activeSearch !== '') {
        $params['q'] = $activeSearch;
    }
    if ($globalAdmin && $activeDorm !== '' && strtolower($activeDorm) !== 'all') {
        $params['dormitory'] = $activeDorm;
    }
    if ($activeCategory !== 'all') {
        $params['category'] = $activeCategory;
    }
    if ($activeAvailability !== 'all') {
        $params['availability'] = $activeAvailability;
    }
    if ($targetPage > 1) {
        $params['page'] = $targetPage;
    }

    return $params === [] ? '/admin/rooms' : '/admin/rooms?' . http_build_query($params);
};

$buildEditRuleUrl = static function (int $ruleId) use ($activeSearch, $activeDorm, $activeCategory, $activeAvailability, $activePage, $globalAdmin): string {
    $params = [];
    if ($activeSearch !== '') {
        $params['q'] = $activeSearch;
    }
    if ($globalAdmin && $activeDorm !== '' && strtolower($activeDorm) !== 'all') {
        $params['dormitory'] = $activeDorm;
    }
    if ($activeCategory !== 'all') {
        $params['category'] = $activeCategory;
    }
    if ($activeAvailability !== 'all') {
        $params['availability'] = $activeAvailability;
    }
    if ($activePage > 1) {
        $params['page'] = $activePage;
    }
    $params['edit_rule'] = $ruleId;

    return '/admin/rooms?' . http_build_query($params) . '#booking-rule-form-section';
};

$formatRuleValueDisplay = static function (RoomBookingRule $rule) use ($t): string {
    $key = $rule->ruleKey();
    $val = $rule->ruleValue();

    return match ($key) {
        RoomBookingRule::RULE_MAX_DURATION_HOURS,
        RoomBookingRule::RULE_MAX_DAILY_HOURS => $t('admin.rooms.rule_value_hours', ['value' => $val]),
        RoomBookingRule::RULE_MAX_WEEKLY_BOOKINGS => $t('admin.rooms.rule_value_bookings', ['value' => $val]),
        RoomBookingRule::RULE_MIN_ADVANCE_MINUTES => $t('admin.rooms.rule_value_minutes', ['value' => $val]),
        RoomBookingRule::RULE_MAX_ADVANCE_DAYS => $t('admin.rooms.rule_value_days', ['value' => $val]),
        RoomBookingRule::RULE_RESTRICT_TO_RESIDENT_DORMITORY => in_array(strtolower(trim($val)), ['true', '1', 'yes'], true)
            ? $t('admin.rooms.rule_value_yes')
            : $t('admin.rooms.rule_value_no'),
        default => $val,
    };
};

$fromRow = $filteredTotal === 0 ? 0 : (($activePage - 1) * $perPage) + 1;
$toRow = $filteredTotal === 0 ? 0 : min($filteredTotal, $fromRow + count($rooms) - 1);
$paginationText = $filteredTotal === 0
    ? $t('admin.rooms.pagination_summary_zero')
    : $t('admin.rooms.pagination_summary', ['from' => $fromRow, 'to' => $toRow, 'total' => $filteredTotal]);

$metadataErr = is_array($metadataFormError ?? null) ? $metadataFormError : null;
$photoErr = is_array($photoFormError ?? null) ? $photoFormError : null;
$ruleErr = is_array($ruleFormError ?? null) ? $ruleFormError : null;
$deactivationConfirmErr = is_array($deactivationConfirmError ?? null) ? $deactivationConfirmError : null;
$editRuleObj = ($editingRule ?? null) instanceof RoomBookingRule ? $editingRule : null;

$ruleFormValues = [
    'rule_id' => '',
    'target_type' => RoomBookingRule::TARGET_TYPE_CATEGORY,
    'dormitory_id' => $globalAdmin ? 'all' : (string) $ownDormId,
    'category' => 'laundry',
    'room_id' => '',
    'rule_key' => RoomBookingRule::RULE_MAX_DURATION_HOURS,
    'rule_value' => '',
    'description' => '',
    'is_active' => true,
];

if ($ruleErr !== null && is_array($ruleErr['old'] ?? null)) {
    $old = $ruleErr['old'];
    $ruleFormValues = [
        'rule_id' => (string) ($old['rule_id'] ?? ''),
        'target_type' => (string) ($old['target_type'] ?? RoomBookingRule::TARGET_TYPE_CATEGORY),
        'dormitory_id' => (string) ($old['dormitory_id'] ?? ($globalAdmin ? 'all' : (string) $ownDormId)),
        'category' => (string) ($old['category'] ?? 'laundry'),
        'room_id' => (string) ($old['room_id'] ?? ''),
        'rule_key' => (string) ($old['rule_key'] ?? RoomBookingRule::RULE_MAX_DURATION_HOURS),
        'rule_value' => (string) ($old['rule_value'] ?? ''),
        'description' => (string) ($old['description'] ?? ''),
        'is_active' => !empty($old['is_active']),
    ];
} elseif ($editRuleObj !== null) {
    $ruleFormValues = [
        'rule_id' => (string) $editRuleObj->id(),
        'target_type' => $editRuleObj->targetType(),
        'dormitory_id' => $editRuleObj->dormitoryId() !== null ? (string) $editRuleObj->dormitoryId() : 'all',
        'category' => (string) ($editRuleObj->category() ?? 'laundry'),
        'room_id' => $editRuleObj->roomId() !== null ? (string) $editRuleObj->roomId() : '',
        'rule_key' => $editRuleObj->ruleKey(),
        'rule_value' => $editRuleObj->ruleValue(),
        'description' => $editRuleObj->description(),
        'is_active' => $editRuleObj->isActive(),
    ];
}

$isEditingRule = $ruleFormValues['rule_id'] !== '';
$ruleFieldErrors = is_array($ruleErr['fields'] ?? null) ? $ruleErr['fields'] : [];

$i18nPayload = [
    'ruleFormAddTitle' => $t('admin.rooms.rule_form_add_title'),
    'ruleFormEditTitleTpl' => $t('admin.rooms.rule_form_edit_title'),
    'ruleSubmitAdd' => $t('admin.rooms.rule_submit_add'),
    'ruleSubmitSave' => $t('admin.rooms.rule_submit_save'),
    'ruleHints' => $ruleHints,
    'photoSelectedTpl' => $t('admin.rooms.photo_selected'),
    'photoRequiredClient' => $t('upload.error.no_file'),
    'photoTooLargeClient' => $t('admin.rooms.error.photo_too_large_client', ['max_mb' => 5]),
    'photoTypeClient' => $t('admin.rooms.error.photo_type_client'),
    'ruleDeleteDialogMsgTpl' => $t('admin.rooms.rule_delete_dialog_message'),
    'roomDeactivateDialogMsgTpl' => $t('admin.rooms.deactivate_dialog_message'),
    'roomDeactivateDialogMsgBookingsTpl' => $t('admin.rooms.deactivate_dialog_message_bookings'),
    'roomDeactivateConfirm' => $t('admin.rooms.deactivate_dialog_confirm'),
    'roomDeactivateConfirmBookingsTpl' => $t('admin.rooms.deactivate_dialog_confirm_bookings'),
];
$jsonFlags = JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT;
$i18nJson = json_encode($i18nPayload, $jsonFlags);
?>
<?php require __DIR__ . '/partials/navigation.php'; ?>

<main
    id="main-content"
    class="admin-page"
    data-is-global-admin="<?= $globalAdmin ? '1' : '0' ?>"
    data-own-dormitory-id="<?= (int) $ownDormId ?>"
    data-i18n="<?= htmlspecialchars((string) $i18nJson, ENT_QUOTES, 'UTF-8') ?>"
>
    <div class="admin-container">
        <nav class="admin-breadcrumb desktop-only" aria-label="<?= htmlspecialchars($t('admin.users.breadcrumb_aria'), ENT_QUOTES, 'UTF-8') ?>">
            <a href="/" class="admin-breadcrumb-link"><?= htmlspecialchars($t('admin.users.breadcrumb_home'), ENT_QUOTES, 'UTF-8') ?></a>
            <span class="ikona-mask ikona-chevron-right admin-breadcrumb-sep" aria-hidden="true"></span>
            <a href="/admin/users" class="admin-breadcrumb-link"><?= htmlspecialchars($t('admin.users.breadcrumb_current'), ENT_QUOTES, 'UTF-8') ?></a>
            <span class="ikona-mask ikona-chevron-right admin-breadcrumb-sep" aria-hidden="true"></span>
            <span class="admin-breadcrumb-current" aria-current="page"><?= htmlspecialchars($t('admin.rooms.breadcrumb_current'), ENT_QUOTES, 'UTF-8') ?></span>
        </nav>

        <div class="admin-mobile-back mobile-only">
            <a href="/" class="admin-back-link">
                <span class="ikona-mask ikona-arrow-left" aria-hidden="true"></span>
                <span><?= htmlspecialchars($t('admin.users.back_to_portal'), ENT_QUOTES, 'UTF-8') ?></span>
            </a>
        </div>

        <?php
        $activeAdminSection = 'rooms';
        require __DIR__ . '/partials/admin/section-tabs.php';
        ?>

        <section class="admin-hero" aria-labelledby="admin-rooms-heading">
            <div class="admin-hero-copy">
                <span class="admin-hero-eyebrow"><?= htmlspecialchars($t('admin.users.hero_eyebrow'), ENT_QUOTES, 'UTF-8') ?></span>
                <h1 id="admin-rooms-heading" class="admin-hero-title"><?= htmlspecialchars($t('admin.rooms.heading'), ENT_QUOTES, 'UTF-8') ?></h1>
                <p class="admin-hero-subtitle">
                    <?= htmlspecialchars(
                        $globalAdmin
                            ? $t('admin.rooms.subtitle_admin')
                            : $t('admin.rooms.subtitle_dorm', ['dorm' => $ownDormLabel]),
                        ENT_QUOTES,
                        'UTF-8',
                    ) ?>
                </p>
            </div>

            <dl class="admin-summary-box admin-summary-box--rooms">
                <div class="admin-summary-stat">
                    <dt class="admin-summary-label"><?= htmlspecialchars($t('admin.rooms.stat_all'), ENT_QUOTES, 'UTF-8') ?></dt>
                    <dd class="admin-summary-value"><?= (int) ($summary['total'] ?? 0) ?></dd>
                </div>
                <div class="admin-summary-stat">
                    <dt class="admin-summary-label"><?= htmlspecialchars($t('admin.rooms.stat_available'), ENT_QUOTES, 'UTF-8') ?></dt>
                    <dd class="admin-summary-value admin-summary-value--active"><?= (int) ($summary['available'] ?? 0) ?></dd>
                </div>
                <div class="admin-summary-stat">
                    <dt class="admin-summary-label"><?= htmlspecialchars($t('admin.rooms.stat_maintenance'), ENT_QUOTES, 'UTF-8') ?></dt>
                    <dd class="admin-summary-value admin-summary-value--maintenance"><?= (int) ($summary['maintenance'] ?? 0) ?></dd>
                </div>
                <div class="admin-summary-stat">
                    <dt class="admin-summary-label"><?= htmlspecialchars($t('admin.rooms.stat_inactive'), ENT_QUOTES, 'UTF-8') ?></dt>
                    <dd class="admin-summary-value admin-summary-value--inactive"><?= (int) ($summary['inactive'] ?? 0) ?></dd>
                </div>
            </dl>
        </section>

        <?php if (!empty($flash)) {
            require __DIR__ . '/partials/flash.php';
        } ?>

        <!-- Section 1: Common Rooms & Laundries -->
        <section class="admin-card" aria-labelledby="admin-rooms-list-heading">
            <div class="admin-card-header">
                <div class="admin-list-heading-row">
                    <h2 id="admin-rooms-list-heading" class="admin-list-heading">
                        <?= htmlspecialchars(
                            $globalAdmin
                                ? $t('admin.rooms.list_heading')
                                : $t('admin.rooms.list_heading_dorm', ['dorm' => $ownDormLabel]),
                            ENT_QUOTES,
                            'UTF-8',
                        ) ?>
                    </h2>
                    <span
                        class="admin-count-badge"
                        role="status"
                        aria-live="polite"
                        aria-label="<?= htmlspecialchars($t('admin.rooms.list_count_aria', ['count' => $filteredTotal]), ENT_QUOTES, 'UTF-8') ?>"
                    ><?= $filteredTotal ?></span>
                </div>

                <form id="admin-rooms-filters-form" class="admin-filters admin-filters--rooms" method="get" action="/admin/rooms" role="search">
                    <div class="admin-filter-group admin-filter-group--search">
                        <label for="admin-rooms-search" class="admin-filter-label"><?= htmlspecialchars($t('admin.rooms.filter_search_label'), ENT_QUOTES, 'UTF-8') ?></label>
                        <div class="admin-search-wrap">
                            <span class="ikona-mask ikona-search admin-search-icon" aria-hidden="true"></span>
                            <input
                                type="search"
                                id="admin-rooms-search"
                                name="q"
                                class="admin-input admin-input--search"
                                maxlength="100"
                                autocomplete="off"
                                value="<?= htmlspecialchars($activeSearch, ENT_QUOTES, 'UTF-8') ?>"
                                placeholder="<?= htmlspecialchars($t('admin.rooms.filter_search_placeholder'), ENT_QUOTES, 'UTF-8') ?>"
                            />
                        </div>
                    </div>

                    <div class="admin-filter-pair">
                        <div class="admin-filter-group admin-filter-group--select">
                            <label for="admin-rooms-filter-category" class="admin-filter-label"><?= htmlspecialchars($t('admin.rooms.filter_category_label'), ENT_QUOTES, 'UTF-8') ?></label>
                            <div class="admin-select-wrap">
                                <select id="admin-rooms-filter-category" name="category" class="admin-select">
                                    <option value="all"<?= $activeCategory === 'all' ? ' selected' : '' ?>><?= htmlspecialchars($t('admin.rooms.filter_category_all'), ENT_QUOTES, 'UTF-8') ?></option>
                                    <?php foreach ($categoryLabels as $catVal => $catLabel): ?>
                                        <option value="<?= htmlspecialchars($catVal, ENT_QUOTES, 'UTF-8') ?>"<?= $activeCategory === $catVal ? ' selected' : '' ?>>
                                            <?= htmlspecialchars($catLabel, ENT_QUOTES, 'UTF-8') ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <span class="ikona-mask ikona-dropdown admin-select-chevron" aria-hidden="true"></span>
                            </div>
                        </div>

                        <div class="admin-filter-group admin-filter-group--select">
                            <label for="admin-rooms-filter-availability" class="admin-filter-label"><?= htmlspecialchars($t('admin.rooms.filter_status_label'), ENT_QUOTES, 'UTF-8') ?></label>
                            <div class="admin-select-wrap">
                                <select id="admin-rooms-filter-availability" name="availability" class="admin-select">
                                    <option value="all"<?= $activeAvailability === 'all' ? ' selected' : '' ?>><?= htmlspecialchars($t('admin.rooms.filter_status_all'), ENT_QUOTES, 'UTF-8') ?></option>
                                    <option value="available"<?= $activeAvailability === 'available' ? ' selected' : '' ?>><?= htmlspecialchars($t('admin.rooms.status_available'), ENT_QUOTES, 'UTF-8') ?></option>
                                    <option value="maintenance"<?= $activeAvailability === 'maintenance' ? ' selected' : '' ?>><?= htmlspecialchars($t('admin.rooms.status_maintenance'), ENT_QUOTES, 'UTF-8') ?></option>
                                    <option value="inactive"<?= $activeAvailability === 'inactive' ? ' selected' : '' ?>><?= htmlspecialchars($t('admin.rooms.status_inactive'), ENT_QUOTES, 'UTF-8') ?></option>
                                </select>
                                <span class="ikona-mask ikona-dropdown admin-select-chevron" aria-hidden="true"></span>
                            </div>
                        </div>
                    </div>

                    <div class="admin-filter-group admin-filter-group--dorm">
                        <label for="admin-rooms-filter-dormitory" class="admin-filter-label"><?= htmlspecialchars($t('admin.users.filter_dorm_label'), ENT_QUOTES, 'UTF-8') ?></label>
                        <div class="admin-select-wrap">
                            <select
                                id="admin-rooms-filter-dormitory"
                                name="dormitory"
                                class="admin-select"
                                <?= !$globalAdmin ? 'disabled aria-disabled="true"' : '' ?>
                            >
                                <?php if ($globalAdmin): ?>
                                    <option value="all"<?= strtolower($activeDorm) === 'all' ? ' selected' : '' ?>><?= htmlspecialchars($t('admin.users.filter_dorm_all'), ENT_QUOTES, 'UTF-8') ?></option>
                                <?php endif; ?>
                                <?php foreach ($dormitoriesList as $dorm): ?>
                                    <?php
                                    $dCode = strtoupper((string) ($dorm['code'] ?? ''));
                                    $dName = trim((string) ($dorm['name'] ?? ''));
                                    $dSelected = strtoupper($activeDorm) === $dCode || !$globalAdmin;
                                    ?>
                                    <option value="<?= htmlspecialchars($dCode, ENT_QUOTES, 'UTF-8') ?>"<?= $dSelected ? ' selected' : '' ?>>
                                        <?= htmlspecialchars(trim($dCode . ' ' . $dName), ENT_QUOTES, 'UTF-8') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <span class="ikona-mask ikona-dropdown admin-select-chevron" aria-hidden="true"></span>
                        </div>
                    </div>

                    <div class="admin-filter-actions">
                        <button type="submit" class="ui-btn ui-btn--secondary admin-btn-compact">
                            <?= htmlspecialchars($t('admin.rooms.filter_submit'), ENT_QUOTES, 'UTF-8') ?>
                        </button>
                        <?php if ($activeSearch !== '' || $activeCategory !== 'all' || $activeAvailability !== 'all' || ($globalAdmin && strtolower($activeDorm) !== 'all')): ?>
                            <a href="/admin/rooms" class="ui-btn ui-btn--secondary admin-btn-compact">
                                <?= htmlspecialchars($t('admin.rooms.filter_reset'), ENT_QUOTES, 'UTF-8') ?>
                            </a>
                        <?php endif; ?>
                    </div>
                </form>
            </div>

            <div class="admin-separator" aria-hidden="true"></div>

            <?php if ($rooms === []): ?>
                <div class="ui-state ui-state--empty admin-state-pad" role="status" aria-live="polite">
                    <span class="ui-state-icon" aria-hidden="true">
                        <span class="ikona-mask ikona-search"></span>
                    </span>
                    <h3 class="ui-state-title"><?= htmlspecialchars($t('admin.rooms.empty_title'), ENT_QUOTES, 'UTF-8') ?></h3>
                    <p class="ui-state-message"><?= htmlspecialchars($t('admin.rooms.empty_message'), ENT_QUOTES, 'UTF-8') ?></p>
                    <div class="ui-state-actions">
                        <a href="/admin/rooms" class="ui-btn ui-btn--secondary">
                            <?= htmlspecialchars($t('admin.rooms.empty_reset'), ENT_QUOTES, 'UTF-8') ?>
                        </a>
                    </div>
                </div>
            <?php else: ?>
                <div class="admin-rooms-list">
                    <?php foreach ($rooms as $room): ?>
                        <?php require __DIR__ . '/partials/admin/room-card.php'; ?>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <div class="admin-separator" aria-hidden="true"></div>

            <div class="admin-pagination-bar">
                <p class="admin-pagination-summary"><?= htmlspecialchars($paginationText, ENT_QUOTES, 'UTF-8') ?></p>
                <nav
                    class="admin-pagination"
                    aria-label="<?= htmlspecialchars($t('admin.rooms.pagination_aria'), ENT_QUOTES, 'UTF-8') ?>"
                >
                    <?php if ($activePage <= 1): ?>
                        <button type="button" class="admin-page-btn" disabled aria-label="<?= htmlspecialchars($t('admin.users.pagination_prev'), ENT_QUOTES, 'UTF-8') ?>">
                            <span class="ikona-mask ikona-chevron-right admin-icon-flip" aria-hidden="true"></span>
                        </button>
                    <?php else: ?>
                        <a href="<?= htmlspecialchars($buildPageUrl($activePage - 1), ENT_QUOTES, 'UTF-8') ?>" class="admin-page-btn" aria-label="<?= htmlspecialchars($t('admin.users.pagination_prev'), ENT_QUOTES, 'UTF-8') ?>">
                            <span class="ikona-mask ikona-chevron-right admin-icon-flip" aria-hidden="true"></span>
                        </a>
                    <?php endif; ?>

                    <div class="admin-page-numbers">
                        <?php for ($p = 1; $p <= $totalPages; $p++): ?>
                            <a
                                href="<?= htmlspecialchars($buildPageUrl($p), ENT_QUOTES, 'UTF-8') ?>"
                                class="admin-page-btn<?= $p === $activePage ? ' is-active' : '' ?>"
                                aria-label="<?= htmlspecialchars($t('admin.users.pagination_page', ['page' => $p]), ENT_QUOTES, 'UTF-8') ?>"
                                <?= $p === $activePage ? 'aria-current="page"' : '' ?>
                            ><?= $p ?></a>
                        <?php endfor; ?>
                    </div>

                    <?php if ($activePage >= $totalPages): ?>
                        <button type="button" class="admin-page-btn" disabled aria-label="<?= htmlspecialchars($t('admin.users.pagination_next'), ENT_QUOTES, 'UTF-8') ?>">
                            <span class="ikona-mask ikona-chevron-right" aria-hidden="true"></span>
                        </button>
                    <?php else: ?>
                        <a href="<?= htmlspecialchars($buildPageUrl($activePage + 1), ENT_QUOTES, 'UTF-8') ?>" class="admin-page-btn" aria-label="<?= htmlspecialchars($t('admin.users.pagination_next'), ENT_QUOTES, 'UTF-8') ?>">
                            <span class="ikona-mask ikona-chevron-right" aria-hidden="true"></span>
                        </a>
                    <?php endif; ?>
                </nav>
            </div>
        </section>

        <?php require __DIR__ . '/partials/admin/booking-rules.php'; ?>
    </div>

    <?php require __DIR__ . '/partials/admin/room-dialogs.php'; ?>
</main>

<?php require __DIR__ . '/partials/footer.php'; ?>
<?php require __DIR__ . '/partials/mobile-nav.php'; ?>
