<?php
$user = is_array($currentUser ?? null) ? $currentUser : [];
$firstName = trim((string) ($user['first_name'] ?? ''));
if ($firstName === '') {
    $fullName = trim((string) ($user['full_name'] ?? ''));
    $parts = preg_split('/\s+/u', $fullName, 2, PREG_SPLIT_NO_EMPTY);
    $firstName = (is_array($parts) && isset($parts[0])) ? $parts[0] : $t('user.unknown');
}

$userRole = (string) ($user['role'] ?? 'student');
$roleKey = in_array($userRole, ['student', 'porter', 'administration', 'admin'], true) ? $userRole : 'student';
$statusBadge = (string) ($user['status_badge'] ?? $t('greeting.status_' . $roleKey));
$roleLabel = (string) ($user['role_label'] ?? $t('role.' . $roleKey));
$identifier = trim((string) ($user['identifier'] ?? ''));
$identifierChip = '';
if ($identifier !== '') {
    $identifierChip = $roleKey === 'student'
        ? $t('greeting.album_id', ['id' => $identifier])
        : $t('greeting.staff_id', ['id' => $identifier]);
}

$dormCode = trim((string) ($user['dormitory_code'] ?? ''));
$dormName = trim((string) ($user['dormitory_name'] ?? ''));
$dormLabel = trim((string) ($user['dormitory_label'] ?? trim($dormCode . ' ' . $dormName)));
$roomLabel = trim((string) ($user['room_label'] ?? ''));

$dormRoomDisplay = $roomLabel !== '' && $dormLabel !== ''
    ? $dormLabel . ' • ' . $roomLabel
    : ($dormLabel !== '' ? $dormLabel : $roomLabel);

$campus = trim((string) ($user['dormitory_campus'] ?? 'Czyżyny'));
if ($campus === '') {
    $campus = 'Czyżyny';
}
$dormShort = $dormCode !== '' ? $dormCode : 'DS';
?>
<section class="top-greeting">
    <div class="greeting-main">
        <div class="greeting-content">
            <div class="status-chips-row">
                <span class="status-badge-active">
                    <span class="status-pulse-dot" aria-hidden="true"></span>
                    <span class="status-text"><?= htmlspecialchars($statusBadge, ENT_QUOTES, 'UTF-8') ?></span>
                </span>
                <span class="chip-dot desktop-only" aria-hidden="true">•</span>
                <span class="chip-text"><?= htmlspecialchars($t('greeting.semester'), ENT_QUOTES, 'UTF-8') ?></span>
                <?php if ($identifierChip !== ''): ?>
                    <span class="chip-dot desktop-only" aria-hidden="true">•</span>
                    <span class="chip-album desktop-only"><?= htmlspecialchars($identifierChip, ENT_QUOTES, 'UTF-8') ?></span>
                <?php endif; ?>
            </div>

            <h1 class="greeting-headline"><?= htmlspecialchars($t('greeting.hello', ['name' => $firstName]), ENT_QUOTES, 'UTF-8') ?></h1>

            <div class="greeting-subinfo">
                <?php if ($dormRoomDisplay !== ''): ?>
                    <span class="subinfo-item">
                        <span class="ikona-mask ikona-house subinfo-icon" aria-hidden="true"></span>
                        <span class="subinfo-bold"><?= htmlspecialchars($dormRoomDisplay, ENT_QUOTES, 'UTF-8') ?></span>
                    </span>
                    <span class="chip-dot desktop-only" aria-hidden="true">•</span>
                <?php endif; ?>
                <span class="subinfo-item subinfo-faculty">
                    <span class="ikona-mask ikona-dorm subinfo-icon desktop-only" aria-hidden="true"></span>
                    <?php if ($identifierChip !== ''): ?>
                        <span class="subinfo-muted"><?= htmlspecialchars($identifierChip, ENT_QUOTES, 'UTF-8') ?> • </span>
                    <?php endif; ?>
                    <span class="subinfo-faculty-name"><?= htmlspecialchars($roleLabel . ' • ' . $t('nav.campus', ['campus' => $campus]), ENT_QUOTES, 'UTF-8') ?></span>
                </span>
            </div>
        </div>

        <div class="quick-action-buttons">
            <button type="button" class="btn-action-primary">
                <span class="ikona-mask ikona-telephone-ring action-btn-icon" aria-hidden="true"></span>
                <span class="btn-action-label"><?= htmlspecialchars($t('greeting.action_report_fault'), ENT_QUOTES, 'UTF-8') ?></span>
            </button>
            <button type="button" class="btn-action-secondary">
                <span class="ikona-mask ikona-calendar action-btn-icon" aria-hidden="true"></span>
                <span class="btn-action-label"><?= htmlspecialchars($t('greeting.action_book_room'), ENT_QUOTES, 'UTF-8') ?></span>
            </button>
        </div>
    </div>

    <div class="quick-metrics-strip">
        <div class="metric-card desktop-only">
            <div class="metric-icon-wrap" aria-hidden="true">
                <span class="ikona-mask ikona-calendar"></span>
            </div>
            <div class="metric-details">
                <span class="metric-value"><?= htmlspecialchars($t('greeting.metric_next_booking_value'), ENT_QUOTES, 'UTF-8') ?></span>
                <span class="metric-caption"><?= htmlspecialchars($t('greeting.metric_next_booking_caption'), ENT_QUOTES, 'UTF-8') ?></span>
            </div>
        </div>

        <div class="metric-card">
            <div class="metric-icon-wrap desktop-only" aria-hidden="true">
                <span class="ikona-mask ikona-key"></span>
            </div>
            <div class="metric-details">
                <span class="metric-caption mobile-first-caption"><?= htmlspecialchars($t('greeting.metric_key_caption', ['dorm' => $dormShort]), ENT_QUOTES, 'UTF-8') ?></span>
                <span class="metric-value highlight-pink">PIN: #4921</span>
                <span class="metric-caption desktop-only"><?= htmlspecialchars($t('greeting.metric_key_caption', ['dorm' => $dormShort]), ENT_QUOTES, 'UTF-8') ?></span>
            </div>
        </div>

        <div class="metric-card desktop-only">
            <div class="metric-icon-wrap" aria-hidden="true">
                <span class="ikona-mask ikona-check"></span>
            </div>
            <div class="metric-details">
                <span class="metric-value"><?= htmlspecialchars($t('greeting.metric_rent_value'), ENT_QUOTES, 'UTF-8') ?></span>
                <span class="metric-caption"><?= htmlspecialchars($t('greeting.metric_rent_caption'), ENT_QUOTES, 'UTF-8') ?></span>
            </div>
        </div>

        <div class="metric-card">
            <div class="metric-icon-wrap desktop-only" aria-hidden="true">
                <span class="ikona-mask ikona-broom"></span>
            </div>
            <div class="metric-details">
                <span class="metric-caption mobile-first-caption"><?= htmlspecialchars($t('greeting.metric_duty_caption'), ENT_QUOTES, 'UTF-8') ?></span>
                <span class="metric-value"><?= htmlspecialchars($t('greeting.metric_duty_value'), ENT_QUOTES, 'UTF-8') ?></span>
                <span class="metric-caption desktop-only"><?= htmlspecialchars($t('greeting.metric_duty_caption'), ENT_QUOTES, 'UTF-8') ?></span>
            </div>
        </div>
    </div>
</section>
