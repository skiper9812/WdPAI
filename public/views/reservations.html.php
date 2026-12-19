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
$roomDetails = is_array($initialRoomDetails ?? null) ? $initialRoomDetails : null;
$activeRoomData = is_array($roomDetails['room'] ?? null) ? $roomDetails['room'] : ($roomsList[0] ?? null);
$initialSlots = is_array($roomDetails['slots'] ?? null) ? $roomDetails['slots'] : [];
$myReservations = is_array($initialMyReservations ?? null) ? $initialMyReservations : [];
$days = is_array($dayTabs ?? null) ? $dayTabs : [];
$activeDate = is_string($todayDate ?? null) ? $todayDate : date('Y-m-d');

$dormCounts = ['DS-1' => 0, 'DS-2' => 0, 'DS-3' => 0, 'DS-4' => 0];
foreach ($roomsList as $roomItem) {
    $code = strtoupper((string) ($roomItem['dormitory_code'] ?? ''));
    if (array_key_exists($code, $dormCounts)) {
        $dormCounts[$code]++;
    }
}
$totalRoomsCount = count($roomsList);

$defaultDormCode = $activeRoomData !== null
    ? strtoupper((string) ($activeRoomData['dormitory_code'] ?? $dormCode))
    : $dormCode;
$defaultCategory = $activeRoomData !== null
    ? (string) ($activeRoomData['category'] ?? 'all')
    : 'all';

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
    [
        'id' => 'DS-1',
        'title' => 'DS-1 Rumcajs',
        'subtitle' => 'Czyżyny • Skarżyńskiego 3',
        'badge' => $t('reservations.room_count_badge', ['count' => (string) $dormCounts['DS-1']]),
        'iconClass' => 'ikona-dorm-1',
        'isYourDorm' => $dormCode === 'DS-1',
    ],
    [
        'id' => 'DS-2',
        'title' => 'DS-2 Leon',
        'subtitle' => 'Czyżyny • Skarżyńskiego 5',
        'badge' => $t('reservations.room_count_badge', ['count' => (string) $dormCounts['DS-2']]),
        'iconClass' => 'ikona-dorm-2',
        'isYourDorm' => $dormCode === 'DS-2',
    ],
    [
        'id' => 'DS-3',
        'title' => 'DS-3 Bartek',
        'subtitle' => 'Czyżyny • Skarżyńskiego 7',
        'badge' => $t('reservations.room_count_badge', ['count' => (string) $dormCounts['DS-3']]),
        'iconClass' => 'ikona-dorm-3',
        'isYourDorm' => $dormCode === 'DS-3',
    ],
    [
        'id' => 'DS-4',
        'title' => 'DS-4 Balon',
        'subtitle' => 'Czyżyny • Skarżyńskiego 9',
        'badge' => $t('reservations.room_count_badge', ['count' => (string) $dormCounts['DS-4']]),
        'iconClass' => 'ikona-dorm-4',
        'isYourDorm' => $dormCode === 'DS-4',
    ],
];

$firstAvailableSlot = null;
foreach ($initialSlots as $slotItem) {
    if (($slotItem['status'] ?? '') === 'available') {
        $firstAvailableSlot = $slotItem;
        break;
    }
}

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
    'mySectionEmpty' => $t('reservations.my_section_empty'),
    'myPinLabel' => $t('reservations.my_pin_label'),
    'btnCancelBooking' => $t('reservations.btn_cancel_booking'),
    'loadingRooms' => $t('reservations.loading_rooms'),
    'loadingSlots' => $t('reservations.loading_slots'),
    'errorNetwork' => $t('reservations.error_network'),
    'errorUnauthenticated' => $t('reservations.error_unauthenticated'),
];

$jsonFlags = JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT;
$roomsJson = json_encode($roomsList, $jsonFlags);
$roomDetailsJson = json_encode($roomDetails, $jsonFlags);
$myReservationsJson = json_encode($myReservations, $jsonFlags);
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
$activeRoomShort = $activeRoomTitle !== '' ? sprintf('%s (%s)', $activeRoomTitle, $activeRoomNumber) : '—';
?>
<?php require __DIR__ . '/partials/navigation.php'; ?>

