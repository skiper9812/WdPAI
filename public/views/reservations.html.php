<?php
$user = is_array($currentUser ?? null) ? $currentUser : [];
$userFullName = trim((string) ($user['full_name'] ?? ''));
if ($userFullName === '') {
    $userFullName = $t('user.unknown');
}

$dormCode = trim((string) ($user['dormitory_code'] ?? 'DS-4'));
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
$userDormId = match (strtoupper($dormCode)) {
    'DS-1' => 'ds1',
    'DS-2' => 'ds2',
    'DS-3' => 'ds3',
    default => 'ds4',
};

$days = [
    ['id' => 'today', 'label' => $t('reservations.day_today')],
    ['id' => 'fri', 'label' => $t('reservations.day_fri')],
    ['id' => 'sat', 'label' => $t('reservations.day_sat')],
    ['id' => 'sun', 'label' => $t('reservations.day_sun')],
    ['id' => 'mon', 'label' => $t('reservations.day_mon')],
];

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
        'badge' => $t('reservations.dorm_all_count'),
        'iconClass' => 'ikona-dorm-all',
        'isYourDorm' => false,
    ],
    [
        'id' => 'ds1',
        'title' => 'DS-1 Rumcajs',
        'subtitle' => 'Czyżyny • Skarżyńskiego 3',
        'badge' => $t('reservations.dorm_count_4'),
        'iconClass' => 'ikona-dorm-1',
        'isYourDorm' => $userDormId === 'ds1',
    ],
    [
        'id' => 'ds2',
        'title' => 'DS-2 Leon',
        'subtitle' => 'Czyżyny • Skarżyńskiego 5',
        'badge' => $t('reservations.dorm_count_5'),
        'iconClass' => 'ikona-dorm-2',
        'isYourDorm' => $userDormId === 'ds2',
    ],
    [
        'id' => 'ds3',
        'title' => 'DS-3 Bartek',
        'subtitle' => 'Czyżyny • Skarżyńskiego 7',
        'badge' => $t('reservations.dorm_count_5'),
        'iconClass' => 'ikona-dorm-3',
        'isYourDorm' => $userDormId === 'ds3',
    ],
    [
        'id' => 'ds4',
        'title' => 'DS-4 Balon',
        'subtitle' => 'Czyżyny • Skarżyńskiego 9',
        'badge' => $t('reservations.dorm_count_4'),
        'iconClass' => 'ikona-dorm-4',
        'isYourDorm' => $userDormId === 'ds4',
    ],
];

