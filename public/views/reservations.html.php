<?php
$user = is_array($currentUser ?? null) ? $currentUser : [];
$userFullName = trim((string) ($user['full_name'] ?? ''));
if ($userFullName === '') {
    $userFullName = $t('user.unknown');
}

$dormCode = strtoupper(trim((string) ($user['dormitory_code'] ?? 'DS-4')));
$dormName = trim((string) ($user['dormitory_name'] ?? 'Balon'));
$dormLabel = trim((string) ($user['dormitory_label'] ?? trim($dormCode . ' ' . $dormName)));
if ($dormLabel === '') {
    $dormLabel = 'DS-4 Balon';
}

$roomLabel = trim((string) ($user['room_label'] ?? ''));
$roomNumber = trim((string) ($user['room_number'] ?? ''));
$identifier = trim((string) ($user['identifier'] ?? '—'));

$nameParts = preg_split('/\s+/u', $userFullName, -1, PREG_SPLIT_NO_EMPTY) ?: [];
$initials = '';
foreach (array_slice($nameParts, 0, 2) as $part) {
    $initials .= mb_strtoupper(mb_substr($part, 0, 1, 'UTF-8'), 'UTF-8');
}
if ($initials === '') {
    $initials = 'PK';
}

$userLocation = $roomLabel !== '' ? ($dormLabel . ' • ' . $roomLabel) : $dormLabel;
$userLocationPipe = $roomLabel !== '' ? ($dormLabel . ' | ' . $roomLabel) : $dormLabel;

$roomsList = is_array($initialRooms ?? null) ? $initialRooms : [];
$dormitoriesList = is_array($dormitories ?? null) ? $dormitories : [];
$roomDetails = is_array($initialRoomDetails ?? null) ? $initialRoomDetails : null;
$activeRoomData = is_array($roomDetails['room'] ?? null) ? $roomDetails['room'] : null;
$initialSlots = is_array($roomDetails['slots'] ?? null) ? $roomDetails['slots'] : [];
$initialRules = is_array($roomDetails['rules'] ?? null) ? $roomDetails['rules'] : [];
$myReservations = is_array($initialMyReservations ?? null) ? $initialMyReservations : [];
$dormReservations = is_array($initialDormReservations ?? null) ? $initialDormReservations : [];
$canBookFlag = isset($canBook) ? (bool) $canBook : true;
$canManageDormFlag = isset($canManageDormReservations) ? (bool) $canManageDormReservations : false;
$userRole = strtolower(trim((string) ($user['role'] ?? 'student')));
$defaultResScope = ($canManageDormFlag && !$canBookFlag) ? 'dorm' : 'mine';
$days = is_array($dayTabs ?? null) ? $dayTabs : [];
$activeDate = is_string($todayDate ?? null) ? $todayDate : date('Y-m-d');

$dormCounts = [];
foreach ($roomsList as $roomItem) {
    $code = strtoupper((string) ($roomItem['dormitory_code'] ?? ''));
    if ($code !== '') {
        $dormCounts[$code] = ($dormCounts[$code] ?? 0) + 1;
    }
}
$totalRoomsCount = count($roomsList);

$resolvedDefaultDorm = is_string($defaultDormCode ?? null) ? $defaultDormCode : '';
if ($resolvedDefaultDorm === '') {
    $resolvedDefaultDorm = $activeRoomData !== null
        ? strtoupper((string) ($activeRoomData['dormitory_code'] ?? $dormCode))
        : $dormCode;
}
$defaultDormCode = $resolvedDefaultDorm !== 'all' ? strtoupper($resolvedDefaultDorm) : 'all';

$resolvedDefaultCategory = is_string($defaultCategory ?? null) ? $defaultCategory : '';
$defaultCategory = $resolvedDefaultCategory !== ''
    ? strtolower($resolvedDefaultCategory)
    : ($activeRoomData !== null ? (string) ($activeRoomData['category'] ?? 'all') : 'all');

$categories = [
    ['id' => 'all', 'emoji' => '', 'label' => $t('reservations.cat_all')],
    ['id' => 'laundry', 'emoji' => '🧺', 'label' => $t('reservations.cat_laundry')],
    ['id' => 'billiards', 'emoji' => '🎱', 'label' => $t('reservations.cat_billiards')],
    ['id' => 'tabletennis', 'emoji' => '🏓', 'label' => $t('reservations.cat_tabletennis')],
    ['id' => 'cinema', 'emoji' => '📺', 'label' => $t('reservations.cat_cinema')],
    ['id' => 'boardgames', 'emoji' => '🃏', 'label' => $t('reservations.cat_boardgames')],
    ['id' => 'chillout', 'emoji' => '🎧', 'label' => $t('reservations.cat_chillout')],
    ['id' => 'study', 'emoji' => '📖', 'label' => $t('reservations.cat_study')],
];

$dormCards = [
    [
        'id' => 'all',
        'title' => $t('reservations.dorm_all_title'),
        'subtitle' => $t('reservations.dorm_all_sub'),
        'badge' => $t('reservations.room_count_badge', ['count' => (string) $totalRoomsCount]),
        'iconClass' => 'ikona-dorm-all',
        'isYourDorm' => false,
    ],
];
foreach ($dormitoriesList as $dormIndex => $dormItem) {
    $dCode = strtoupper((string) ($dormItem['code'] ?? ''));
    $dName = trim((string) ($dormItem['name'] ?? ''));
    $dCampus = trim((string) ($dormItem['campus'] ?? ''));
    $dAddress = trim((string) ($dormItem['address'] ?? ''));
    $shortAddr = preg_replace('/^ul\.\s*/iu', '', $dAddress) ?? $dAddress;
    $iconNum = min(4, max(1, $dormIndex + 1));

    $dormCards[] = [
        'id' => $dCode,
        'title' => trim($dCode . ' ' . $dName),
        'subtitle' => $dCampus !== '' ? ($dCampus . ' • ' . $shortAddr) : $shortAddr,
        'badge' => $t('reservations.room_count_badge', ['count' => (string) ($dormCounts[$dCode] ?? 0)]),
        'iconClass' => 'ikona-dorm-' . $iconNum,
        'isYourDorm' => $dormCode === $dCode,
    ];
}