<main
    id="main-content"
    class="reservations-page-wrapper"
    data-rooms="<?= htmlspecialchars((string) $roomsJson, ENT_QUOTES, 'UTF-8') ?>"
    data-initial-details="<?= htmlspecialchars((string) $roomDetailsJson, ENT_QUOTES, 'UTF-8') ?>"
    data-my-reservations="<?= htmlspecialchars((string) $myReservationsJson, ENT_QUOTES, 'UTF-8') ?>"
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
                        <?php if ($card['isYourDorm']): ?>
                            <span class="res-pill res-pill--crimson"><?= htmlspecialchars($t('reservations.dorm_your_badge'), ENT_QUOTES, 'UTF-8') ?></span>
                        <?php else: ?>
                            <span class="res-pill res-pill--info"><?= htmlspecialchars($card['badge'], ENT_QUOTES, 'UTF-8') ?></span>
                        <?php endif; ?>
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
            <div class="res-empty-card ui-state ui-state--empty" id="res-empty-state" role="status" aria-live="polite" hidden>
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
                            <span class="res-pill res-pill--info">
                                <?= htmlspecialchars($t('reservations.room_duration'), ENT_QUOTES, 'UTF-8') ?>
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
                        $isDisabled = $uiState === 'occupied' || $uiState === 'maintenance';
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

                <div class="res-key-notice">
                    <span class="ikona-mask ikona-key" aria-hidden="true"></span>
                    <p><?= htmlspecialchars($t('reservations.key_notice'), ENT_QUOTES, 'UTF-8') ?></p>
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

                    <div id="res-feedback" class="res-feedback" role="status" aria-live="polite" hidden></div>

                    <div class="res-form-actions">
                        <button type="submit" class="res-btn-primary" id="res-submit-btn">
                            <span class="ikona-mask ikona-check" aria-hidden="true"></span>
                            <span><?= htmlspecialchars($t('reservations.btn_confirm'), ENT_QUOTES, 'UTF-8') ?></span>
                        </button>
                        <button type="button" class="res-btn-secondary" id="res-clear-btn">
                            <?= htmlspecialchars($t('reservations.btn_clear'), ENT_QUOTES, 'UTF-8') ?>
                        </button>
                    </div>
                </form>
            </section>

            <section class="res-rules-card" aria-labelledby="res-rules-heading">
                <div class="res-rules-header">
                    <span class="ikona-mask ikona-document" aria-hidden="true"></span>
                    <h2 id="res-rules-heading" class="res-section-h2"><?= htmlspecialchars($t('reservations.rules_title'), ENT_QUOTES, 'UTF-8') ?></h2>
                </div>
                <ul class="res-rules-list">
                    <li><?= htmlspecialchars($t('reservations.rule_1'), ENT_QUOTES, 'UTF-8') ?></li>
                    <li><?= htmlspecialchars($t('reservations.rule_2'), ENT_QUOTES, 'UTF-8') ?></li>
                    <li><?= htmlspecialchars($t('reservations.rule_3'), ENT_QUOTES, 'UTF-8') ?></li>
                </ul>
            </section>
        </aside>
    </div>

    <!-- My Active Reservations (live Fetch API list + cancellation) -->
    <section class="res-my-section" id="res-my-reservations-section" aria-labelledby="res-my-heading">
        <div class="res-step-header">
            <h2 id="res-my-heading" class="res-section-h2"><?= htmlspecialchars($t('reservations.my_section_title'), ENT_QUOTES, 'UTF-8') ?></h2>
        </div>
        <div id="res-my-reservations-list" class="res-my-grid"></div>
    </section>

    <!-- Live Occupancy of Other Campus Spaces -->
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

        <div class="res-live-grid">
            <article class="res-live-card">
                <div class="res-live-card-top">
                    <span class="res-pill res-pill--info"><?= htmlspecialchars($t('reservations.live_card1_loc'), ENT_QUOTES, 'UTF-8') ?></span>
                    <span class="res-pill res-pill--success">● <?= htmlspecialchars($t('reservations.live_card1_badge'), ENT_QUOTES, 'UTF-8') ?></span>
                </div>
                <h3 class="res-live-card-title"><?= htmlspecialchars($t('reservations.live_card1_title'), ENT_QUOTES, 'UTF-8') ?></h3>
                <p class="res-live-card-desc"><?= htmlspecialchars($t('reservations.live_card1_desc'), ENT_QUOTES, 'UTF-8') ?></p>
                <div class="res-divider" aria-hidden="true"></div>
                <div class="res-live-card-footer">
                    <span class="res-live-card-note"><?= htmlspecialchars($t('reservations.live_card1_footer'), ENT_QUOTES, 'UTF-8') ?></span>
                    <button type="button" class="res-live-cta" data-jump-room="ds2-billiards">
                        <?= htmlspecialchars($t('reservations.live_card1_cta'), ENT_QUOTES, 'UTF-8') ?>
                    </button>
                </div>
            </article>

            <article class="res-live-card">
                <div class="res-live-card-top">
                    <span class="res-pill res-pill--info"><?= htmlspecialchars($t('reservations.live_card2_loc'), ENT_QUOTES, 'UTF-8') ?></span>
                    <span class="res-pill res-pill--warning">● <?= htmlspecialchars($t('reservations.live_card2_badge'), ENT_QUOTES, 'UTF-8') ?></span>
                </div>
                <h3 class="res-live-card-title"><?= htmlspecialchars($t('reservations.live_card2_title'), ENT_QUOTES, 'UTF-8') ?></h3>
                <p class="res-live-card-desc"><?= htmlspecialchars($t('reservations.live_card2_desc'), ENT_QUOTES, 'UTF-8') ?></p>
                <div class="res-divider" aria-hidden="true"></div>
                <div class="res-live-card-footer">
                    <span class="res-live-card-note"><?= htmlspecialchars($t('reservations.live_card2_footer'), ENT_QUOTES, 'UTF-8') ?></span>
                    <button type="button" class="res-live-cta" data-jump-room="ds3-boardgames">
                        <?= htmlspecialchars($t('reservations.live_card2_cta'), ENT_QUOTES, 'UTF-8') ?>
                    </button>
                </div>
            </article>

            <article class="res-live-card">
                <div class="res-live-card-top">
                    <span class="res-pill res-pill--info"><?= htmlspecialchars($t('reservations.live_card3_loc'), ENT_QUOTES, 'UTF-8') ?></span>
                    <span class="res-pill res-pill--success">● <?= htmlspecialchars($t('reservations.live_card3_badge'), ENT_QUOTES, 'UTF-8') ?></span>
                </div>
                <h3 class="res-live-card-title"><?= htmlspecialchars($t('reservations.live_card3_title'), ENT_QUOTES, 'UTF-8') ?></h3>
                <p class="res-live-card-desc"><?= htmlspecialchars($t('reservations.live_card3_desc'), ENT_QUOTES, 'UTF-8') ?></p>
                <div class="res-divider" aria-hidden="true"></div>
                <div class="res-live-card-footer">
                    <span class="res-live-card-note"><?= htmlspecialchars($t('reservations.live_card3_footer'), ENT_QUOTES, 'UTF-8') ?></span>
                    <button type="button" class="res-live-cta res-live-cta--crimson" data-jump-room="ds4-laundry-1">
                        <?= htmlspecialchars($t('reservations.live_card3_cta'), ENT_QUOTES, 'UTF-8') ?>
                    </button>
                </div>
            </article>
        </div>
    </section>
</main>

<?php require __DIR__ . '/partials/footer.php'; ?>
<?php require __DIR__ . '/partials/mobile-nav.php'; ?>