$initialCatalog = [
    [
        'id' => 'ds4-tabletennis',
        'dormId' => 'ds4',
        'dormName' => 'DS-4 Balon',
        'category' => 'tabletennis',
        'number' => '0.14',
        'floor' => 'Parter (skrzydło B)',
        'title' => $t('rooms.tabletennis_title'),
        'shortTitle' => 'Ping-Pong (0.14, Parter)',
        'description' => $t('rooms.tabletennis_desc'),
        'capacity' => 8,
        'image' => '/img/room-tabletennis.jpg',
        'hours' => $t('reservations.room_hours_badge'),
    ],
    [
        'id' => 'ds4-study',
        'dormId' => 'ds4',
        'dormName' => 'DS-4 Balon',
        'category' => 'study',
        'number' => '1.12',
        'floor' => 'I piętro',
        'title' => $t('rooms.coworking_title'),
        'shortTitle' => 'Cicha nauka (1.12, I p.)',
        'description' => $t('rooms.coworking_desc'),
        'capacity' => 12,
        'image' => '/img/room-coworking.jpg',
        'hours' => $t('reservations.room_hours_badge'),
    ],
    [
        'id' => 'ds2-billiards',
        'dormId' => 'ds2',
        'dormName' => 'DS-2 Leon',
        'category' => 'billiards',
        'number' => '008',
        'floor' => 'Parter',
        'title' => $t('reservations.live_card1_title'),
        'shortTitle' => 'Bilard (008, Parter)',
        'description' => $t('rooms.billiards_desc'),
        'capacity' => 10,
        'image' => '/img/room-billiards.jpg',
        'hours' => $t('reservations.room_hours_badge'),
    ],
    [
        'id' => 'ds3-boardgames',
        'dormId' => 'ds3',
        'dormName' => 'DS-3 Bartek',
        'category' => 'boardgames',
        'number' => '102',
        'floor' => 'I piętro',
        'title' => $t('reservations.live_card2_title'),
        'shortTitle' => 'Gry planszowe (102, I p.)',
        'description' => $t('rooms.boardgames_desc'),
        'capacity' => 12,
        'image' => '/img/room-boardgames.jpg',
        'hours' => $t('reservations.room_hours_badge'),
    ],
    [
        'id' => 'ds1-cinema',
        'dormId' => 'ds1',
        'dormName' => 'DS-1 Rumcajs',
        'category' => 'cinema',
        'number' => '0.11',
        'floor' => 'Parter',
        'title' => $t('rooms.cinema_title'),
        'shortTitle' => 'Sala TV (0.11, Parter)',
        'description' => $t('rooms.cinema_desc'),
        'capacity' => 16,
        'image' => '/img/room-cinema.jpg',
        'hours' => $t('reservations.room_hours_badge'),
    ],
    [
        'id' => 'ds1-study',
        'dormId' => 'ds1',
        'dormName' => 'DS-1 Rumcajs',
        'category' => 'study',
        'number' => '2.04',
        'floor' => 'II piętro',
        'title' => $t('rooms.coworking_title'),
        'shortTitle' => 'Cicha nauka (2.04, II p.)',
        'description' => $t('rooms.coworking_desc'),
        'capacity' => 14,
        'image' => '/img/room-coworking.jpg',
        'hours' => $t('reservations.room_hours_badge'),
    ],
    [
        'id' => 'ds2-chillout',
        'dormId' => 'ds2',
        'dormName' => 'DS-2 Leon',
        'category' => 'chillout',
        'number' => '1.08',
        'floor' => 'I piętro',
        'title' => $t('reservations.cat_chillout'),
        'shortTitle' => 'Chillout (1.08, I p.)',
        'description' => $t('rooms.cinema_desc'),
        'capacity' => 10,
        'image' => '/img/room-cinema.jpg',
        'hours' => $t('reservations.room_hours_badge'),
    ],
];

$laundryDormMap = [
    'ds1' => 'DS-1 Rumcajs',
    'ds2' => 'DS-2 Leon',
    'ds3' => 'DS-3 Bartek',
    'ds4' => 'DS-4 Balon',
];
foreach ($laundryDormMap as $laundryDormId => $laundryDormName) {
    for ($i = 1; $i <= 10; $i++) {
        $padNum = str_pad((string) $i, 2, '0', STR_PAD_LEFT);
        $roomCode = '-1.' . $padNum;
        $availabilityStatus = 'available';
        if (($laundryDormId === 'ds4' && $i === 2) || ($laundryDormId === 'ds2' && $i === 3) || ($laundryDormId === 'ds3' && $i === 5)) {
            $availabilityStatus = 'maintenance';
        } elseif (($laundryDormId === 'ds4' && $i === 4) || ($laundryDormId === 'ds1' && $i === 2)) {
            $availabilityStatus = 'full';
        }

        $initialCatalog[] = [
            'id' => $laundryDormId . '-laundry-' . $i,
            'dormId' => $laundryDormId,
            'dormName' => $laundryDormName,
            'category' => 'laundry',
            'number' => $roomCode,
            'floor' => 'Przyziemie',
            'title' => $t('reservations.laundry_room_title', ['num' => (string) $i, 'dorm' => $laundryDormName]),
            'shortTitle' => $t('reservations.laundry_short_title', ['num' => (string) $i, 'code' => $roomCode]),
            'description' => $t('rooms.laundry_desc'),
            'capacity' => 4,
            'image' => '/img/room-laundry.jpg',
            'hours' => $t('reservations.room_hours_badge'),
            'availabilityStatus' => $availabilityStatus,
        ];
    }
}