$firstAvailableSlot = null;
$initialHasAvailableSlot = false;
foreach ($initialSlots as $slotItem) {
    if (($slotItem['status'] ?? '') === 'available') {
        $initialHasAvailableSlot = true;
        if ($canBookFlag && $firstAvailableSlot === null) {
            $firstAvailableSlot = $slotItem;
        }
    }
}
$initialRoomStatus = (string) ($activeRoomData['availability'] ?? $activeRoomData['availability_status'] ?? 'available');
$initialScheduleUnavailable = $activeRoomData !== null && (!$initialHasAvailableSlot || $initialRoomStatus === 'maintenance');
$initialUnavailableIsMaintenance = $initialRoomStatus === 'maintenance';

$i18nPayload = [
    'capacityTpl' => $t('reservations.room_capacity'),
    'roomHoursBadge' => $t('reservations.room_hours_badge'),
    'slotAvailable' => $t('reservations.slot_available'),
    'slotSelectedBadge' => $t('reservations.slot_selected_badge'),
    'slotSelectedDesc' => $t('reservations.slot_selected_desc'),
    'slotClickToSelect' => $t('reservations.slot_click_to_select'),
    'slotOccupied' => $t('reservations.slot_occupied'),
    'slotOccupiedDesc' => $t('reservations.slot_occupied_desc'),
    'slotOwnBadge' => $t('reservations.slot_own_badge'),
    'slotOwnDesc' => $t('reservations.slot_own_desc'),
    'slotMaintenance' => $t('reservations.slot_maintenance'),
    'slotMaintenanceDesc' => $t('reservations.slot_maintenance_desc'),
    'slotPast' => $t('reservations.slot_past'),
    'slotPastDesc' => $t('reservations.slot_past_desc'),
    'slotNone' => $t('reservations.detail_slot_none'),
    'durationNone' => $t('reservations.detail_duration_none'),
    'durationHoursTpl' => $t('reservations.duration_hours'),
    'errSelectSlot' => $t('reservations.error_select_slot'),
    'errAcceptTerms' => $t('reservations.error_accept_terms'),
    'bookingSuccessTpl' => $t('reservations.booking_success'),
    'cancelSuccess' => $t('reservations.cancel_success'),
    'clearedNotice' => $t('reservations.mock_cleared_notice'),
    'matchingRoomsTpl' => $t('reservations.matching_rooms_heading'),
    'roomStatusFull' => $t('reservations.room_status_full'),
    'roomStatusMaintenance' => $t('reservations.room_status_maintenance'),
    'roomStatusAvailable' => $t('reservations.room_status_available'),
    'scheduleUnavailableFullTitle' => $t('reservations.schedule_unavailable_full_title'),
    'scheduleUnavailableFullMessage' => $t('reservations.schedule_unavailable_full_message'),
    'scheduleUnavailableMaintenanceTitle' => $t('reservations.schedule_unavailable_maintenance_title'),
    'scheduleUnavailableMaintenanceMessage' => $t('reservations.schedule_unavailable_maintenance_message'),
    'cancelConfirmTitle' => $t('reservations.cancel_confirm_title'),
    'cancelConfirmMessageTpl' => $t('reservations.cancel_confirm_message'),
    'cancelConfirmKeep' => $t('reservations.cancel_confirm_keep'),
    'cancelConfirmProceed' => $t('reservations.cancel_confirm_proceed'),
    'mySectionEmpty' => $t('reservations.my_section_empty'),
    'dormSectionEmpty' => $t('reservations.dorm_section_empty'),
    'myPinLabel' => $t('reservations.my_pin_label'),
    'btnCancelBooking' => $t('reservations.btn_cancel_booking'),
    'loadingRooms' => $t('reservations.loading_rooms'),
    'loadingSlots' => $t('reservations.loading_slots'),
    'errorNetwork' => $t('reservations.error_network'),
    'errorUnauthenticated' => $t('reservations.error_unauthenticated'),
    'slotDurationTpl' => $t('reservations.slot_duration_badge'),
    'freeSlotsTpl' => $t('reservations.free_slots_badge'),
    'noFreeSlotsBadge' => $t('reservations.no_free_slots_badge'),
    'rulesEmpty' => $t('reservations.rules_empty'),
    'keyNotice' => $t('reservations.key_notice'),
    'liveDynamicDescTpl' => $t('reservations.live_dynamic_desc'),
    'liveDynamicFooter' => $t('reservations.live_dynamic_footer'),
    'liveDynamicCta' => $t('reservations.live_dynamic_cta'),
    'catLabels' => [
        'laundry' => $t('reservations.cat_laundry'),
        'billiards' => $t('reservations.cat_billiards'),
        'tabletennis' => $t('reservations.cat_tabletennis'),
        'cinema' => $t('reservations.cat_cinema'),
        'boardgames' => $t('reservations.cat_boardgames'),
        'chillout' => $t('reservations.cat_chillout'),
        'study' => $t('reservations.cat_study'),
    ],
];

$jsonFlags = JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT;
$roomsJson = json_encode($roomsList, $jsonFlags);
$roomDetailsJson = json_encode($roomDetails, $jsonFlags);
$myReservationsJson = json_encode($myReservations, $jsonFlags);
$dormReservationsJson = json_encode($dormReservations, $jsonFlags);
$i18nJson = json_encode($i18nPayload, $jsonFlags);

$activeRoomPhoto = ($activeRoomData['photo_path'] ?? '') !== '' && $activeRoomData['photo_path'] !== null
    ? (string) $activeRoomData['photo_path']
    : '/img/room-tabletennis.jpg';
