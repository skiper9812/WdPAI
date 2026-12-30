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

        <nav class="admin-section-tabs" aria-label="<?= htmlspecialchars($t('admin.nav.aria'), ENT_QUOTES, 'UTF-8') ?>">
            <a href="/admin/users" class="admin-section-tab">
                <span class="ikona-mask ikona-user" aria-hidden="true"></span>
                <span><?= htmlspecialchars($t('admin.nav.users'), ENT_QUOTES, 'UTF-8') ?></span>
            </a>
            <a href="/admin/rooms" class="admin-section-tab is-active" aria-current="page">
                <span class="ikona-mask ikona-dorm" aria-hidden="true"></span>
                <span><?= htmlspecialchars($t('admin.nav.rooms'), ENT_QUOTES, 'UTF-8') ?></span>
            </a>
        </nav>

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
                        <?php
                        /** @var CommonRoom $room */
                        $rId = $room->id();
                        $rName = $room->name();
                        $rLocation = $room->location();
                        $rDesc = $room->description();
                        $rCapacity = $room->capacity();
                        $rSlotMinutes = $room->slotMinutes();
                        $rCategory = $room->category();
                        $rCategoryLabel = $categoryLabels[$rCategory] ?? $rCategory;
                        $rStatus = $room->availabilityStatus();
                        $isRoomActive = $room->isActive();
                        $isMaintenance = $rStatus === CommonRoom::STATUS_MAINTENANCE;
                        $nextStatus = $isMaintenance ? CommonRoom::STATUS_AVAILABLE : CommonRoom::STATUS_MAINTENANCE;
                        $upcomingCount = (int) ($upcomingCounts[$rId] ?? 0);
                        $photoUrl = $resolveRoomPhoto($room->photoPath(), $rCategory);
                        $isCustomPhoto = is_string($room->photoPath()) && str_starts_with($room->photoPath(), '/uploads/rooms/');

                        $hasMetaErr = $metadataErr !== null && (int) ($metadataErr['roomId'] ?? 0) === $rId;
                        $metaErrFields = $hasMetaErr && is_array($metadataErr['fields'] ?? null) ? $metadataErr['fields'] : [];
                        $metaOld = $hasMetaErr && is_array($metadataErr['old'] ?? null) ? $metadataErr['old'] : [];

                        $formName = $hasMetaErr ? (string) ($metaOld['name'] ?? $rName) : $rName;
                        $formLocation = $hasMetaErr ? (string) ($metaOld['location'] ?? $rLocation) : $rLocation;
                        $formCapacity = $hasMetaErr ? (string) ($metaOld['capacity'] ?? (string) $rCapacity) : (string) $rCapacity;
                        $formSlotMinutes = $hasMetaErr ? (string) ($metaOld['slot_minutes'] ?? (string) $rSlotMinutes) : (string) $rSlotMinutes;
                        $formDesc = $hasMetaErr ? (string) ($metaOld['description'] ?? $rDesc) : $rDesc;

                        $hasPhotoErr = $photoErr !== null && (int) ($photoErr['roomId'] ?? 0) === $rId;
                        $hasDeactivateErr = $deactivationConfirmErr !== null && (int) ($deactivationConfirmErr['roomId'] ?? 0) === $rId;
                        ?>
                        <article id="room-<?= $rId ?>" class="admin-room-card<?= !$isRoomActive ? ' admin-room-card--inactive' : '' ?>" aria-labelledby="room-title-<?= $rId ?>">
                            <div class="admin-room-media">
                                <div class="admin-room-photo-frame">
                                    <img
                                        src="<?= htmlspecialchars($photoUrl, ENT_QUOTES, 'UTF-8') ?>"
                                        alt="<?= htmlspecialchars($rName, ENT_QUOTES, 'UTF-8') ?>"
                                        class="admin-room-photo"
                                        data-room-preview="<?= $rId ?>"
                                        data-original-src="<?= htmlspecialchars($photoUrl, ENT_QUOTES, 'UTF-8') ?>"
                                        loading="lazy"
                                    />
                                    <span class="admin-room-photo-badge admin-room-photo-badge--top">
                                        <?= htmlspecialchars($room->dormitoryCode() . ' · ' . $room->roomNumber(), ENT_QUOTES, 'UTF-8') ?>
                                    </span>
                                    <span class="admin-room-photo-badge admin-room-photo-badge--bottom">
                                        <?= htmlspecialchars(
                                            $isCustomPhoto
                                                ? $t('admin.rooms.photo_badge_custom')
                                                : $t('admin.rooms.photo_badge_default'),
                                            ENT_QUOTES,
                                            'UTF-8',
                                        ) ?>
                                    </span>
                                </div>

                                <form
                                    method="post"
                                    action="/admin/rooms/<?= $rId ?>/photo"
                                    enctype="multipart/form-data"
                                    class="admin-room-photo-form"
                                    data-room-photo-form="<?= $rId ?>"
                                    novalidate
                                >
                                    <input type="hidden" name="csrf_token" value="<?= $escapedCsrf ?>" />
                                    <input type="hidden" name="MAX_FILE_SIZE" value="5242880" />
                                    <?php $renderFilterHiddenFields(); ?>

                                    <label for="room-photo-input-<?= $rId ?>" class="admin-filter-label">
                                        <?= htmlspecialchars($t('admin.rooms.photo_label'), ENT_QUOTES, 'UTF-8') ?>
                                    </label>
                                    <input
                                        type="file"
                                        id="room-photo-input-<?= $rId ?>"
                                        name="photo"
                                        class="admin-file-input"
                                        accept="image/jpeg,image/png,image/webp"
                                        data-room-photo-input="<?= $rId ?>"
                                        aria-describedby="room-photo-hint-<?= $rId ?><?= $hasPhotoErr ? ' room-photo-error-' . $rId : '' ?>"
                                        <?= $hasPhotoErr ? 'aria-invalid="true"' : '' ?>
                                        <?= !$isRoomActive ? 'disabled aria-disabled="true"' : 'required' ?>
                                    />
                                    <p id="room-photo-hint-<?= $rId ?>" class="admin-dialog-hint">
                                        <?= htmlspecialchars($t('admin.rooms.photo_hint'), ENT_QUOTES, 'UTF-8') ?>
                                    </p>
                                    <p
                                        id="room-photo-selected-<?= $rId ?>"
                                        class="admin-file-selected"
                                        role="status"
                                        aria-live="polite"
                                        hidden
                                    ></p>
                                    <p
                                        id="room-photo-error-<?= $rId ?>"
                                        class="admin-field-error"
                                        role="alert"
                                        <?= $hasPhotoErr ? '' : 'hidden' ?>
                                    ><?= $hasPhotoErr ? htmlspecialchars((string) $photoErr['message'], ENT_QUOTES, 'UTF-8') : '' ?></p>

                                    <button
                                        type="submit"
                                        class="ui-btn ui-btn--secondary admin-btn-compact admin-btn-full"
                                        <?= !$isRoomActive ? 'disabled aria-disabled="true"' : '' ?>
                                    >
                                        <?= htmlspecialchars($t('admin.rooms.photo_submit'), ENT_QUOTES, 'UTF-8') ?><span class="sr-only"> (<?= htmlspecialchars($rName, ENT_QUOTES, 'UTF-8') ?>)</span>
                                    </button>
                                </form>
                            </div>

                            <div class="admin-room-body">
                                <div class="admin-room-top">
                                    <div class="admin-room-title-group">
                                        <div class="admin-room-tags">
                                            <span class="admin-room-chip"><?= htmlspecialchars(trim($room->dormitoryCode() . ' ' . $room->dormitoryName()), ENT_QUOTES, 'UTF-8') ?></span>
                                            <span class="admin-room-chip"><?= htmlspecialchars($rCategoryLabel, ENT_QUOTES, 'UTF-8') ?></span>
                                            <span class="admin-room-chip admin-room-chip--mono"><?= htmlspecialchars($room->code(), ENT_QUOTES, 'UTF-8') ?></span>
                                        </div>
                                        <h3 id="room-title-<?= $rId ?>" class="admin-room-title"><?= htmlspecialchars($rName, ENT_QUOTES, 'UTF-8') ?></h3>
                                        <p class="admin-room-location">
                                            <?= htmlspecialchars(
                                                $rLocation !== '' ? $rLocation : $t('admin.rooms.location_empty'),
                                                ENT_QUOTES,
                                                'UTF-8',
                                            ) ?>
                                        </p>
                                    </div>

                                    <div class="admin-room-status-actions">
                                        <?php if (!$isRoomActive): ?>
                                            <span class="admin-status-pill admin-status-pill--inactive">
                                                <span class="admin-status-dot" aria-hidden="true"></span>
                                                <span><?= htmlspecialchars($t('admin.rooms.status_inactive'), ENT_QUOTES, 'UTF-8') ?></span>
                                            </span>
                                        <?php else: ?>
                                            <span class="admin-status-pill <?= $isMaintenance ? 'admin-status-pill--maintenance' : 'admin-status-pill--active' ?>">
                                                <span class="admin-status-dot" aria-hidden="true"></span>
                                                <span><?= htmlspecialchars(
                                                    $isMaintenance
                                                        ? $t('admin.rooms.status_maintenance')
                                                        : $t('admin.rooms.status_available'),
                                                    ENT_QUOTES,
                                                    'UTF-8',
                                                ) ?></span>
                                            </span>

                                            <form method="post" action="/admin/rooms/<?= $rId ?>/availability" class="admin-inline-form">
                                                <input type="hidden" name="csrf_token" value="<?= $escapedCsrf ?>" />
                                                <input type="hidden" name="availability_status" value="<?= htmlspecialchars($nextStatus, ENT_QUOTES, 'UTF-8') ?>" />
                                                <?php $renderFilterHiddenFields(); ?>
                                                <button
                                                    type="submit"
                                                    class="admin-action-btn <?= $isMaintenance ? 'admin-action-btn--unblock' : 'admin-action-btn--maintenance' ?>"
                                                >
                                                    <span class="ikona-mask <?= $isMaintenance ? 'ikona-check' : 'ikona-broom' ?>" aria-hidden="true"></span>
                                                    <span><?= htmlspecialchars(
                                                        $isMaintenance
                                                            ? $t('admin.rooms.toggle_to_available')
                                                            : $t('admin.rooms.toggle_to_maintenance'),
                                                        ENT_QUOTES,
                                                        'UTF-8',
                                                    ) ?><span class="sr-only"> (<?= htmlspecialchars($rName, ENT_QUOTES, 'UTF-8') ?>)</span></span>
                                                </button>
                                            </form>
                                        <?php endif; ?>

                                        <form
                                            method="post"
                                            action="/admin/rooms/<?= $rId ?>/status"
                                            class="admin-inline-form"
                                            data-room-status-form="<?= $rId ?>"
                                            data-desired-active="<?= $isRoomActive ? '0' : '1' ?>"
                                            data-room-name="<?= htmlspecialchars($rName, ENT_QUOTES, 'UTF-8') ?>"
                                            data-upcoming-count="<?= $upcomingCount ?>"
                                        >
                                            <input type="hidden" name="csrf_token" value="<?= $escapedCsrf ?>" />
                                            <input type="hidden" name="is_active" value="<?= $isRoomActive ? '0' : '1' ?>" />
                                            <input type="hidden" name="confirm_cancel_bookings" value="0" />
                                            <?php $renderFilterHiddenFields(); ?>
                                            <button
                                                type="submit"
                                                class="admin-action-btn <?= $isRoomActive ? 'admin-action-btn--delete' : 'admin-action-btn--unblock' ?>"
                                            >
                                                <span class="ikona-mask <?= $isRoomActive ? 'ikona-trash' : 'ikona-check' ?>" aria-hidden="true"></span>
                                                <span><?= htmlspecialchars(
                                                    $isRoomActive
                                                        ? $t('admin.rooms.action_deactivate')
                                                        : $t('admin.rooms.action_reactivate'),
                                                    ENT_QUOTES,
                                                    'UTF-8',
                                                ) ?><span class="sr-only"> (<?= htmlspecialchars($rName, ENT_QUOTES, 'UTF-8') ?>)</span></span>
                                            </button>
                                        </form>
                                    </div>
                                </div>

                                <?php if ($hasDeactivateErr): ?>
                                    <div class="admin-room-confirm-warning" role="alert">
                                        <p class="admin-room-confirm-warning-text">
                                            <?= htmlspecialchars((string) $deactivationConfirmErr['message'], ENT_QUOTES, 'UTF-8') ?>
                                        </p>
                                        <form method="post" action="/admin/rooms/<?= $rId ?>/status" class="admin-inline-form">
                                            <input type="hidden" name="csrf_token" value="<?= $escapedCsrf ?>" />
                                            <input type="hidden" name="is_active" value="0" />
                                            <input type="hidden" name="confirm_cancel_bookings" value="1" />
                                            <?php $renderFilterHiddenFields(); ?>
                                            <button type="submit" class="admin-btn-danger admin-btn-compact">
                                                <?= htmlspecialchars(
                                                    $t('admin.rooms.confirm_deactivate_cancel_btn', [
                                                        'count' => (int) ($deactivationConfirmErr['count'] ?? 0),
                                                    ]),
                                                    ENT_QUOTES,
                                                    'UTF-8',
                                                ) ?>
                                            </button>
                                        </form>
                                    </div>
                                <?php endif; ?>

                                <?php if (!$isRoomActive): ?>
                                    <p class="admin-room-inactive-notice" role="status">
                                        <?= htmlspecialchars($t('admin.rooms.inactive_notice'), ENT_QUOTES, 'UTF-8') ?>
                                    </p>
                                <?php endif; ?>

                                <p class="admin-room-description">
                                    <?= htmlspecialchars(
                                        $rDesc !== '' ? $rDesc : $t('admin.rooms.description_empty'),
                                        ENT_QUOTES,
                                        'UTF-8',
                                    ) ?>
                                </p>

                                <div class="admin-room-specs">
                                    <span class="admin-room-spec"><?= htmlspecialchars($t('admin.rooms.room_number_badge', ['number' => $room->roomNumber()]), ENT_QUOTES, 'UTF-8') ?></span>
                                    <span class="admin-room-spec"><?= htmlspecialchars($t('admin.rooms.capacity_badge', ['max' => $rCapacity]), ENT_QUOTES, 'UTF-8') ?></span>
                                    <span class="admin-room-spec"><?= htmlspecialchars($t('admin.rooms.slot_badge', ['minutes' => $rSlotMinutes]), ENT_QUOTES, 'UTF-8') ?></span>
                                    <?php if ($isRoomActive && $upcomingCount > 0): ?>
                                        <span class="admin-room-spec admin-room-spec--warning">
                                            <?= htmlspecialchars($t('admin.rooms.upcoming_bookings_badge', ['count' => $upcomingCount]), ENT_QUOTES, 'UTF-8') ?>
                                        </span>
                                    <?php endif; ?>
                                </div>

                                <?php if ($isRoomActive): ?>
                                <details class="admin-room-edit-drawer"<?= $hasMetaErr ? ' open' : '' ?>>
                                    <summary class="admin-room-edit-summary">
                                        <span><?= htmlspecialchars($t('admin.rooms.edit_toggle'), ENT_QUOTES, 'UTF-8') ?></span>
                                        <span class="ikona-mask ikona-dropdown admin-drawer-chevron" aria-hidden="true"></span>
                                    </summary>

                                    <form method="post" action="/admin/rooms/<?= $rId ?>/metadata" class="admin-room-edit-form" novalidate>
                                        <input type="hidden" name="csrf_token" value="<?= $escapedCsrf ?>" />
                                        <?php $renderFilterHiddenFields(); ?>

                                        <?php if ($hasMetaErr): ?>
                                            <div class="admin-dialog-error" role="alert">
                                                <?= htmlspecialchars((string) $metadataErr['message'], ENT_QUOTES, 'UTF-8') ?>
                                            </div>
                                        <?php endif; ?>

                                        <div class="admin-form-grid">
                                            <div class="admin-filter-group">
                                                <label for="room-name-<?= $rId ?>" class="admin-filter-label"><?= htmlspecialchars($t('admin.rooms.field_name'), ENT_QUOTES, 'UTF-8') ?></label>
                                                <input
                                                    type="text"
                                                    id="room-name-<?= $rId ?>"
                                                    name="name"
                                                    class="admin-input admin-input--padded"
                                                    minlength="2"
                                                    maxlength="120"
                                                    required
                                                    value="<?= htmlspecialchars($formName, ENT_QUOTES, 'UTF-8') ?>"
                                                    <?= isset($metaErrFields['name']) ? 'aria-invalid="true" aria-describedby="room-name-err-' . $rId . '"' : '' ?>
                                                />
                                                <?php if (isset($metaErrFields['name'])): ?>
                                                    <p id="room-name-err-<?= $rId ?>" class="admin-field-error" role="alert">
                                                        <?= htmlspecialchars($metaErrFields['name'], ENT_QUOTES, 'UTF-8') ?>
                                                    </p>
                                                <?php endif; ?>
                                            </div>

                                            <div class="admin-filter-group">
                                                <label for="room-location-<?= $rId ?>" class="admin-filter-label"><?= htmlspecialchars($t('admin.rooms.field_location'), ENT_QUOTES, 'UTF-8') ?></label>
                                                <input
                                                    type="text"
                                                    id="room-location-<?= $rId ?>"
                                                    name="location"
                                                    class="admin-input admin-input--padded"
                                                    maxlength="120"
                                                    value="<?= htmlspecialchars($formLocation, ENT_QUOTES, 'UTF-8') ?>"
                                                    <?= isset($metaErrFields['location']) ? 'aria-invalid="true" aria-describedby="room-location-err-' . $rId . '"' : '' ?>
                                                />
                                                <?php if (isset($metaErrFields['location'])): ?>
                                                    <p id="room-location-err-<?= $rId ?>" class="admin-field-error" role="alert">
                                                        <?= htmlspecialchars($metaErrFields['location'], ENT_QUOTES, 'UTF-8') ?>
                                                    </p>
                                                <?php endif; ?>
                                            </div>

                                            <div class="admin-filter-group">
                                                <label for="room-capacity-<?= $rId ?>" class="admin-filter-label"><?= htmlspecialchars($t('admin.rooms.field_capacity'), ENT_QUOTES, 'UTF-8') ?></label>
                                                <input
                                                    type="number"
                                                    id="room-capacity-<?= $rId ?>"
                                                    name="capacity"
                                                    class="admin-input admin-input--padded"
                                                    min="1"
                                                    max="500"
                                                    required
                                                    value="<?= htmlspecialchars($formCapacity, ENT_QUOTES, 'UTF-8') ?>"
                                                    <?= isset($metaErrFields['capacity']) ? 'aria-invalid="true" aria-describedby="room-capacity-err-' . $rId . '"' : '' ?>
                                                />
                                                <?php if (isset($metaErrFields['capacity'])): ?>
                                                    <p id="room-capacity-err-<?= $rId ?>" class="admin-field-error" role="alert">
                                                        <?= htmlspecialchars($metaErrFields['capacity'], ENT_QUOTES, 'UTF-8') ?>
                                                    </p>
                                                <?php endif; ?>
                                            </div>

                                            <div class="admin-filter-group">
                                                <label for="room-slot-<?= $rId ?>" class="admin-filter-label"><?= htmlspecialchars($t('admin.rooms.field_slot_minutes'), ENT_QUOTES, 'UTF-8') ?></label>
                                                <div class="admin-select-wrap">
                                                    <select
                                                        id="room-slot-<?= $rId ?>"
                                                        name="slot_minutes"
                                                        class="admin-select"
                                                        <?= isset($metaErrFields['slot_minutes']) ? 'aria-invalid="true" aria-describedby="room-slot-err-' . $rId . '"' : '' ?>
                                                    >
                                                        <?php foreach (CommonRoom::VALID_SLOT_MINUTES as $minutesOpt): ?>
                                                            <option value="<?= $minutesOpt ?>"<?= (string) $minutesOpt === $formSlotMinutes ? ' selected' : '' ?>>
                                                                <?= htmlspecialchars($t('admin.rooms.slot_minutes_option', ['minutes' => $minutesOpt]), ENT_QUOTES, 'UTF-8') ?>
                                                            </option>
                                                        <?php endforeach; ?>
                                                    </select>
                                                    <span class="ikona-mask ikona-dropdown admin-select-chevron" aria-hidden="true"></span>
                                                </div>
                                                <?php if (isset($metaErrFields['slot_minutes'])): ?>
                                                    <p id="room-slot-err-<?= $rId ?>" class="admin-field-error" role="alert">
                                                        <?= htmlspecialchars($metaErrFields['slot_minutes'], ENT_QUOTES, 'UTF-8') ?>
                                                    </p>
                                                <?php endif; ?>
                                            </div>

                                            <div class="admin-filter-group admin-form-grid-full">
                                                <label for="room-desc-<?= $rId ?>" class="admin-filter-label"><?= htmlspecialchars($t('admin.rooms.field_description'), ENT_QUOTES, 'UTF-8') ?></label>
                                                <textarea
                                                    id="room-desc-<?= $rId ?>"
                                                    name="description"
                                                    class="admin-textarea"
                                                    rows="3"
                                                    maxlength="1000"
                                                    <?= isset($metaErrFields['description']) ? 'aria-invalid="true" aria-describedby="room-desc-err-' . $rId . '"' : '' ?>
                                                ><?= htmlspecialchars($formDesc, ENT_QUOTES, 'UTF-8') ?></textarea>
                                                <?php if (isset($metaErrFields['description'])): ?>
                                                    <p id="room-desc-err-<?= $rId ?>" class="admin-field-error" role="alert">
                                                        <?= htmlspecialchars($metaErrFields['description'], ENT_QUOTES, 'UTF-8') ?>
                                                    </p>
                                                <?php endif; ?>
                                            </div>
                                        </div>

                                        <div class="admin-form-submit-row">
                                            <button type="submit" class="ui-btn ui-btn--primary admin-btn-compact">
                                                <?= htmlspecialchars($t('admin.rooms.edit_submit'), ENT_QUOTES, 'UTF-8') ?><span class="sr-only"> (<?= htmlspecialchars($rName, ENT_QUOTES, 'UTF-8') ?>)</span>
                                            </button>
                                        </div>
                                    </form>
                                </details>
                                <?php endif; ?>
                            </div>
                        </article>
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

        <!-- Section 2: Booking Rules (room_booking_rules) -->
        <section id="booking-rules" class="admin-card" aria-labelledby="admin-rules-heading">
            <div class="admin-card-header">
                <div class="admin-list-heading-row">
                    <h2 id="admin-rules-heading" class="admin-list-heading">
                        <?= htmlspecialchars($t('admin.rooms.rules_heading'), ENT_QUOTES, 'UTF-8') ?>
                    </h2>
                    <span class="admin-count-badge">
                        <span aria-hidden="true"><?= count($rulesItems) ?></span>
                        <span class="sr-only"><?= htmlspecialchars($t('admin.rooms.rules_count_aria', ['count' => count($rulesItems)]), ENT_QUOTES, 'UTF-8') ?></span>
                    </span>
                </div>
                <p class="admin-section-subtitle"><?= htmlspecialchars($t('admin.rooms.rules_subtitle'), ENT_QUOTES, 'UTF-8') ?></p>

                <!-- Add / Edit Booking Rule Form -->
                <div id="booking-rule-form-section" class="admin-rule-form-panel">
                    <div class="admin-rule-form-header">
                        <h3 id="admin-rule-form-title" class="admin-rule-form-title">
                            <?= htmlspecialchars(
                                $isEditingRule
                                    ? $t('admin.rooms.rule_form_edit_title', ['id' => $ruleFormValues['rule_id']])
                                    : $t('admin.rooms.rule_form_add_title'),
                                ENT_QUOTES,
                                'UTF-8',
                            ) ?>
                        </h3>
                        <a
                            id="admin-rule-cancel-edit"
                            href="<?= htmlspecialchars($buildPageUrl($activePage) . '#booking-rules', ENT_QUOTES, 'UTF-8') ?>"
                            class="ui-btn ui-btn--secondary admin-btn-compact"
                            <?= $isEditingRule ? '' : 'hidden' ?>
                        >
                            <?= htmlspecialchars($t('admin.rooms.rule_cancel_edit'), ENT_QUOTES, 'UTF-8') ?>
                        </a>
                    </div>

                    <?php if ($ruleErr !== null): ?>
                        <div id="admin-rule-form-error" class="admin-dialog-error" role="alert">
                            <?= htmlspecialchars((string) $ruleErr['message'], ENT_QUOTES, 'UTF-8') ?>
                        </div>
                    <?php endif; ?>

                    <form id="admin-rule-form" method="post" action="/admin/rooms/rules" class="admin-rule-form" novalidate>
                        <input type="hidden" name="csrf_token" value="<?= $escapedCsrf ?>" />
                        <input type="hidden" id="rule-id-input" name="rule_id" value="<?= htmlspecialchars($ruleFormValues['rule_id'], ENT_QUOTES, 'UTF-8') ?>" />
                        <?php $renderFilterHiddenFields(); ?>

                        <div class="admin-form-grid">
                            <div class="admin-filter-group">
                                <label for="rule-target-type" class="admin-filter-label"><?= htmlspecialchars($t('admin.rooms.rule_field_target_type'), ENT_QUOTES, 'UTF-8') ?></label>
                                <div class="admin-select-wrap">
                                    <select id="rule-target-type" name="target_type" class="admin-select">
                                        <option value="<?= RoomBookingRule::TARGET_TYPE_CATEGORY ?>"<?= $ruleFormValues['target_type'] === RoomBookingRule::TARGET_TYPE_CATEGORY ? ' selected' : '' ?>>
                                            <?= htmlspecialchars($t('admin.rooms.rule_target_category'), ENT_QUOTES, 'UTF-8') ?>
                                        </option>
                                        <option value="<?= RoomBookingRule::TARGET_TYPE_ROOM ?>"<?= $ruleFormValues['target_type'] === RoomBookingRule::TARGET_TYPE_ROOM ? ' selected' : '' ?>>
                                            <?= htmlspecialchars($t('admin.rooms.rule_target_room'), ENT_QUOTES, 'UTF-8') ?>
                                        </option>
                                    </select>
                                    <span class="ikona-mask ikona-dropdown admin-select-chevron" aria-hidden="true"></span>
                                </div>
                            </div>

                            <?php $isRoomTarget = $ruleFormValues['target_type'] === RoomBookingRule::TARGET_TYPE_ROOM; ?>
                            <div class="admin-filter-group" id="rule-dormitory-group"<?= $isRoomTarget ? ' hidden' : '' ?>>
                                <label for="rule-dormitory" class="admin-filter-label"><?= htmlspecialchars($t('admin.rooms.rule_field_dormitory'), ENT_QUOTES, 'UTF-8') ?></label>
                                <div class="admin-select-wrap">
                                    <?php if (!$globalAdmin): ?>
                                        <input type="hidden" name="dormitory_id" value="<?= (int) $ownDormId ?>" />
                                    <?php endif; ?>
                                    <select
                                        id="rule-dormitory"
                                        <?= $globalAdmin ? 'name="dormitory_id"' : '' ?>
                                        class="admin-select"
                                        <?= (!$globalAdmin || $isRoomTarget) ? 'disabled' : '' ?><?= !$globalAdmin ? ' aria-disabled="true"' : '' ?>
                                    >
                                        <?php if ($globalAdmin): ?>
                                            <option value="all"<?= strtolower($ruleFormValues['dormitory_id']) === 'all' ? ' selected' : '' ?>>
                                                <?= htmlspecialchars($t('admin.rooms.rule_dorm_all'), ENT_QUOTES, 'UTF-8') ?>
                                            </option>
                                        <?php endif; ?>
                                        <?php foreach ($dormitoriesList as $dorm): ?>
                                            <?php
                                            $dIdStr = (string) ($dorm['id'] ?? '');
                                            $dLabel = trim(((string) ($dorm['code'] ?? '')) . ' ' . ((string) ($dorm['name'] ?? '')));
                                            $isSelected = $ruleFormValues['dormitory_id'] === $dIdStr || !$globalAdmin;
                                            ?>
                                            <option value="<?= htmlspecialchars($dIdStr, ENT_QUOTES, 'UTF-8') ?>"<?= $isSelected ? ' selected' : '' ?>>
                                                <?= htmlspecialchars($dLabel, ENT_QUOTES, 'UTF-8') ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <span class="ikona-mask ikona-dropdown admin-select-chevron" aria-hidden="true"></span>
                                </div>
                            </div>

                            <div class="admin-filter-group" id="rule-category-group"<?= $isRoomTarget ? ' hidden' : '' ?>>
                                <label for="rule-category" class="admin-filter-label"><?= htmlspecialchars($t('admin.rooms.rule_field_category'), ENT_QUOTES, 'UTF-8') ?></label>
                                <div class="admin-select-wrap">
                                    <select
                                        id="rule-category"
                                        name="category"
                                        class="admin-select"
                                        <?= $isRoomTarget ? 'disabled' : '' ?>
                                        <?= isset($ruleFieldErrors['category']) ? 'aria-invalid="true" aria-describedby="rule-category-err"' : '' ?>
                                    >
                                        <?php foreach ($categoryLabels as $catVal => $catLabel): ?>
                                            <option value="<?= htmlspecialchars($catVal, ENT_QUOTES, 'UTF-8') ?>"<?= $ruleFormValues['category'] === $catVal ? ' selected' : '' ?>>
                                                <?= htmlspecialchars($catLabel, ENT_QUOTES, 'UTF-8') ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <span class="ikona-mask ikona-dropdown admin-select-chevron" aria-hidden="true"></span>
                                </div>
                                <?php if (isset($ruleFieldErrors['category'])): ?>
                                    <p id="rule-category-err" class="admin-field-error" role="alert">
                                        <?= htmlspecialchars($ruleFieldErrors['category'], ENT_QUOTES, 'UTF-8') ?>
                                    </p>
                                <?php endif; ?>
                            </div>

                            <div class="admin-filter-group" id="rule-room-group"<?= !$isRoomTarget ? ' hidden' : '' ?>>
                                <label for="rule-room-id" class="admin-filter-label"><?= htmlspecialchars($t('admin.rooms.rule_field_room'), ENT_QUOTES, 'UTF-8') ?></label>
                                <div class="admin-select-wrap">
                                    <select
                                        id="rule-room-id"
                                        name="room_id"
                                        class="admin-select"
                                        <?= !$isRoomTarget ? 'disabled' : '' ?>
                                        <?= isset($ruleFieldErrors['room_id']) ? 'aria-invalid="true" aria-describedby="rule-room-err"' : '' ?>
                                    >
                                        <option value=""><?= htmlspecialchars($t('admin.rooms.rule_field_room'), ENT_QUOTES, 'UTF-8') ?>...</option>
                                        <?php foreach ($manageableRoomsList as $mRoom): ?>
                                            <?php
                                            /** @var CommonRoom $mRoom */
                                            $mRoomIdStr = (string) $mRoom->id();
                                            $mRoomLabel = sprintf(
                                                '%s • %s (%s)',
                                                $mRoom->dormitoryCode(),
                                                $mRoom->name(),
                                                $mRoom->roomNumber(),
                                            );
                                            ?>
                                            <option value="<?= htmlspecialchars($mRoomIdStr, ENT_QUOTES, 'UTF-8') ?>"<?= $ruleFormValues['room_id'] === $mRoomIdStr ? ' selected' : '' ?>>
                                                <?= htmlspecialchars($mRoomLabel, ENT_QUOTES, 'UTF-8') ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <span class="ikona-mask ikona-dropdown admin-select-chevron" aria-hidden="true"></span>
                                </div>
                                <?php if (isset($ruleFieldErrors['room_id'])): ?>
                                    <p id="rule-room-err" class="admin-field-error" role="alert">
                                        <?= htmlspecialchars($ruleFieldErrors['room_id'], ENT_QUOTES, 'UTF-8') ?>
                                    </p>
                                <?php endif; ?>
                            </div>

                            <div class="admin-filter-group">
                                <label for="rule-key-select" class="admin-filter-label"><?= htmlspecialchars($t('admin.rooms.rule_field_key'), ENT_QUOTES, 'UTF-8') ?></label>
                                <div class="admin-select-wrap">
                                    <select
                                        id="rule-key-select"
                                        name="rule_key"
                                        class="admin-select"
                                        <?= isset($ruleFieldErrors['rule_key']) ? 'aria-invalid="true" aria-describedby="rule-key-err"' : '' ?>
                                    >
                                        <?php foreach ($ruleKeyLabels as $rKey => $rLabel): ?>
                                            <option value="<?= htmlspecialchars($rKey, ENT_QUOTES, 'UTF-8') ?>"<?= $ruleFormValues['rule_key'] === $rKey ? ' selected' : '' ?>>
                                                <?= htmlspecialchars($rLabel, ENT_QUOTES, 'UTF-8') ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <span class="ikona-mask ikona-dropdown admin-select-chevron" aria-hidden="true"></span>
                                </div>
                                <?php if (isset($ruleFieldErrors['rule_key'])): ?>
                                    <p id="rule-key-err" class="admin-field-error" role="alert">
                                        <?= htmlspecialchars($ruleFieldErrors['rule_key'], ENT_QUOTES, 'UTF-8') ?>
                                    </p>
                                <?php endif; ?>
                            </div>

                            <div class="admin-filter-group">
                                <label for="rule-value-input" class="admin-filter-label"><?= htmlspecialchars($t('admin.rooms.rule_field_value'), ENT_QUOTES, 'UTF-8') ?></label>
                                <input
                                    type="text"
                                    id="rule-value-input"
                                    name="rule_value"
                                    class="admin-input admin-input--padded"
                                    maxlength="64"
                                    required
                                    value="<?= htmlspecialchars($ruleFormValues['rule_value'], ENT_QUOTES, 'UTF-8') ?>"
                                    aria-describedby="rule-value-hint<?= isset($ruleFieldErrors['rule_value']) ? ' rule-value-err' : '' ?>"
                                    <?= isset($ruleFieldErrors['rule_value']) ? 'aria-invalid="true"' : '' ?>
                                />
                                <div id="rule-bool-helpers" class="admin-bool-helpers" hidden>
                                    <button type="button" class="admin-bool-btn" data-bool-value="true" aria-pressed="false">
                                        <?= htmlspecialchars($t('admin.rooms.rule_bool_true'), ENT_QUOTES, 'UTF-8') ?>
                                    </button>
                                    <button type="button" class="admin-bool-btn" data-bool-value="false" aria-pressed="false">
                                        <?= htmlspecialchars($t('admin.rooms.rule_bool_false'), ENT_QUOTES, 'UTF-8') ?>
                                    </button>
                                </div>
                                <p id="rule-value-hint" class="admin-dialog-hint">
                                    <?= htmlspecialchars($ruleHints[$ruleFormValues['rule_key']] ?? '', ENT_QUOTES, 'UTF-8') ?>
                                </p>
                                <?php if (isset($ruleFieldErrors['rule_value'])): ?>
                                    <p id="rule-value-err" class="admin-field-error" role="alert">
                                        <?= htmlspecialchars($ruleFieldErrors['rule_value'], ENT_QUOTES, 'UTF-8') ?>
                                    </p>
                                <?php endif; ?>
                            </div>

                            <div class="admin-filter-group admin-form-grid-full">
                                <label for="rule-description-input" class="admin-filter-label"><?= htmlspecialchars($t('admin.rooms.rule_field_description'), ENT_QUOTES, 'UTF-8') ?></label>
                                <input
                                    type="text"
                                    id="rule-description-input"
                                    name="description"
                                    class="admin-input admin-input--padded"
                                    maxlength="255"
                                    value="<?= htmlspecialchars($ruleFormValues['description'], ENT_QUOTES, 'UTF-8') ?>"
                                    placeholder="<?= htmlspecialchars($t('admin.rooms.rule_description_placeholder'), ENT_QUOTES, 'UTF-8') ?>"
                                    <?= isset($ruleFieldErrors['description']) ? 'aria-invalid="true" aria-describedby="rule-desc-err"' : '' ?>
                                />
                                <?php if (isset($ruleFieldErrors['description'])): ?>
                                    <p id="rule-desc-err" class="admin-field-error" role="alert">
                                        <?= htmlspecialchars($ruleFieldErrors['description'], ENT_QUOTES, 'UTF-8') ?>
                                    </p>
                                <?php endif; ?>
                            </div>
                        </div>

                        <div class="admin-rule-form-footer">
                            <label for="rule-is-active" class="admin-checkbox-label">
                                <input
                                    type="checkbox"
                                    id="rule-is-active"
                                    name="is_active"
                                    value="1"
                                    class="admin-checkbox"
                                    <?= $ruleFormValues['is_active'] ? 'checked' : '' ?>
                                />
                                <span><?= htmlspecialchars($t('admin.rooms.rule_field_active'), ENT_QUOTES, 'UTF-8') ?></span>
                            </label>

                            <button type="submit" id="admin-rule-submit-btn" class="ui-btn ui-btn--primary admin-btn-compact">
                                <?= htmlspecialchars(
                                    $isEditingRule
                                        ? $t('admin.rooms.rule_submit_save')
                                        : $t('admin.rooms.rule_submit_add'),
                                    ENT_QUOTES,
                                    'UTF-8',
                                ) ?>
                            </button>
                        </div>
                    </form>
                </div>
            </div>

            <div class="admin-separator" aria-hidden="true"></div>

            <?php if ($rulesItems === []): ?>
                <div class="ui-state ui-state--empty admin-state-pad" role="status" aria-live="polite">
                    <span class="ui-state-icon" aria-hidden="true">
                        <span class="ikona-mask ikona-info"></span>
                    </span>
                    <h3 class="ui-state-title"><?= htmlspecialchars($t('admin.rooms.rules_empty_title'), ENT_QUOTES, 'UTF-8') ?></h3>
                    <p class="ui-state-message"><?= htmlspecialchars($t('admin.rooms.rules_empty_message'), ENT_QUOTES, 'UTF-8') ?></p>
                </div>
            <?php else: ?>
                <div class="admin-table-wrap">
                    <table class="admin-users-table admin-rules-table">
                        <caption class="sr-only"><?= htmlspecialchars($t('admin.rooms.rules_heading'), ENT_QUOTES, 'UTF-8') ?></caption>
                        <thead>
                            <tr>
                                <th scope="col" class="admin-col-rule-scope"><?= htmlspecialchars($t('admin.rooms.rules_col_scope'), ENT_QUOTES, 'UTF-8') ?></th>
                                <th scope="col" class="admin-col-rule-name"><?= htmlspecialchars($t('admin.rooms.rules_col_rule'), ENT_QUOTES, 'UTF-8') ?></th>
                                <th scope="col" class="admin-col-rule-value"><?= htmlspecialchars($t('admin.rooms.rules_col_value'), ENT_QUOTES, 'UTF-8') ?></th>
                                <th scope="col" class="admin-col-rule-status"><?= htmlspecialchars($t('admin.rooms.rules_col_status'), ENT_QUOTES, 'UTF-8') ?></th>
                                <th scope="col" class="admin-col-rule-actions"><?= htmlspecialchars($t('admin.rooms.rules_col_actions'), ENT_QUOTES, 'UTF-8') ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($rulesItems as $entry): ?>
                                <?php
                                /** @var RoomBookingRule $rule */
                                $rule = $entry['rule'];
                                $canManage = !empty($entry['can_manage']);
                                $ruleId = $rule->id();
                                $ruleKeyLabel = $ruleKeyLabels[$rule->ruleKey()] ?? $rule->ruleKey();

                                if ($rule->roomId() !== null) {
                                    $scopeDorm = trim(((string) $rule->dormitoryCode()) . ' ' . ((string) $rule->dormitoryName()));
                                    $scopeLabel = $t('admin.rooms.rule_scope_room', [
                                        'room' => (string) ($rule->roomName() ?? ''),
                                        'number' => (string) ($rule->roomNumber() ?? ''),
                                    ]);
                                } else {
                                    $scopeDorm = $rule->dormitoryId() !== null
                                        ? trim(((string) $rule->dormitoryCode()) . ' ' . ((string) $rule->dormitoryName()))
                                        : $t('admin.rooms.rule_scope_campus');
                                    $catKey = (string) ($rule->category() ?? 'other');
                                    $scopeLabel = $t('admin.rooms.rule_scope_category', [
                                        'category' => $categoryLabels[$catKey] ?? $catKey,
                                    ]);
                                }

                                $ruleJson = json_encode([
                                    'id' => $ruleId,
                                    'target_type' => $rule->targetType(),
                                    'dormitory_id' => $rule->dormitoryId() !== null ? (string) $rule->dormitoryId() : 'all',
                                    'category' => (string) ($rule->category() ?? 'laundry'),
                                    'room_id' => $rule->roomId() !== null ? (string) $rule->roomId() : '',
                                    'rule_key' => $rule->ruleKey(),
                                    'rule_value' => $rule->ruleValue(),
                                    'description' => $rule->description(),
                                    'is_active' => $rule->isActive(),
                                ], $jsonFlags);
                                ?>
                                <tr class="admin-user-row admin-rule-row">
                                    <td class="admin-cell admin-rule-cell--scope">
                                        <div class="admin-user-text">
                                            <span class="admin-user-name"><?= htmlspecialchars($scopeDorm, ENT_QUOTES, 'UTF-8') ?></span>
                                            <span class="admin-user-email"><?= htmlspecialchars($scopeLabel, ENT_QUOTES, 'UTF-8') ?></span>
                                        </div>
                                    </td>
                                    <td class="admin-cell admin-rule-cell--name">
                                        <div class="admin-user-text">
                                            <span class="admin-user-name"><?= htmlspecialchars($ruleKeyLabel, ENT_QUOTES, 'UTF-8') ?></span>
                                            <?php if ($rule->description() !== ''): ?>
                                                <span class="admin-rule-desc"><?= htmlspecialchars($rule->description(), ENT_QUOTES, 'UTF-8') ?></span>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                    <td class="admin-cell admin-rule-cell--value">
                                        <span class="admin-identifier-code"><?= htmlspecialchars($formatRuleValueDisplay($rule), ENT_QUOTES, 'UTF-8') ?></span>
                                    </td>
                                    <td class="admin-cell admin-rule-cell--status">
                                        <span class="admin-status-pill <?= $rule->isActive() ? 'admin-status-pill--active' : 'admin-status-pill--inactive' ?>">
                                            <span class="admin-status-dot" aria-hidden="true"></span>
                                            <span><?= htmlspecialchars(
                                                $rule->isActive()
                                                    ? $t('admin.rooms.rule_status_active')
                                                    : $t('admin.rooms.rule_status_inactive'),
                                                ENT_QUOTES,
                                                'UTF-8',
                                            ) ?></span>
                                        </span>
                                    </td>
                                    <td class="admin-cell admin-rule-cell--actions">
                                        <div class="admin-row-actions">
                                            <?php if (!$canManage): ?>
                                                <span class="admin-self-badge"><?= htmlspecialchars($t('admin.rooms.rule_readonly_badge'), ENT_QUOTES, 'UTF-8') ?></span>
                                            <?php else: ?>
                                                <?php $ruleAriaContext = $ruleKeyLabel . ' — ' . $scopeDorm . ', ' . $scopeLabel; ?>
                                                <a
                                                    href="<?= htmlspecialchars($buildEditRuleUrl($ruleId), ENT_QUOTES, 'UTF-8') ?>"
                                                    class="admin-action-btn admin-action-btn--block"
                                                    data-action="edit-rule"
                                                    data-rule="<?= htmlspecialchars((string) $ruleJson, ENT_QUOTES, 'UTF-8') ?>"
                                                >
                                                    <span><?= htmlspecialchars($t('admin.rooms.rule_action_edit'), ENT_QUOTES, 'UTF-8') ?><span class="sr-only"> (<?= htmlspecialchars($ruleAriaContext, ENT_QUOTES, 'UTF-8') ?>)</span></span>
                                                </a>

                                                <form method="post" action="/admin/rooms/rules/<?= $ruleId ?>/toggle" class="admin-inline-form">
                                                    <input type="hidden" name="csrf_token" value="<?= $escapedCsrf ?>" />
                                                    <input type="hidden" name="desired_active" value="<?= $rule->isActive() ? '0' : '1' ?>" />
                                                    <?php $renderFilterHiddenFields(); ?>
                                                    <button
                                                        type="submit"
                                                        class="admin-action-btn <?= $rule->isActive() ? 'admin-action-btn--maintenance' : 'admin-action-btn--unblock' ?>"
                                                    >
                                                        <span><?= htmlspecialchars(
                                                            $rule->isActive()
                                                                ? $t('admin.rooms.rule_action_disable')
                                                                : $t('admin.rooms.rule_action_enable'),
                                                            ENT_QUOTES,
                                                            'UTF-8',
                                                        ) ?><span class="sr-only"> (<?= htmlspecialchars($ruleAriaContext, ENT_QUOTES, 'UTF-8') ?>)</span></span>
                                                    </button>
                                                </form>

                                                <form
                                                    method="post"
                                                    action="/admin/rooms/rules/<?= $ruleId ?>/delete"
                                                    class="admin-inline-form"
                                                    data-rule-delete-form="1"
                                                    data-rule-label="<?= htmlspecialchars($ruleKeyLabel, ENT_QUOTES, 'UTF-8') ?>"
                                                    data-rule-scope="<?= htmlspecialchars($scopeDorm . ' — ' . $scopeLabel, ENT_QUOTES, 'UTF-8') ?>"
                                                >
                                                    <input type="hidden" name="csrf_token" value="<?= $escapedCsrf ?>" />
                                                    <?php $renderFilterHiddenFields(); ?>
                                                    <button type="submit" class="admin-action-btn admin-action-btn--delete">
                                                        <span class="ikona-mask ikona-trash" aria-hidden="true"></span>
                                                        <span><?= htmlspecialchars($t('admin.rooms.rule_action_delete'), ENT_QUOTES, 'UTF-8') ?><span class="sr-only"> (<?= htmlspecialchars($ruleAriaContext, ENT_QUOTES, 'UTF-8') ?>)</span></span>
                                                    </button>
                                                </form>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>

            <div class="admin-separator" aria-hidden="true"></div>

            <div class="admin-footnote">
                <span class="ikona-mask ikona-info admin-footnote-icon" aria-hidden="true"></span>
                <p class="admin-footnote-text">
                    <?= htmlspecialchars(
                        $globalAdmin ? $t('admin.rooms.footnote_admin') : $t('admin.rooms.footnote_dorm'),
                        ENT_QUOTES,
                        'UTF-8',
                    ) ?>
                </p>
            </div>
        </section>
    </div>

    <!-- Accessible Deactivate Room Confirmation Dialog -->
    <dialog
        id="admin-room-status-dialog"
        class="admin-dialog admin-dialog--danger"
        aria-labelledby="admin-room-status-dialog-title"
        aria-describedby="admin-room-status-dialog-message"
    >
        <div class="admin-dialog-accent admin-dialog-accent--danger" aria-hidden="true"></div>
        <div class="admin-dialog-body">
            <div class="admin-dialog-header">
                <span class="admin-dialog-icon admin-dialog-icon--danger" aria-hidden="true">
                    <span class="ikona-mask ikona-trash"></span>
                </span>
                <h2 id="admin-room-status-dialog-title" class="admin-dialog-title"><?= htmlspecialchars($t('admin.rooms.deactivate_dialog_title'), ENT_QUOTES, 'UTF-8') ?></h2>
            </div>
            <p id="admin-room-status-dialog-message" class="admin-dialog-message"></p>
            <div class="admin-dialog-actions">
                <button type="button" class="ui-btn ui-btn--secondary" id="admin-room-status-cancel">
                    <?= htmlspecialchars($t('admin.users.dialog_cancel'), ENT_QUOTES, 'UTF-8') ?>
                </button>
                <button type="button" class="admin-btn-danger" id="admin-room-status-confirm">
                    <?= htmlspecialchars($t('admin.rooms.deactivate_dialog_confirm'), ENT_QUOTES, 'UTF-8') ?>
                </button>
            </div>
        </div>
    </dialog>

    <!-- Accessible Delete Booking Rule Confirmation Dialog -->
    <dialog
        id="admin-rule-delete-dialog"
        class="admin-dialog admin-dialog--danger"
        aria-labelledby="admin-rule-delete-dialog-title"
        aria-describedby="admin-rule-delete-dialog-message"
    >
        <div class="admin-dialog-accent admin-dialog-accent--danger" aria-hidden="true"></div>
        <div class="admin-dialog-body">
            <div class="admin-dialog-header">
                <span class="admin-dialog-icon admin-dialog-icon--danger" aria-hidden="true">
                    <span class="ikona-mask ikona-trash"></span>
                </span>
                <h2 id="admin-rule-delete-dialog-title" class="admin-dialog-title"><?= htmlspecialchars($t('admin.rooms.rule_delete_dialog_title'), ENT_QUOTES, 'UTF-8') ?></h2>
            </div>
            <p id="admin-rule-delete-dialog-message" class="admin-dialog-message"></p>
            <div class="admin-dialog-actions">
                <button type="button" class="ui-btn ui-btn--secondary" id="admin-rule-delete-cancel">
                    <?= htmlspecialchars($t('admin.users.dialog_cancel'), ENT_QUOTES, 'UTF-8') ?>
                </button>
                <button type="button" class="admin-btn-danger" id="admin-rule-delete-confirm">
                    <?= htmlspecialchars($t('admin.rooms.rule_delete_confirm'), ENT_QUOTES, 'UTF-8') ?>
                </button>
            </div>
        </div>
    </dialog>
</main>

<?php require __DIR__ . '/partials/footer.php'; ?>
<?php require __DIR__ . '/partials/mobile-nav.php'; ?>