$slots = [
    ['id' => '08:00-10:00', 'time' => '08:00 - 10:00', 'state' => 'available', 'sub' => $t('reservations.slot_click_to_select')],
    ['id' => '10:00-12:00', 'time' => '10:00 - 12:00', 'state' => 'occupied', 'sub' => $t('reservations.slot_occupied_by', ['room' => 'Pokój 214'])],
    ['id' => '12:00-14:00', 'time' => '12:00 - 14:00', 'state' => 'available', 'sub' => $t('reservations.slot_click_to_select')],
    ['id' => '14:00-16:00', 'time' => '14:00 - 16:00', 'state' => 'maintenance', 'sub' => $t('reservations.slot_maintenance_desc')],
    ['id' => '16:00-18:00', 'time' => '16:00 - 18:00', 'state' => 'selected', 'sub' => $t('reservations.slot_selected_desc')],
    ['id' => '18:00-20:00', 'time' => '18:00 - 20:00', 'state' => 'available', 'sub' => $t('reservations.slot_click_to_select')],
    ['id' => '20:00-22:00', 'time' => '20:00 - 22:00', 'state' => 'occupied', 'sub' => $t('reservations.slot_occupied_by', ['room' => 'Pokój 108'])],
    ['id' => '22:00-24:00', 'time' => '22:00 - 24:00', 'state' => 'available', 'sub' => $t('reservations.slot_quiet_hours')],
];

$i18nPayload = [
    'capacityTpl' => $t('reservations.room_capacity'),
    'slotAvailable' => $t('reservations.slot_available'),
    'slotSelectedBadge' => $t('reservations.slot_selected_badge'),
    'slotSelectedDesc' => $t('reservations.slot_selected_desc'),
    'slotClickToSelect' => $t('reservations.slot_click_to_select'),
    'slotBookedMockDesc' => $t('reservations.slot_booked_mock_desc'),
    'slotOccupied' => $t('reservations.slot_occupied'),
    'slotMaintenance' => $t('reservations.slot_maintenance'),
    'slotNone' => $t('reservations.detail_slot_none'),
    'durationNone' => $t('reservations.detail_duration_none'),
    'durationValue' => $t('reservations.detail_duration_value'),
    'errSelectSlot' => $t('reservations.error_select_slot'),
    'errAcceptTerms' => $t('reservations.error_accept_terms'),
    'mockSubmitted' => $t('reservations.mock_submitted_notice'),
    'mockCleared' => $t('reservations.mock_cleared_notice'),
    'matchingRoomsTpl' => $t('reservations.matching_rooms_heading'),
    'roomStatusFull' => $t('reservations.room_status_full'),
    'roomStatusMaintenance' => $t('reservations.room_status_maintenance'),
];

$catalogJson = json_encode($initialCatalog, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT);
$i18nJson = json_encode($i18nPayload, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT);
?>
<?php require __DIR__ . '/partials/navigation.php'; ?>