$activeRoomNumber = (string) ($activeRoomData['room_number'] ?? '—');
$activeRoomFloor = (string) ($activeRoomData['location'] ?? '—');
$activeRoomDormLabel = trim((string) ($activeRoomData['dormitory_code'] ?? '') . ' ' . (string) ($activeRoomData['dormitory_name'] ?? ''));
$activeRoomTitle = (string) ($activeRoomData['name'] ?? '');
$activeRoomDesc = (string) ($activeRoomData['description'] ?? '');
$activeRoomCapacity = (string) ($activeRoomData['capacity'] ?? '8');
$activeRoomSlotMinutes = (string) ($activeRoomData['slot_minutes'] ?? '120');
$activeRoomShort = $activeRoomTitle !== '' ? sprintf('%s (%s)', $activeRoomTitle, $activeRoomNumber) : '—';
?>
<?php require __DIR__ . '/partials/navigation.php'; ?>

<main
    id="main-content"
    class="reservations-page-wrapper"
    data-rooms="<?= htmlspecialchars((string) $roomsJson, ENT_QUOTES, 'UTF-8') ?>"
    data-initial-details="<?= htmlspecialchars((string) $roomDetailsJson, ENT_QUOTES, 'UTF-8') ?>"
    data-my-reservations="<?= htmlspecialchars((string) $myReservationsJson, ENT_QUOTES, 'UTF-8') ?>"
    data-dorm-reservations="<?= htmlspecialchars((string) $dormReservationsJson, ENT_QUOTES, 'UTF-8') ?>"
    data-can-book="<?= $canBookFlag ? '1' : '0' ?>"
    data-can-manage-dorm="<?= $canManageDormFlag ? '1' : '0' ?>"
    data-default-scope="<?= htmlspecialchars($defaultResScope, ENT_QUOTES, 'UTF-8') ?>"
    data-active-date="<?= htmlspecialchars($activeDate, ENT_QUOTES, 'UTF-8') ?>"
    data-default-dorm="<?= htmlspecialchars($defaultDormCode, ENT_QUOTES, 'UTF-8') ?>"
    data-default-category="<?= htmlspecialchars($defaultCategory, ENT_QUOTES, 'UTF-8') ?>"
    data-i18n="<?= htmlspecialchars((string) $i18nJson, ENT_QUOTES, 'UTF-8') ?>"
