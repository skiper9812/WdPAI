<?php
$user = is_array($currentUser ?? null) ? $currentUser : [];
$userRole = (string) ($user['role'] ?? '');
$isStaff = (bool) ($user['is_staff'] ?? in_array($userRole, ['porter', 'administration', 'admin'], true));
$canAccessAdmin = (bool) ($user['can_access_admin_panel'] ?? in_array($userRole, ['administration', 'admin'], true));

$activePath = (string) ($currentPath ?? '/');
$isDashboardActive = ($activePath === '/' || $activePath === '/main');
$isReservationsActive = str_starts_with($activePath, '/reservations') || str_starts_with($activePath, '/rooms');
$isStaffMessagesActive = str_starts_with($activePath, '/staff/messages');
$isAdminPanelActive = str_starts_with($activePath, '/admin');
$comingSoonTitle = $t('nav.coming_soon_title');
?>
<nav class="mobile-nav-bar mobile-only" aria-label="<?= htmlspecialchars($t('nav.mobile_aria'), ENT_QUOTES, 'UTF-8') ?>">
    <div class="mobile-nav-tabs">
        <a href="/" class="mobile-tab-item<?= $isDashboardActive ? ' active' : '' ?>"<?= $isDashboardActive ? ' aria-current="page"' : '' ?>>
            <span class="mobile-tab-icon-wrap" aria-hidden="true"><span class="ikona-mask ikona-house"></span></span>
            <span class="mobile-tab-label"><?= htmlspecialchars($t('nav.dashboard_short'), ENT_QUOTES, 'UTF-8') ?></span>
        </a>
        <a href="/reservations" class="mobile-tab-item<?= $isReservationsActive ? ' active' : '' ?>"<?= $isReservationsActive ? ' aria-current="page"' : '' ?>>
            <span class="mobile-tab-icon-wrap" aria-hidden="true"><span class="ikona-mask ikona-calendar"></span></span>
            <span class="mobile-tab-label"><?= htmlspecialchars($t('nav.reservations_short'), ENT_QUOTES, 'UTF-8') ?></span>
        </a>
        <?php if ($isStaff): ?>
            <a href="/staff/messages" class="mobile-tab-item<?= $isStaffMessagesActive ? ' active' : '' ?>"<?= $isStaffMessagesActive ? ' aria-current="page"' : '' ?>>
                <span class="mobile-tab-icon-wrap" aria-hidden="true"><span class="ikona-mask ikona-announcement"></span></span>
                <span class="mobile-tab-label"><?= htmlspecialchars($t('nav.staff_messages_short'), ENT_QUOTES, 'UTF-8') ?></span>
            </a>
        <?php endif; ?>
        <?php if ($canAccessAdmin): ?>
            <a href="/admin/users" class="mobile-tab-item<?= $isAdminPanelActive ? ' active' : '' ?>"<?= $isAdminPanelActive ? ' aria-current="page"' : '' ?>>
                <span class="mobile-tab-icon-wrap" aria-hidden="true"><span class="ikona-mask ikona-shield"></span></span>
                <span class="mobile-tab-label"><?= htmlspecialchars($t('nav.admin_panel_short'), ENT_QUOTES, 'UTF-8') ?></span>
            </a>
        <?php endif; ?>
        <button
            type="button"
            class="mobile-tab-item mobile-tab-item--disabled"
            disabled
            aria-disabled="true"
            title="<?= htmlspecialchars($comingSoonTitle, ENT_QUOTES, 'UTF-8') ?>"
        >
            <span class="mobile-tab-icon-wrap" aria-hidden="true"><span class="ikona-mask ikona-wallet"></span></span>
            <span class="mobile-tab-label"><?= htmlspecialchars($t('nav.finances_short'), ENT_QUOTES, 'UTF-8') ?></span>
            <span class="sr-only"> (<?= htmlspecialchars($t('common.coming_soon'), ENT_QUOTES, 'UTF-8') ?>)</span>
        </button>
        <button
            type="button"
            class="mobile-tab-item mobile-tab-item--disabled"
            disabled
            aria-disabled="true"
            title="<?= htmlspecialchars($comingSoonTitle, ENT_QUOTES, 'UTF-8') ?>"
        >
            <span class="mobile-tab-icon-wrap" aria-hidden="true"><span class="ikona-mask ikona-document"></span></span>
            <span class="mobile-tab-label"><?= htmlspecialchars($t('nav.applications_short'), ENT_QUOTES, 'UTF-8') ?></span>
            <span class="sr-only"> (<?= htmlspecialchars($t('common.coming_soon'), ENT_QUOTES, 'UTF-8') ?>)</span>
        </button>
    </div>
    <div class="mobile-home-indicator" aria-hidden="true">
        <span class="home-indicator-bar"></span>
    </div>
</nav>