<main
    id="main-content"
    class="reservations-page-wrapper"
    data-rooms="<?= htmlspecialchars((string) $catalogJson, ENT_QUOTES, 'UTF-8') ?>"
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
            <span class="res-step-meta"><?= htmlspecialchars($t('reservations.step1_total'), ENT_QUOTES, 'UTF-8') ?></span>
        </div>

        <div class="res-dorm-grid" role="group" aria-label="<?= htmlspecialchars($t('reservations.step1_heading'), ENT_QUOTES, 'UTF-8') ?>">
            <?php foreach ($dormCards as $card): ?>
                <?php $isSelected = $card['id'] === 'ds4'; ?>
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
                <?php $isActiveCat = $category['id'] === 'tabletennis'; ?>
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
            <article class="res-room-card" id="res-room-card">
                <div class="res-room-accent" aria-hidden="true"></div>
                <div class="res-room-content">
                    <div class="res-room-photo-wrap">
                        <img
                            id="res-room-image"
                            src="/img/room-tabletennis.jpg"
                            alt="<?= htmlspecialchars($t('rooms.tabletennis_title'), ENT_QUOTES, 'UTF-8') ?>"
                            class="res-room-photo"
                        />
                        <span class="res-room-badge-number" id="res-room-number">Sala 0.14</span>
                        <span class="res-room-badge-floor" id="res-room-floor">Parter (skrzydło B)</span>
                    </div>

                    <div class="res-room-info">
                        <div class="res-room-meta-row">
                            <span class="res-room-dorm-tag" id="res-room-dorm-tag">DS-4 BALON</span>
                            <span class="res-room-free-note">• <?= htmlspecialchars($t('reservations.room_free_residents'), ENT_QUOTES, 'UTF-8') ?></span>
                            <span class="res-pill res-pill--success">
                                <span aria-hidden="true">●</span>
                                <span id="res-room-hours"><?= htmlspecialchars($t('reservations.room_hours_badge'), ENT_QUOTES, 'UTF-8') ?></span>
                            </span>
                        </div>

                        <h2 class="res-room-title" id="res-room-title"><?= htmlspecialchars($t('rooms.tabletennis_title'), ENT_QUOTES, 'UTF-8') ?></h2>
                        <p class="res-room-desc" id="res-room-desc"><?= htmlspecialchars($t('rooms.tabletennis_desc'), ENT_QUOTES, 'UTF-8') ?></p>

                        <div class="res-divider" aria-hidden="true"></div>

                        <div class="res-room-params">
                            <span class="res-pill res-pill--info" id="res-room-capacity">
                                <?= htmlspecialchars($t('reservations.room_capacity', ['max' => '8']), ENT_QUOTES, 'UTF-8') ?>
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
            <section class="res-schedule-card" id="res-schedule-card" aria-labelledby="res-schedule-heading">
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
                    <?php foreach ($slots as $slot): ?>
                        <?php
                        $state = $slot['state'];
                        $isDisabled = ($state === 'occupied' || $state === 'maintenance');
                        $isSelectedSlot = ($state === 'selected');
                        $badgeText = match ($state) {
                            'selected' => $t('reservations.slot_selected_badge'),
                            'occupied' => $t('reservations.slot_occupied'),
                            'maintenance' => $t('reservations.slot_maintenance'),
                            default => $t('reservations.slot_available'),
                        };
                        ?>
                        <button
                            type="button"
                            class="res-slot-card res-slot-card--<?= htmlspecialchars($state, ENT_QUOTES, 'UTF-8') ?>"
                            data-slot-id="<?= htmlspecialchars($slot['id'], ENT_QUOTES, 'UTF-8') ?>"
                            data-slot-time="<?= htmlspecialchars($slot['time'], ENT_QUOTES, 'UTF-8') ?>"
                            data-slot-default-state="<?= htmlspecialchars($state, ENT_QUOTES, 'UTF-8') ?>"
                            data-slot-default-sub="<?= htmlspecialchars($slot['sub'], ENT_QUOTES, 'UTF-8') ?>"
                            aria-pressed="<?= $isSelectedSlot ? 'true' : 'false' ?>"
                            <?= $isDisabled ? 'disabled aria-disabled="true"' : '' ?>
                        >
                            <div class="res-slot-top">
                                <span class="res-slot-time"><?= htmlspecialchars($slot['time'], ENT_QUOTES, 'UTF-8') ?></span>
                                <span class="res-slot-state-icon" aria-hidden="true">
                                    <?php if ($state === 'occupied'): ?>
                                        <span class="ikona-mask ikona-lock"></span>
                                    <?php elseif ($state === 'maintenance'): ?>
                                        <span class="ikona-mask ikona-broom"></span>
                                    <?php elseif ($state === 'selected'): ?>
                                        <span class="ikona-mask ikona-check"></span>
                                    <?php else: ?>
                                        <span class="ikona-mask ikona-plus"></span>
                                    <?php endif; ?>
                                </span>
                            </div>
                            <div class="res-slot-bottom">
                                <span class="res-slot-badge"><?= htmlspecialchars($badgeText, ENT_QUOTES, 'UTF-8') ?></span>
                                <span class="res-slot-sub"><?= htmlspecialchars($slot['sub'], ENT_QUOTES, 'UTF-8') ?></span>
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
                            <span class="res-summary-value" id="res-summary-dorm">DS-4 Balon</span>
                        </div>
                        <div class="res-summary-row">
                            <span class="res-summary-label"><?= htmlspecialchars($t('reservations.detail_room'), ENT_QUOTES, 'UTF-8') ?></span>
                            <span class="res-summary-value" id="res-summary-room">Ping-Pong (0.14, Parter)</span>
                        </div>
                        <div class="res-summary-row">
                            <span class="res-summary-label"><?= htmlspecialchars($t('reservations.detail_slot'), ENT_QUOTES, 'UTF-8') ?></span>
                            <span class="res-summary-slot" id="res-summary-slot"><?= htmlspecialchars($t('reservations.day_today'), ENT_QUOTES, 'UTF-8') ?> • 16:00 - 18:00</span>
                        </div>
                        <div class="res-summary-row">
                            <span class="res-summary-label"><?= htmlspecialchars($t('reservations.detail_duration'), ENT_QUOTES, 'UTF-8') ?></span>
                            <span class="res-pill res-pill--success" id="res-summary-duration"><?= htmlspecialchars($t('reservations.detail_duration_value'), ENT_QUOTES, 'UTF-8') ?></span>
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
                                maxlength="120"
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