>
    <!-- Intro Header + Resident Status -->
    <section class="res-intro-section" aria-labelledby="res-main-heading">
        <div class="res-intro-copy">
            <div class="res-badges-row">
                <span class="res-pill res-pill--info desktop-only"><?= htmlspecialchars($t('reservations.badge_central'), ENT_QUOTES, 'UTF-8') ?></span>
                <span class="res-pill res-pill--success">
                    <span class="res-dot" aria-hidden="true">●</span>
                    <?= htmlspecialchars($t('reservations.badge_porters_online'), ENT_QUOTES, 'UTF-8') ?>
                </span>
            </div>
            <h1 id="res-main-heading" class="res-main-heading"><?= htmlspecialchars($t('reservations.heading'), ENT_QUOTES, 'UTF-8') ?></h1>
            <p class="res-lead-text"><?= htmlspecialchars($t('reservations.lead'), ENT_QUOTES, 'UTF-8') ?></p>
        </div>

        <aside class="res-status-card" aria-label="<?= htmlspecialchars($t('reservations.status_card_title'), ENT_QUOTES, 'UTF-8') ?>">
            <div class="res-status-icon-box desktop-only" aria-hidden="true">
                <span class="ikona-mask ikona-key"></span>
            </div>
            <div class="res-status-meta">
                <span class="res-status-eyebrow desktop-only"><?= htmlspecialchars($t('reservations.status_card_title'), ENT_QUOTES, 'UTF-8') ?></span>
                <div class="res-status-mobile-row mobile-only">
                    <span class="res-status-mobile-label"><?= htmlspecialchars($t('reservations.status_card_label'), ENT_QUOTES, 'UTF-8') ?></span>
                    <span class="res-status-location"><?= htmlspecialchars($userLocation, ENT_QUOTES, 'UTF-8') ?></span>
                </div>
                <span class="res-status-location desktop-only"><?= htmlspecialchars($userLocationPipe, ENT_QUOTES, 'UTF-8') ?></span>
                <span class="res-status-limit">⊙ <?= htmlspecialchars($t('reservations.status_limit'), ENT_QUOTES, 'UTF-8') ?></span>
            </div>
        </aside>
    </section>

    <!-- Step 1: Dormitory Selector -->
    <section class="res-step-section" aria-labelledby="res-step1-heading">
        <div class="res-step-header">
            <h2 id="res-step1-heading" class="res-step-title">
                <span class="desktop-only"><?= htmlspecialchars($t('reservations.step1_heading'), ENT_QUOTES, 'UTF-8') ?></span>
                <span class="mobile-only"><?= htmlspecialchars($t('reservations.step1_heading_mobile'), ENT_QUOTES, 'UTF-8') ?></span>
            </h2>
            <span class="res-step-meta"><?= htmlspecialchars($t('reservations.step1_total_dynamic', ['count' => (string) $totalRoomsCount]), ENT_QUOTES, 'UTF-8') ?></span>
        </div>

        <div class="res-dorm-grid" role="group" aria-label="<?= htmlspecialchars($t('reservations.step1_heading'), ENT_QUOTES, 'UTF-8') ?>">
            <?php foreach ($dormCards as $card): ?>
                <?php $isSelected = $card['id'] === $defaultDormCode; ?>
                <button
                    type="button"
                    class="res-dorm-card<?= $isSelected ? ' is-selected' : '' ?>"
                    data-dorm-filter="<?= htmlspecialchars($card['id'], ENT_QUOTES, 'UTF-8') ?>"
                    aria-pressed="<?= $isSelected ? 'true' : 'false' ?>"
                >
                    <div class="res-dorm-card-top">
                        <span class="res-dorm-icon" aria-hidden="true">
                            <span class="ikona-mask <?= htmlspecialchars($card['iconClass'], ENT_QUOTES, 'UTF-8') ?>"></span>
                        </span>
                        <span class="res-dorm-badges">
                            <?php if ($card['isYourDorm']): ?>
                                <span class="res-pill res-pill--crimson"><?= htmlspecialchars($t('reservations.dorm_your_badge'), ENT_QUOTES, 'UTF-8') ?></span>
                            <?php endif; ?>
                            <span class="res-pill res-pill--info"><?= htmlspecialchars($card['badge'], ENT_QUOTES, 'UTF-8') ?></span>
                        </span>
                    </div>
                    <div class="res-dorm-card-body">
                        <span class="res-dorm-name"><?= htmlspecialchars($card['title'], ENT_QUOTES, 'UTF-8') ?></span>
                        <span class="res-dorm-address"><?= htmlspecialchars($card['subtitle'], ENT_QUOTES, 'UTF-8') ?></span>
                    </div>
                </button>
            <?php endforeach; ?>
        </div>
    </section>

    <!-- Step 2: Category Filter -->
    <section class="res-step-section" aria-labelledby="res-step2-heading">
        <div class="res-step-header">
            <h2 id="res-step2-heading" class="res-step-title">
                <span class="desktop-only"><?= htmlspecialchars($t('reservations.step2_heading'), ENT_QUOTES, 'UTF-8') ?></span>
                <span class="mobile-only"><?= htmlspecialchars($t('reservations.step2_heading_mobile'), ENT_QUOTES, 'UTF-8') ?></span>
            </h2>
        </div>

        <div class="res-category-list" role="group" aria-label="<?= htmlspecialchars($t('reservations.step2_heading'), ENT_QUOTES, 'UTF-8') ?>">
            <?php foreach ($categories as $category): ?>
                <?php $isActiveCat = $category['id'] === $defaultCategory; ?>
                <button
                    type="button"
                    class="res-category-pill<?= $isActiveCat ? ' is-selected' : '' ?>"
                    data-category-filter="<?= htmlspecialchars($category['id'], ENT_QUOTES, 'UTF-8') ?>"
                    aria-pressed="<?= $isActiveCat ? 'true' : 'false' ?>"
                >
                    <?php if ($category['emoji'] !== ''): ?>
                        <span aria-hidden="true"><?= $category['emoji'] ?></span>
                    <?php endif; ?>
                    <span><?= htmlspecialchars($category['label'], ENT_QUOTES, 'UTF-8') ?></span>
                </button>
            <?php endforeach; ?>
        </div>
    </section>

    <!-- Main 2-Column Workspace: Room + Schedule | Confirmation + Rules -->
    <div class="res-workspace-grid">
        <div class="res-left-column">
            <!-- Matching Rooms Strip (shown when > 1 room matches current filters) -->
            <section class="res-matching-rooms" id="res-matching-rooms" aria-labelledby="res-matching-rooms-heading" hidden>
                <h2 id="res-matching-rooms-heading" class="res-matching-rooms-heading"></h2>
                <div class="res-matching-rooms-grid custom-scrollbar" id="res-matching-rooms-grid"></div>
            </section>

            <!-- Empty State (shown when 0 rooms match current filters) -->
            <div class="res-empty-card ui-state ui-state--empty" id="res-empty-state" role="status" aria-live="polite"<?= $activeRoomData !== null ? ' hidden' : '' ?>>
                <span class="ui-state-icon" aria-hidden="true">
                    <span class="ikona-mask ikona-calendar"></span>
                </span>
                <h2 class="ui-state-title"><?= htmlspecialchars($t('reservations.empty_title'), ENT_QUOTES, 'UTF-8') ?></h2>
                <p class="ui-state-message"><?= htmlspecialchars($t('reservations.empty_message'), ENT_QUOTES, 'UTF-8') ?></p>
                <div class="ui-state-actions">
                    <button type="button" class="ui-btn ui-btn--primary" id="res-reset-filters-btn">
                        <?= htmlspecialchars($t('reservations.empty_reset_btn'), ENT_QUOTES, 'UTF-8') ?>
                    </button>
                </div>
            </div>

            <!-- Selected Room Detail Card -->
            <article class="res-room-card" id="res-room-card"<?= $activeRoomData === null ? ' hidden' : '' ?>>
                <div class="res-room-accent" aria-hidden="true"></div>
                <div class="res-room-content">
                    <div class="res-room-photo-wrap">
                        <img
                            id="res-room-image"
                            src="<?= htmlspecialchars($activeRoomPhoto, ENT_QUOTES, 'UTF-8') ?>"
                            alt="<?= htmlspecialchars($activeRoomTitle, ENT_QUOTES, 'UTF-8') ?>"
                            class="res-room-photo"
                        />
                        <span class="res-room-badge-number" id="res-room-number"><?= htmlspecialchars($activeRoomNumber, ENT_QUOTES, 'UTF-8') ?></span>
                        <span class="res-room-badge-floor" id="res-room-floor"><?= htmlspecialchars($activeRoomFloor, ENT_QUOTES, 'UTF-8') ?></span>
                    </div>

                    <div class="res-room-info">
                        <div class="res-room-meta-row">
                            <span class="res-room-dorm-tag" id="res-room-dorm-tag"><?= htmlspecialchars(strtoupper($activeRoomDormLabel), ENT_QUOTES, 'UTF-8') ?></span>
                            <span class="res-room-free-note">• <?= htmlspecialchars($t('reservations.room_free_residents'), ENT_QUOTES, 'UTF-8') ?></span>
                            <span class="res-pill res-pill--success">
                                <span aria-hidden="true">●</span>
                                <span id="res-room-hours"><?= htmlspecialchars($t('reservations.room_hours_badge'), ENT_QUOTES, 'UTF-8') ?></span>
                            </span>
                        </div>

                        <h2 class="res-room-title" id="res-room-title"><?= htmlspecialchars($activeRoomTitle, ENT_QUOTES, 'UTF-8') ?></h2>
                        <p class="res-room-desc" id="res-room-desc"><?= htmlspecialchars($activeRoomDesc, ENT_QUOTES, 'UTF-8') ?></p>

                        <div class="res-divider" aria-hidden="true"></div>

                        <div class="res-room-params">
                            <span class="res-pill res-pill--info" id="res-room-capacity">
                                <?= htmlspecialchars($t('reservations.room_capacity', ['max' => $activeRoomCapacity]), ENT_QUOTES, 'UTF-8') ?>
                            </span>
                            <span class="res-pill res-pill--info" id="res-room-duration">
                                <?= htmlspecialchars($t('reservations.slot_duration_badge', ['minutes' => $activeRoomSlotMinutes]), ENT_QUOTES, 'UTF-8') ?>
                            </span>
                            <span class="res-pill res-pill--info">
                                <?= htmlspecialchars($t('reservations.room_hygiene'), ENT_QUOTES, 'UTF-8') ?>
                            </span>
                        </div>
                    </div>
                </div>
            </article>

            <!-- Schedule Grid Card -->
            <section class="res-schedule-card" id="res-schedule-card" aria-labelledby="res-schedule-heading"<?= $activeRoomData === null ? ' hidden' : '' ?>>
                <div class="res-schedule-header">
                    <div class="res-schedule-title-wrap">
                        <span class="ikona-mask ikona-calendar" aria-hidden="true"></span>
                        <h2 id="res-schedule-heading" class="res-section-h2"><?= htmlspecialchars($t('reservations.schedule_title'), ENT_QUOTES, 'UTF-8') ?></h2>
                        <span class="res-loading-indicator" id="res-loading-indicator" role="status" aria-live="polite" hidden></span>
                    </div>

                    <div class="res-day-tabs" role="tablist" aria-label="<?= htmlspecialchars($t('reservations.schedule_title'), ENT_QUOTES, 'UTF-8') ?>">
                        <?php foreach ($days as $index => $day): ?>
                            <?php $isFirstDay = $index === 0; ?>
                            <button
                                type="button"
                                role="tab"
                                class="res-day-tab<?= $isFirstDay ? ' is-selected' : '' ?>"
                                data-day-id="<?= htmlspecialchars($day['id'], ENT_QUOTES, 'UTF-8') ?>"
                                data-day-date="<?= htmlspecialchars($day['date'], ENT_QUOTES, 'UTF-8') ?>"
                                data-day-label="<?= htmlspecialchars($day['label'], ENT_QUOTES, 'UTF-8') ?>"
                                aria-selected="<?= $isFirstDay ? 'true' : 'false' ?>"
                            >
                                <?= htmlspecialchars($day['label'], ENT_QUOTES, 'UTF-8') ?>
                            </button>
                        <?php endforeach; ?>
                        <button
                            type="button"
                            class="res-day-tab res-day-next"
                            id="res-day-next"
                            aria-label="<?= htmlspecialchars($t('reservations.day_next_aria'), ENT_QUOTES, 'UTF-8') ?>"
                        >›</button>
                    </div>
                </div>

                <div class="res-legend-bar">
                    <span class="res-legend-item">
                        <span class="res-legend-swatch res-legend-swatch--free" aria-hidden="true"></span>
                        <span><?= htmlspecialchars($t('reservations.legend_free'), ENT_QUOTES, 'UTF-8') ?></span>
                    </span>
                    <span class="res-legend-item">
                        <span class="res-legend-swatch res-legend-swatch--selected" aria-hidden="true"></span>
                        <span><?= htmlspecialchars($t('reservations.legend_selected'), ENT_QUOTES, 'UTF-8') ?></span>
                    </span>
                    <span class="res-legend-item">
                        <span class="res-legend-swatch res-legend-swatch--occupied" aria-hidden="true"></span>
                        <span><?= htmlspecialchars($t('reservations.legend_occupied'), ENT_QUOTES, 'UTF-8') ?></span>
                    </span>
                    <span class="res-legend-item">
                        <span class="res-legend-swatch res-legend-swatch--maintenance" aria-hidden="true"></span>
                        <span><?= htmlspecialchars($t('reservations.legend_maintenance'), ENT_QUOTES, 'UTF-8') ?></span>
                    </span>
                </div>

                <div
                    class="res-schedule-notice <?= $initialUnavailableIsMaintenance ? 'res-schedule-notice--maintenance' : 'res-schedule-notice--full' ?>"
                    id="res-schedule-unavailable-notice"
                    role="status"
                    aria-live="polite"
                    <?= $initialScheduleUnavailable ? '' : 'hidden' ?>
                >
                    <span class="res-schedule-notice-icon" aria-hidden="true">
                        <span class="ikona-mask <?= $initialUnavailableIsMaintenance ? 'ikona-broom' : 'ikona-calendar' ?>" id="res-schedule-unavailable-icon"></span>
                    </span>
                    <div class="res-schedule-notice-body">
                        <strong class="res-schedule-notice-title" id="res-schedule-unavailable-title">
                            <?= htmlspecialchars($t($initialUnavailableIsMaintenance ? 'reservations.schedule_unavailable_maintenance_title' : 'reservations.schedule_unavailable_full_title'), ENT_QUOTES, 'UTF-8') ?>
                        </strong>
                        <p class="res-schedule-notice-message" id="res-schedule-unavailable-message">
                            <?= htmlspecialchars($t($initialUnavailableIsMaintenance ? 'reservations.schedule_unavailable_maintenance_message' : 'reservations.schedule_unavailable_full_message'), ENT_QUOTES, 'UTF-8') ?>
                        </p>
                    </div>
                </div>

                <div class="res-slots-grid" id="res-slots-grid">
                    <?php foreach ($initialSlots as $slot): ?>
                        <?php
                        $rawStatus = (string) ($slot['status'] ?? 'available');
                        $isSelectedSlot = $firstAvailableSlot !== null && ($slot['starts_at'] ?? '') === ($firstAvailableSlot['starts_at'] ?? '');
                        $isOwn = !empty($slot['is_own']);
                        $uiState = match ($rawStatus) {
                            'booked' => 'occupied',
                            'maintenance' => 'maintenance',
                            'past' => 'maintenance',
                            default => $isSelectedSlot ? 'selected' : 'available',
                        };
                        $isDisabled = !$canBookFlag || $uiState === 'occupied' || $uiState === 'maintenance';
                        $badgeText = match (true) {
                            $uiState === 'selected' => $t('reservations.slot_selected_badge'),
                            $rawStatus === 'booked' && $isOwn => $t('reservations.slot_own_badge'),
                            $rawStatus === 'booked' => $t('reservations.slot_occupied'),
                            $rawStatus === 'past' => $t('reservations.slot_past'),
                            $rawStatus === 'maintenance' => $t('reservations.slot_maintenance'),
                            default => $t('reservations.slot_available'),
                        };
                        $subText = match (true) {
                            $uiState === 'selected' => $t('reservations.slot_selected_desc'),
                            $rawStatus === 'booked' && $isOwn => $t('reservations.slot_own_desc'),
                            $rawStatus === 'booked' => $t('reservations.slot_occupied_desc'),
                            $rawStatus === 'past' => $t('reservations.slot_past_desc'),
                            $rawStatus === 'maintenance' => $t('reservations.slot_maintenance_desc'),
                            default => $t('reservations.slot_click_to_select'),
                        };
                        ?>
                        <button
                            type="button"
                            class="res-slot-card res-slot-card--<?= htmlspecialchars($uiState, ENT_QUOTES, 'UTF-8') ?>"
                            data-starts-at="<?= htmlspecialchars((string) ($slot['starts_at'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                            data-ends-at="<?= htmlspecialchars((string) ($slot['ends_at'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                            data-slot-time="<?= htmlspecialchars((string) ($slot['label'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                            aria-pressed="<?= $isSelectedSlot ? 'true' : 'false' ?>"
                            <?= $isDisabled ? 'disabled aria-disabled="true"' : '' ?>
                        >
                            <div class="res-slot-top">
                                <span class="res-slot-time"><?= htmlspecialchars((string) ($slot['label'] ?? ''), ENT_QUOTES, 'UTF-8') ?></span>
                                <span class="res-slot-state-icon" aria-hidden="true">
                                    <?php if ($uiState === 'occupied'): ?>
                                        <span class="ikona-mask ikona-lock"></span>
                                    <?php elseif ($uiState === 'maintenance'): ?>
                                        <span class="ikona-mask ikona-broom"></span>
                                    <?php elseif ($uiState === 'selected'): ?>
                                        <span class="ikona-mask ikona-check"></span>
                                    <?php else: ?>
                                        <span class="ikona-mask ikona-plus"></span>
                                    <?php endif; ?>
                                </span>
                            </div>
                            <div class="res-slot-bottom">
                                <span class="res-slot-badge"><?= htmlspecialchars($badgeText, ENT_QUOTES, 'UTF-8') ?></span>
                                <span class="res-slot-sub"><?= htmlspecialchars($subText, ENT_QUOTES, 'UTF-8') ?></span>
                            </div>
                        </button>
                    <?php endforeach; ?>
                </div>
            </section>
        </div>

        <!-- Right Column: Confirmation Form + Rules -->
        <aside class="res-right-column">
            <section class="res-confirm-card" aria-labelledby="res-confirm-heading">
                <div class="res-confirm-accent" aria-hidden="true"></div>
                <form class="res-confirm-form" id="res-confirm-form" novalidate>
                    <div class="res-confirm-header">
                        <div>
                            <span class="res-confirm-eyebrow"><?= htmlspecialchars($t('reservations.form_eyebrow'), ENT_QUOTES, 'UTF-8') ?></span>
                            <h2 id="res-confirm-heading" class="res-section-h2"><?= htmlspecialchars($t('reservations.form_title'), ENT_QUOTES, 'UTF-8') ?></h2>
                        </div>
                        <span class="ikona-mask ikona-document" aria-hidden="true"></span>
                    </div>

                    <div class="res-divider" aria-hidden="true"></div>

                    <div class="res-summary-box">
                        <div class="res-summary-row">
                            <span class="res-summary-label"><?= htmlspecialchars($t('reservations.detail_dorm'), ENT_QUOTES, 'UTF-8') ?></span>
                            <span class="res-summary-value" id="res-summary-dorm"><?= htmlspecialchars($activeRoomDormLabel !== '' ? $activeRoomDormLabel : '—', ENT_QUOTES, 'UTF-8') ?></span>
                        </div>
                        <div class="res-summary-row">
                            <span class="res-summary-label"><?= htmlspecialchars($t('reservations.detail_room'), ENT_QUOTES, 'UTF-8') ?></span>
                            <span class="res-summary-value" id="res-summary-room"><?= htmlspecialchars($activeRoomShort, ENT_QUOTES, 'UTF-8') ?></span>
                        </div>
                        <div class="res-summary-row">
                            <span class="res-summary-label"><?= htmlspecialchars($t('reservations.detail_slot'), ENT_QUOTES, 'UTF-8') ?></span>
                            <span class="res-summary-slot" id="res-summary-slot">
                                <?php if ($firstAvailableSlot !== null && $days !== []): ?>
                                    <?= htmlspecialchars($days[0]['label'] . ' • ' . (string) ($firstAvailableSlot['label'] ?? ''), ENT_QUOTES, 'UTF-8') ?>
                                <?php else: ?>
                                    <?= htmlspecialchars($t('reservations.detail_slot_none'), ENT_QUOTES, 'UTF-8') ?>
                                <?php endif; ?>
                            </span>
                        </div>
                        <div class="res-summary-row">
                            <span class="res-summary-label"><?= htmlspecialchars($t('reservations.detail_duration'), ENT_QUOTES, 'UTF-8') ?></span>
                            <span class="res-pill res-pill--success" id="res-summary-duration"><?= htmlspecialchars($firstAvailableSlot !== null ? $t('reservations.detail_duration_value') : $t('reservations.detail_duration_none'), ENT_QUOTES, 'UTF-8') ?></span>
                        </div>
                    </div>

                    <div class="res-booker-block">
                        <span class="res-field-label"><?= htmlspecialchars($t('reservations.booker_heading'), ENT_QUOTES, 'UTF-8') ?></span>
                        <div class="res-booker-card">
                            <span class="res-booker-initials" aria-hidden="true"><?= htmlspecialchars($initials, ENT_QUOTES, 'UTF-8') ?></span>
                            <div class="res-booker-meta">
                                <span class="res-booker-name"><?= htmlspecialchars($userFullName, ENT_QUOTES, 'UTF-8') ?></span>
                                <span class="res-booker-sub">
                                    <?= htmlspecialchars($t('reservations.booker_album', ['id' => $identifier]), ENT_QUOTES, 'UTF-8') ?> • <?= htmlspecialchars($dormLabel, ENT_QUOTES, 'UTF-8') ?>
                                </span>
                            </div>
                            <?php if ($roomNumber !== ''): ?>
                                <span class="res-pill res-pill--info"><?= htmlspecialchars($t('reservations.booker_room_short', ['room' => $roomNumber]), ENT_QUOTES, 'UTF-8') ?></span>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="res-coresident-block">
                        <div class="res-coresident-labels">
                            <label for="co-resident-input" class="res-field-label"><?= htmlspecialchars($t('reservations.coresident_label'), ENT_QUOTES, 'UTF-8') ?></label>
                            <span class="res-field-hint"><?= htmlspecialchars($t('reservations.coresident_hint_top'), ENT_QUOTES, 'UTF-8') ?></span>
                        </div>
                        <div class="res-input-wrap">
                            <input
                                type="text"
                                id="co-resident-input"
                                name="co_resident"
                                class="res-input"
                                maxlength="500"
                                placeholder="<?= htmlspecialchars($t('reservations.coresident_placeholder'), ENT_QUOTES, 'UTF-8') ?>"
                            />
                            <span class="ikona-mask ikona-user-plus" aria-hidden="true"></span>
                        </div>
                        <p class="res-field-helper"><?= htmlspecialchars($t('reservations.coresident_hint_bottom'), ENT_QUOTES, 'UTF-8') ?></p>
                    </div>

                    <div class="res-terms-box">
                        <input
                            type="checkbox"
                            id="terms-accept"
                            name="terms_accept"
                            class="sr-only res-terms-checkbox"
                            checked
                        />
                        <label for="terms-accept" class="res-terms-label">
                            <span class="res-checkbox-visual" aria-hidden="true">✓</span>
                            <span class="res-terms-text">
                                <?= htmlspecialchars($t('reservations.terms_prefix'), ENT_QUOTES, 'UTF-8') ?>
                                <span class="res-terms-highlight"><?= htmlspecialchars($t('reservations.terms_link'), ENT_QUOTES, 'UTF-8') ?></span>
                                <?= htmlspecialchars($t('reservations.terms_middle'), ENT_QUOTES, 'UTF-8') ?>
                                <strong><?= htmlspecialchars($t('reservations.terms_bold'), ENT_QUOTES, 'UTF-8') ?></strong>
                                <?= htmlspecialchars($t('reservations.terms_suffix'), ENT_QUOTES, 'UTF-8') ?>
                            </span>
                        </label>
                    </div>

                    <?php if (!$canBookFlag): ?>
                        <div class="res-feedback res-feedback--info" role="status">
                            <?= htmlspecialchars($t('reservations.porter_booking_disabled'), ENT_QUOTES, 'UTF-8') ?>
                        </div>
                    <?php endif; ?>

                    <div id="res-feedback" class="res-feedback" role="status" aria-live="polite" hidden></div>

                    <div class="res-form-actions">
                        <button type="submit" class="res-btn-primary" id="res-submit-btn"<?= !$canBookFlag ? ' disabled aria-disabled="true"' : '' ?>>
                            <span class="ikona-mask ikona-check" aria-hidden="true"></span>
                            <span><?= htmlspecialchars($t('reservations.btn_confirm'), ENT_QUOTES, 'UTF-8') ?></span>
                        </button>
                        <button type="button" class="res-btn-secondary" id="res-clear-btn">
                            <?= htmlspecialchars($t('reservations.btn_clear'), ENT_QUOTES, 'UTF-8') ?>
                        </button>
                    </div>
                </form>
            </section>

            <section class="res-rules-card" id="res-rules-card" aria-labelledby="res-rules-heading">
                <div class="res-rules-header">
                    <span class="ikona-mask ikona-document" aria-hidden="true"></span>
                    <h2 id="res-rules-heading" class="res-section-h2"><?= htmlspecialchars($t('reservations.rules_title'), ENT_QUOTES, 'UTF-8') ?></h2>
                </div>
                <div class="res-rules-preview" id="res-rules-preview">
                    <ul class="res-rules-list" id="res-rules-list">
                        <li><?= htmlspecialchars($t('reservations.key_notice'), ENT_QUOTES, 'UTF-8') ?></li>
                        <?php if ($initialRules !== []): ?>
                            <?php foreach ($initialRules as $ruleItem): ?>
                                <?php $ruleDesc = trim((string) ($ruleItem['description'] ?? '')); ?>
                                <?php if ($ruleDesc !== ''): ?>
                                    <li><?= htmlspecialchars($ruleDesc, ENT_QUOTES, 'UTF-8') ?></li>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <li><?= htmlspecialchars($t('reservations.rules_empty'), ENT_QUOTES, 'UTF-8') ?></li>
                        <?php endif; ?>
                    </ul>
                </div>
                <span class="res-rules-more-hint" id="res-rules-more-hint" hidden>
                    <?= htmlspecialchars($t('reservations.rules_more_hint'), ENT_QUOTES, 'UTF-8') ?>
                </span>
            </section>
        </aside>
    </div>

    <!-- Active Reservations (My bookings + Staff Dormitory bookings via Fetch API) -->
    <section class="res-my-section" id="res-my-reservations-section" aria-labelledby="res-my-heading">
        <div class="res-step-header">
            <h2 id="res-my-heading" class="res-section-h2">
                <?= htmlspecialchars($defaultResScope === 'dorm' ? $t('reservations.dorm_section_title') : $t('reservations.my_section_title'), ENT_QUOTES, 'UTF-8') ?>
            </h2>
            <?php if ($canManageDormFlag): ?>
                <div class="res-scope-tabs" role="tablist" aria-label="<?= htmlspecialchars($t('reservations.my_section_title'), ENT_QUOTES, 'UTF-8') ?>">
                    <?php if ($canBookFlag): ?>
                        <button
                            type="button"
                            role="tab"
                            class="res-scope-tab<?= $defaultResScope === 'mine' ? ' is-selected' : '' ?>"
                            data-res-scope="mine"
                            aria-selected="<?= $defaultResScope === 'mine' ? 'true' : 'false' ?>"
                        >
                            <?= htmlspecialchars($t('reservations.scope_mine_tab'), ENT_QUOTES, 'UTF-8') ?>
                        </button>
                    <?php endif; ?>
                    <button
                        type="button"
                        role="tab"
                        class="res-scope-tab<?= $defaultResScope === 'dorm' ? ' is-selected' : '' ?>"
                        data-res-scope="dorm"
                        aria-selected="<?= $defaultResScope === 'dorm' ? 'true' : 'false' ?>"
                    >
                        <?= htmlspecialchars($t('reservations.scope_dorm_tab'), ENT_QUOTES, 'UTF-8') ?>
                    </button>
                </div>
            <?php endif; ?>
        </div>
        <div id="res-my-reservations-list" class="res-my-grid"></div>
    </section>

    <!-- Live Occupancy of Other Campus Spaces (hydrated from DB rooms) -->
    <section class="res-live-section" aria-labelledby="res-live-heading">
        <div class="res-live-header">
            <div>
                <span class="res-live-eyebrow"><?= htmlspecialchars($t('reservations.live_eyebrow'), ENT_QUOTES, 'UTF-8') ?></span>
                <h2 id="res-live-heading" class="res-live-heading"><?= htmlspecialchars($t('reservations.live_heading'), ENT_QUOTES, 'UTF-8') ?></h2>
            </div>
            <div class="res-live-telemetry">
                <span class="res-live-dot" aria-hidden="true"></span>
                <span><?= htmlspecialchars($t('reservations.live_updated'), ENT_QUOTES, 'UTF-8') ?></span>
            </div>
        </div>

        <div class="res-live-grid" id="res-live-grid"></div>
    </section>

    <dialog
        id="res-cancel-dialog"
        class="res-confirm-dialog"
        aria-labelledby="res-cancel-dialog-title"
        aria-describedby="res-cancel-dialog-message"
    >
        <div class="res-confirm-dialog-accent" aria-hidden="true"></div>
        <div class="res-confirm-dialog-body">
            <div class="res-confirm-dialog-header">
                <span class="res-confirm-dialog-icon" aria-hidden="true">
                    <span class="ikona-mask ikona-calendar"></span>
                </span>
                <h2 id="res-cancel-dialog-title" class="res-confirm-dialog-title">
                    <?= htmlspecialchars($t('reservations.cancel_confirm_title'), ENT_QUOTES, 'UTF-8') ?>
                </h2>
            </div>
            <p id="res-cancel-dialog-message" class="res-confirm-dialog-message"></p>
            <div class="res-confirm-dialog-actions">
                <button type="button" class="res-btn-secondary res-confirm-dialog-keep" id="res-cancel-dialog-keep">
                    <?= htmlspecialchars($t('reservations.cancel_confirm_keep'), ENT_QUOTES, 'UTF-8') ?>
                </button>
                <button type="button" class="res-confirm-dialog-proceed" id="res-cancel-dialog-confirm">
                    <?= htmlspecialchars($t('reservations.cancel_confirm_proceed'), ENT_QUOTES, 'UTF-8') ?>
                </button>
            </div>
        </div>
    </dialog>
    <dialog
        id="res-rules-dialog"
        class="res-confirm-dialog res-rules-dialog"
        aria-labelledby="res-rules-dialog-title"
    >
        <div class="res-rules-dialog-accent" aria-hidden="true"></div>
        <div class="res-confirm-dialog-body">
            <div class="res-confirm-dialog-header">
                <span class="res-rules-dialog-icon" aria-hidden="true">
                    <span class="ikona-mask ikona-document"></span>
                </span>
                <h2 id="res-rules-dialog-title" class="res-confirm-dialog-title">
                    <?= htmlspecialchars($t('reservations.rules_title'), ENT_QUOTES, 'UTF-8') ?>
                </h2>
            </div>
            <div class="res-rules-dialog-scroll custom-scrollbar">
                <ul class="res-rules-list" id="res-rules-dialog-list"></ul>
            </div>
            <div class="res-confirm-dialog-actions">
                <button type="button" class="res-btn-secondary res-rules-dialog-close" id="res-rules-dialog-close">
                    <?= htmlspecialchars($t('reservations.rules_dialog_close'), ENT_QUOTES, 'UTF-8') ?>
                </button>
            </div>
        </div>
    </dialog>
</main>

<?php require __DIR__ . '/partials/footer.php'; ?>
<?php require __DIR__ . '/partials/mobile-nav.php'; ?>
