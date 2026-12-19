<?php
$user = is_array($currentUser ?? null) ? $currentUser : [];
$userFullName = trim((string) ($user['full_name'] ?? ''));
if ($userFullName === '') {
    $userFullName = $t('user.unknown');
}

$dormCode = trim((string) ($user['dormitory_code'] ?? ''));
$dormName = trim((string) ($user['dormitory_name'] ?? ''));
$dormLabel = trim((string) ($user['dormitory_label'] ?? trim($dormCode . ' ' . $dormName)));
if ($dormLabel === '') {
    $dormLabel = 'DS';
}

$roomLabel = trim((string) ($user['room_label'] ?? ''));

$dutyDescription = $roomLabel !== ''
    ? $t('schedule.duty_description_room', ['room' => $roomLabel, 'name' => $userFullName])
    : $t('schedule.duty_description_no_room', ['name' => $userFullName]);
?>
<section class="card-box interactive-resident">
    <div class="section-header">
        <div class="section-title-group">
            <div class="section-title-row">
                <span class="ikona-mask ikona-calendar section-head-icon" aria-hidden="true"></span>
                <h2 class="section-heading"><?= htmlspecialchars($t('schedule.heading'), ENT_QUOTES, 'UTF-8') ?></h2>
            </div>
            <p class="section-description"><?= htmlspecialchars($t('schedule.description'), ENT_QUOTES, 'UTF-8') ?></p>
        </div>
        <button type="button" class="btn-add-reservation desktop-only">
            <span class="ikona-mask ikona-plus" aria-hidden="true"></span>
            <span><?= htmlspecialchars($t('schedule.new_booking'), ENT_QUOTES, 'UTF-8') ?></span>
        </button>
    </div>

    <div class="filter-pills-row">
        <button type="button" class="filter-pill active"><?= htmlspecialchars($t('schedule.filter_all'), ENT_QUOTES, 'UTF-8') ?></button>
        <button type="button" class="filter-pill"><?= htmlspecialchars($t('schedule.filter_mine'), ENT_QUOTES, 'UTF-8') ?></button>
        <button type="button" class="filter-pill"><?= htmlspecialchars($t('schedule.filter_laundry'), ENT_QUOTES, 'UTF-8') ?></button>
        <button type="button" class="filter-pill"><?= htmlspecialchars($t('schedule.filter_recreation'), ENT_QUOTES, 'UTF-8') ?></button>
        <button type="button" class="filter-pill"><?= htmlspecialchars($t('schedule.filter_duties'), ENT_QUOTES, 'UTF-8') ?></button>
    </div>

    <div class="weekly-calendar-grid">
        <div class="calendar-day-col day-past">
            <span class="cal-day-name"><?= htmlspecialchars($t('schedule.day_mon'), ENT_QUOTES, 'UTF-8') ?></span>
            <span class="cal-day-num">24</span>
            <span class="cal-dot dot-empty" aria-hidden="true"></span>
        </div>
        <div class="calendar-day-col day-past">
            <span class="cal-day-name"><?= htmlspecialchars($t('schedule.day_tue'), ENT_QUOTES, 'UTF-8') ?></span>
            <span class="cal-day-num">25</span>
            <span class="cal-dot dot-empty" aria-hidden="true"></span>
        </div>
        <div class="calendar-day-col day-today">
            <span class="cal-day-name cal-today-name"><?= htmlspecialchars($t('schedule.day_wed'), ENT_QUOTES, 'UTF-8') ?><span class="desktop-only"><?= htmlspecialchars($t('schedule.day_today_badge'), ENT_QUOTES, 'UTF-8') ?></span></span>
            <span class="cal-day-num cal-today-num">26</span>
            <span class="cal-dot dot-coral" aria-hidden="true"></span>
        </div>
        <div class="calendar-day-col day-future">
            <span class="cal-day-name"><?= htmlspecialchars($t('schedule.day_thu'), ENT_QUOTES, 'UTF-8') ?></span>
            <span class="cal-day-num">27</span>
            <span class="cal-dot dot-white" aria-hidden="true"></span>
        </div>
        <div class="calendar-day-col day-future">
            <span class="cal-day-name"><?= htmlspecialchars($t('schedule.day_fri'), ENT_QUOTES, 'UTF-8') ?></span>
            <span class="cal-day-num">28</span>
            <span class="cal-dot dot-white" aria-hidden="true"></span>
        </div>
        <div class="calendar-day-col day-weekend">
            <span class="cal-day-name cal-weekend-name"><?= htmlspecialchars($t('schedule.day_sat'), ENT_QUOTES, 'UTF-8') ?></span>
            <span class="cal-day-num">29</span>
            <span class="cal-dot dot-crimson" aria-hidden="true"></span>
        </div>
        <div class="calendar-day-col day-weekend">
            <span class="cal-day-name cal-weekend-name"><?= htmlspecialchars($t('schedule.day_sun'), ENT_QUOTES, 'UTF-8') ?></span>
            <span class="cal-day-num">30</span>
            <span class="cal-dot dot-empty" aria-hidden="true"></span>
        </div>
    </div>

    <div class="agenda-items-container">
        <article class="agenda-item-card">
            <div class="agenda-time-badge">
                <span class="ikona-mask ikona-washing-machine mobile-only" aria-hidden="true"></span>
                <span class="time-badge-day"><?= htmlspecialchars($t('schedule.today_short'), ENT_QUOTES, 'UTF-8') ?><span class="mobile-only"> • 26.03</span></span>
                <span class="time-badge-hour">16:00</span>
            </div>
            <div class="agenda-details">
                <div class="agenda-meta">
                    <span class="status-pill status-pill-confirmed">
                        <span class="pill-dot" aria-hidden="true"></span>
                        <?= htmlspecialchars($t('schedule.status_confirmed'), ENT_QUOTES, 'UTF-8') ?>
                    </span>
                    <span class="agenda-duration"><?= htmlspecialchars($t('schedule.duration_2h'), ENT_QUOTES, 'UTF-8') ?></span>
                </div>
                <h3 class="agenda-title"><?= htmlspecialchars($t('schedule.item_laundry_title'), ENT_QUOTES, 'UTF-8') ?></h3>
                <div class="agenda-location">
                    <span class="ikona-mask ikona-house loc-icon desktop-only" aria-hidden="true"></span>
                    <span><?= htmlspecialchars($t('schedule.item_laundry_location', ['dorm' => $dormLabel]), ENT_QUOTES, 'UTF-8') ?></span>
                </div>
            </div>
            <div class="agenda-action-col">
                <div class="key-box">
                    <span class="key-box-label"><?= htmlspecialchars($t('schedule.key_box_label'), ENT_QUOTES, 'UTF-8') ?></span>
                    <span class="key-box-pin">#4921</span>
                </div>
                <button type="button" class="btn-action-small"><?= htmlspecialchars($t('schedule.btn_manage'), ENT_QUOTES, 'UTF-8') ?></button>
            </div>
        </article>

        <article class="agenda-item-card">
            <div class="agenda-time-badge">
                <span class="ikona-mask ikona-key mobile-only" aria-hidden="true"></span>
                <span class="time-badge-day"><?= htmlspecialchars($t('schedule.thu_short'), ENT_QUOTES, 'UTF-8') ?><span class="mobile-only"> • 27.03</span></span>
                <span class="time-badge-hour">19:00</span>
            </div>
            <div class="agenda-details">
                <div class="agenda-meta">
                    <span class="status-pill status-pill-shared"><?= htmlspecialchars($t('schedule.status_shared'), ENT_QUOTES, 'UTF-8') ?></span>
                    <span class="agenda-duration">19:00 – 21:00</span>
                </div>
                <h3 class="agenda-title"><?= htmlspecialchars($t('schedule.item_billiards_title'), ENT_QUOTES, 'UTF-8') ?></h3>
                <div class="agenda-location">
                    <span class="ikona-mask ikona-house loc-icon desktop-only" aria-hidden="true"></span>
                    <span><?= htmlspecialchars($t('schedule.item_billiards_location_prefix'), ENT_QUOTES, 'UTF-8') ?> <strong class="text-blue"><?= htmlspecialchars($t('schedule.item_billiards_co_booker'), ENT_QUOTES, 'UTF-8') ?></strong></span>
                </div>
            </div>
            <div class="agenda-action-col">
                <div class="key-info-badge"><?= htmlspecialchars($t('schedule.key_porter_ds2'), ENT_QUOTES, 'UTF-8') ?></div>
                <button type="button" class="btn-action-small"><?= htmlspecialchars($t('schedule.btn_details'), ENT_QUOTES, 'UTF-8') ?></button>
            </div>
        </article>

        <article class="agenda-item-card">
            <div class="agenda-time-badge">
                <span class="ikona-mask ikona-dice mobile-only" aria-hidden="true"></span>
                <span class="time-badge-day"><?= htmlspecialchars($t('schedule.fri_short'), ENT_QUOTES, 'UTF-8') ?><span class="mobile-only"> • 28.03</span></span>
                <span class="time-badge-hour">18:00</span>
            </div>
            <div class="agenda-details">
                <div class="agenda-meta">
                    <span class="status-pill status-pill-host"><?= htmlspecialchars($t('schedule.status_host'), ENT_QUOTES, 'UTF-8') ?></span>
                    <span class="agenda-duration"><?= htmlspecialchars($t('schedule.duration_4h'), ENT_QUOTES, 'UTF-8') ?></span>
                </div>
                <h3 class="agenda-title"><?= htmlspecialchars($t('schedule.item_boardgames_title'), ENT_QUOTES, 'UTF-8') ?></h3>
                <div class="agenda-location">
                    <span class="ikona-mask ikona-house loc-icon desktop-only" aria-hidden="true"></span>
                    <span><?= htmlspecialchars($t('schedule.item_boardgames_location'), ENT_QUOTES, 'UTF-8') ?></span>
                </div>
            </div>
            <div class="agenda-action-col multi-btn">
                <button type="button" class="btn-action-cancel"><?= htmlspecialchars($t('schedule.btn_cancel'), ENT_QUOTES, 'UTF-8') ?></button>
                <button type="button" class="btn-action-small"><?= htmlspecialchars($t('schedule.btn_invite_guests'), ENT_QUOTES, 'UTF-8') ?></button>
            </div>
        </article>

        <article class="duty-card-box">
            <div class="duty-icon-badge" aria-hidden="true">
                <span class="ikona-mask ikona-broom duty-icon"></span>
            </div>
            <div class="duty-details">
                <div class="duty-meta">
                    <span class="status-pill status-pill-duty"><?= htmlspecialchars($t('schedule.status_duty'), ENT_QUOTES, 'UTF-8') ?></span>
                    <span class="duty-when"><?= htmlspecialchars($t('schedule.duty_when'), ENT_QUOTES, 'UTF-8') ?></span>
                </div>
                <h3 class="duty-title"><?= htmlspecialchars($t('schedule.duty_title'), ENT_QUOTES, 'UTF-8') ?></h3>
                <p class="duty-description"><?= htmlspecialchars($dutyDescription, ENT_QUOTES, 'UTF-8') ?></p>
            </div>
            <button type="button" class="btn-action-duty"><?= htmlspecialchars($t('schedule.btn_confirm_duty'), ENT_QUOTES, 'UTF-8') ?></button>
        </article>
    </div>

    <button type="button" class="btn-mobile-new-res mobile-only">
        <span class="ikona-mask ikona-plus" aria-hidden="true"></span>
        <span><?= htmlspecialchars($t('schedule.new_booking'), ENT_QUOTES, 'UTF-8') ?></span>
    </button>
</section>
