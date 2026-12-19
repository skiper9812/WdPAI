<?php
$user = is_array($currentUser ?? null) ? $currentUser : [];
$dormCode = trim((string) ($user['dormitory_code'] ?? ''));
$dormName = trim((string) ($user['dormitory_name'] ?? ''));
$dormLabel = trim((string) ($user['dormitory_label'] ?? trim($dormCode . ' ' . $dormName)));
$campus = trim((string) ($user['dormitory_campus'] ?? 'Czyżyny'));
if ($campus === '') {
    $campus = 'Czyżyny';
}

$roomLabel = trim((string) ($user['room_label'] ?? ''));

$dormShort = $dormCode !== '' ? $dormCode : 'DS';
$dormNameOrCode = $dormName !== '' ? $dormName : $dormShort;
$dormDisplayTitle = $dormCode !== '' && $dormName !== ''
    ? $dormCode . ' „' . $dormName . '”'
    : ($dormLabel !== '' ? $dormLabel : 'DS');
$councilSlug = strtolower(str_replace('-', '', $dormShort));
?>
<aside class="right-column">
    <section class="card-box sidebar-block">
        <div class="sidebar-header">
            <span class="ikona-mask ikona-telephone-ring sidebar-header-icon" aria-hidden="true"></span>
            <h2 class="sidebar-title"><?= htmlspecialchars($t('sidebar.porter_heading', ['dorm' => $dormShort]), ENT_QUOTES, 'UTF-8') ?></h2>
        </div>

        <div class="portiernia-card">
            <div class="portiernia-call-icon" aria-hidden="true">
                <span class="ikona-mask ikona-telephone-ring"></span>
            </div>
            <div class="portiernia-info">
                <div class="portiernia-title"><?= htmlspecialchars($t('sidebar.porter_duty_title', ['name' => $dormNameOrCode]), ENT_QUOTES, 'UTF-8') ?></div>
                <div class="portiernia-status">
                    <span class="portiernia-dot" aria-hidden="true"></span>
                    <span class="portiernia-status-text"><?= htmlspecialchars($t('sidebar.porter_open'), ENT_QUOTES, 'UTF-8') ?></span>
                </div>
                <div class="portiernia-phones">
                    <span class="phone-label"><?= htmlspecialchars($t('sidebar.phone_internal'), ENT_QUOTES, 'UTF-8') ?></span> <span class="phone-val">1486</span>
                    <span class="phone-sep" aria-hidden="true">|</span>
                    <span class="phone-label"><?= htmlspecialchars($t('sidebar.phone_external'), ENT_QUOTES, 'UTF-8') ?></span> <span class="phone-val">12 628 35 44</span>
                </div>
            </div>
        </div>

        <dl class="admin-details-list">
            <div class="admin-detail-item">
                <dt class="admin-label"><?= htmlspecialchars($t('sidebar.manager_label'), ENT_QUOTES, 'UTF-8') ?></dt>
                <dd class="admin-value">mgr inż. Jan Kowalski</dd>
            </div>
            <div class="admin-detail-item">
                <dt class="admin-label"><?= htmlspecialchars($t('sidebar.office_label'), ENT_QUOTES, 'UTF-8') ?></dt>
                <dd class="admin-value"><?= htmlspecialchars($t('sidebar.office_value'), ENT_QUOTES, 'UTF-8') ?></dd>
            </div>
            <div class="admin-detail-item">
                <dt class="admin-label"><?= htmlspecialchars($t('sidebar.council_label'), ENT_QUOTES, 'UTF-8') ?></dt>
                <dd class="admin-value"><?= htmlspecialchars($t('sidebar.council_room'), ENT_QUOTES, 'UTF-8') ?><br><span class="admin-email">(<?= htmlspecialchars($councilSlug, ENT_QUOTES, 'UTF-8') ?>.rada@samorzad.pk.edu.pl)</span></dd>
            </div>
        </dl>

        <div class="sidebar-buttons-row">
            <button type="button" class="btn-sidebar-primary">
                <span class="ikona-mask ikona-telephone-ring" aria-hidden="true"></span>
                <span><?= htmlspecialchars($t('sidebar.btn_call_porter'), ENT_QUOTES, 'UTF-8') ?></span>
            </button>
            <button type="button" class="btn-sidebar-secondary">
                <span class="ikona-mask ikona-user-plus mobile-only" aria-hidden="true"></span>
                <span><?= htmlspecialchars($t('sidebar.btn_register_guest'), ENT_QUOTES, 'UTF-8') ?></span>
            </button>
        </div>
    </section>

    <section class="card-box sidebar-block">
        <div class="sidebar-header">
            <span class="ikona-mask ikona-announcement sidebar-header-icon" aria-hidden="true"></span>
            <h2 class="sidebar-title"><?= htmlspecialchars($t('sidebar.announcements_heading'), ENT_QUOTES, 'UTF-8') ?></h2>
            <span class="sidebar-alert-dot" aria-hidden="true"></span>
        </div>

        <div class="announcements-list">
            <article class="announcement-card">
                <div class="announcement-meta">
                    <span class="announcement-tag"><?= htmlspecialchars($t('sidebar.ann1_tag', ['dorm' => $dormShort]), ENT_QUOTES, 'UTF-8') ?></span>
                    <span class="announcement-date"><?= htmlspecialchars($t('sidebar.ann1_date'), ENT_QUOTES, 'UTF-8') ?></span>
                </div>
                <h3 class="announcement-heading"><?= htmlspecialchars($t('sidebar.ann1_title', ['dorm' => $dormLabel !== '' ? $dormLabel : $dormShort]), ENT_QUOTES, 'UTF-8') ?></h3>
                <p class="announcement-excerpt"><?= htmlspecialchars($t('sidebar.ann1_excerpt'), ENT_QUOTES, 'UTF-8') ?></p>
            </article>

            <article class="announcement-card">
                <div class="announcement-meta">
                    <span class="announcement-tag"><?= htmlspecialchars($t('sidebar.ann2_tag'), ENT_QUOTES, 'UTF-8') ?></span>
                    <span class="announcement-date">22.03.2025</span>
                </div>
                <h3 class="announcement-heading"><?= htmlspecialchars($t('sidebar.ann2_title'), ENT_QUOTES, 'UTF-8') ?></h3>
                <p class="announcement-excerpt"><?= htmlspecialchars($t('sidebar.ann2_excerpt'), ENT_QUOTES, 'UTF-8') ?></p>
            </article>
        </div>

        <a href="/announcements" class="sidebar-more-link">
            <span><?= htmlspecialchars($t('sidebar.all_announcements'), ENT_QUOTES, 'UTF-8') ?></span>
            <span class="ikona-mask ikona-chevron-right" aria-hidden="true"></span>
        </a>
    </section>

    <section class="card-box sidebar-block ds-card-highlight desktop-only">
        <div class="ds-card-badge-row">
            <span class="ikona-mask ikona-dorm" aria-hidden="true"></span>
            <span class="ds-card-badge-text"><?= htmlspecialchars($t('sidebar.your_dorm_badge'), ENT_QUOTES, 'UTF-8') ?></span>
        </div>
        <h2 class="ds-card-name"><?= htmlspecialchars($dormDisplayTitle, ENT_QUOTES, 'UTF-8') ?></h2>
        <p class="ds-card-sub"><?= htmlspecialchars($t('sidebar.your_dorm_sub', ['campus' => $campus]), ENT_QUOTES, 'UTF-8') ?></p>

        <div class="ds-card-photo-box">
            <img class="ds-card-photo" src="/img/ds4-balon.jpg" alt="<?= htmlspecialchars($dormLabel !== '' ? $dormLabel : $dormShort, ENT_QUOTES, 'UTF-8') ?>" />
            <div class="ds-photo-overlay">
                <span class="ds-footer-text"><?= htmlspecialchars($t('sidebar.your_dorm_manager'), ENT_QUOTES, 'UTF-8') ?></span>
                <?php if ($roomLabel !== ''): ?>
                    <span class="room-number-pill"><?= htmlspecialchars($roomLabel, ENT_QUOTES, 'UTF-8') ?></span>
                <?php endif; ?>
            </div>
        </div>

        <div class="ds-card-status-bar">
            <span class="ds-status-label"><?= htmlspecialchars($t('sidebar.booking_status_label'), ENT_QUOTES, 'UTF-8') ?></span>
            <span class="status-pill status-pill-confirmed"><?= htmlspecialchars($t('sidebar.booking_status_accepted'), ENT_QUOTES, 'UTF-8') ?></span>
        </div>
    </section>

    <section class="card-box sidebar-block desktop-only">
        <div class="sidebar-header">
            <span class="ikona-mask ikona-document sidebar-header-icon" aria-hidden="true"></span>
            <h2 class="sidebar-title"><?= htmlspecialchars($t('sidebar.documents_heading'), ENT_QUOTES, 'UTF-8') ?></h2>
        </div>

        <ul class="documents-links-list">
            <li><a href="#" class="doc-link"><?= htmlspecialchars($t('sidebar.doc_regulations'), ENT_QUOTES, 'UTF-8') ?></a></li>
            <li><a href="#" class="doc-link"><?= htmlspecialchars($t('sidebar.doc_quiet_hours'), ENT_QUOTES, 'UTF-8') ?></a></li>
            <li><a href="#" class="doc-link"><?= htmlspecialchars($t('sidebar.doc_fees'), ENT_QUOTES, 'UTF-8') ?></a></li>
            <li><a href="#" class="doc-link"><?= htmlspecialchars($t('sidebar.doc_safety'), ENT_QUOTES, 'UTF-8') ?></a></li>
            <li><a href="#" class="doc-link"><?= htmlspecialchars($t('sidebar.doc_council', ['dorm' => $dormShort]), ENT_QUOTES, 'UTF-8') ?></a></li>
        </ul>
    </section>
</aside>
