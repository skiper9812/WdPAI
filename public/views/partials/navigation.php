<?php
$user = is_array($currentUser ?? null) ? $currentUser : [];
$userFullName = trim((string) ($user['full_name'] ?? ''));
if ($userFullName === '') {
    $userFullName = $t('user.unknown');
}

$dormCode = trim((string) ($user['dormitory_code'] ?? ''));
$dormName = trim((string) ($user['dormitory_name'] ?? ''));
$dormLabel = trim((string) ($user['dormitory_label'] ?? trim($dormCode . ' ' . $dormName)));
$roomLabel = trim((string) ($user['room_label'] ?? ''));
if ($roomLabel === '' && !empty($user['room_number'])) {
    $roomRaw = trim((string) $user['room_number']);
    $roomLabel = preg_match('/^\d/', $roomRaw) === 1
        ? $t('user.room_prefix', ['room' => $roomRaw])
        : $roomRaw;
}

if ($roomLabel !== '' && $dormLabel !== '') {
    $userLocation = $roomLabel . ' • ' . $dormLabel;
} elseif ($dormLabel !== '') {
    $userLocation = $dormLabel;
} elseif ($roomLabel !== '') {
    $userLocation = $roomLabel;
} else {
    $userLocation = trim((string) ($user['location_label'] ?? ''));
}

$userRole = (string) ($user['role'] ?? '');
$roleKey = in_array($userRole, ['student', 'porter', 'administration', 'admin'], true) ? $userRole : 'student';
$userRoleLabel = trim((string) ($user['role_label'] ?? $t('role.' . $roleKey)));
$isStaff = (bool) ($user['is_staff'] ?? in_array($userRole, ['porter', 'administration', 'admin'], true));
$canAccessAdmin = (bool) ($user['can_access_admin_panel'] ?? in_array($userRole, ['administration', 'admin'], true));
$userCampus = trim((string) ($user['dormitory_campus'] ?? 'Czyżyny'));
if ($userCampus === '') {
    $userCampus = 'Czyżyny';
}

$activeLocale = (string) ($locale ?? 'pl');
$activePath = (string) ($currentPath ?? '/');
$redirectTarget = $activePath !== '' ? $activePath : '/';
$isDashboardActive = ($activePath === '/' || $activePath === '/main');
$isReservationsActive = str_starts_with($activePath, '/reservations') || str_starts_with($activePath, '/rooms');
$isProfileSettingsActive = str_starts_with($activePath, '/profile-settings');
$isStaffMessagesActive = str_starts_with($activePath, '/staff/messages');
$isAdminPanelActive = str_starts_with($activePath, '/admin');
$comingSoonLabel = $t('common.coming_soon');
$comingSoonTitle = $t('nav.coming_soon_title');
$profileMenuAria = $t('nav.profile_menu_aria');
$escapedCsrf = htmlspecialchars((string) ($csrfToken ?? ''), ENT_QUOTES, 'UTF-8');
?>
<header class="nawigacja-portalu">
    <div class="nav-container">
        <a href="/" class="nav-brand" aria-label="<?= htmlspecialchars($t('nav.brand_home_aria'), ENT_QUOTES, 'UTF-8') ?>">
            <div class="symbol-uczelni" aria-hidden="true">
                <span class="ikona-mask ikona-dorm"></span>
            </div>
            <div class="nazwa-uczelni">
                <div class="uczelnia"><?= htmlspecialchars($t('app.institution'), ENT_QUOTES, 'UTF-8') ?></div>
                <div class="portal"><?= htmlspecialchars($t('app.campus_brand'), ENT_QUOTES, 'UTF-8') ?></div>
            </div>
        </a>

        <div class="nav-search desktop-only" aria-hidden="true">
            <span class="ikona-mask ikona-search"></span>
            <span class="nav-search-text"><?= htmlspecialchars($t('nav.search_placeholder'), ENT_QUOTES, 'UTF-8') ?></span>
        </div>

        <div class="nav-semester desktop-only">
            <span class="ikona-mask ikona-calendar" aria-hidden="true"></span>
            <span class="nav-semester-text"><?= htmlspecialchars($t('nav.semester'), ENT_QUOTES, 'UTF-8') ?></span>
            <span class="ikona-mask ikona-dropdown" aria-hidden="true"></span>
        </div>

        <div class="nav-actions">
            <button
                id="theme-toggle"
                class="przelacznik-motywu"
                type="button"
                aria-pressed="false"
                aria-label="<?= htmlspecialchars($t('theme.toggle_aria'), ENT_QUOTES, 'UTF-8') ?>"
                data-label-light="<?= htmlspecialchars($t('theme.light'), ENT_QUOTES, 'UTF-8') ?>"
                data-label-dark="<?= htmlspecialchars($t('theme.dark'), ENT_QUOTES, 'UTF-8') ?>"
                data-aria-to-light="<?= htmlspecialchars($t('theme.switch_to_light'), ENT_QUOTES, 'UTF-8') ?>"
                data-aria-to-dark="<?= htmlspecialchars($t('theme.switch_to_dark'), ENT_QUOTES, 'UTF-8') ?>"
            >
                <span class="ikona-motyw ikona-mask ikona-slonce" aria-hidden="true"></span>
                <span class="ikona-motyw ikona-mask ikona-ksiezyc" aria-hidden="true"></span>
                <span class="etykieta-motywu"><?= htmlspecialchars($t('theme.dark'), ENT_QUOTES, 'UTF-8') ?></span>
            </button>

            <button type="button" class="powiadomienia" aria-label="<?= htmlspecialchars($t('nav.notifications'), ENT_QUOTES, 'UTF-8') ?>">
                <span class="ikona-mask ikona-bell" aria-hidden="true"></span>
                <span class="nowe-powiadomienia" aria-hidden="true"></span>
            </button>

            <div class="nav-user">
                <div class="nav-user-info desktop-only">
                    <span class="nav-user-name"><?= htmlspecialchars($userFullName, ENT_QUOTES, 'UTF-8') ?></span>
                    <?php if ($userLocation !== ''): ?>
                        <span class="nav-user-room"><?= htmlspecialchars($userLocation, ENT_QUOTES, 'UTF-8') ?></span>
                    <?php endif; ?>
                </div>

                <details class="profile-menu" id="profile-menu">
                    <summary
                        class="nav-avatar profile-menu-trigger"
                        aria-label="<?= htmlspecialchars($profileMenuAria . ': ' . $userFullName, ENT_QUOTES, 'UTF-8') ?>"
                        title="<?= htmlspecialchars($profileMenuAria, ENT_QUOTES, 'UTF-8') ?>"
                    >
                        <span class="ikona-mask ikona-user" aria-hidden="true"></span>
                    </summary>

                    <div class="profile-menu-panel" role="group" aria-label="<?= htmlspecialchars($profileMenuAria, ENT_QUOTES, 'UTF-8') ?>">
                        <div class="profile-menu-header">
                            <span class="profile-menu-name"><?= htmlspecialchars($userFullName, ENT_QUOTES, 'UTF-8') ?></span>
                            <?php if ($userLocation !== ''): ?>
                                <span class="profile-menu-location"><?= htmlspecialchars($userLocation, ENT_QUOTES, 'UTF-8') ?></span>
                            <?php endif; ?>
                            <?php if ($userRoleLabel !== ''): ?>
                                <span class="profile-menu-role"><?= htmlspecialchars($userRoleLabel, ENT_QUOTES, 'UTF-8') ?></span>
                            <?php endif; ?>
                        </div>

                        <div class="profile-menu-divider" aria-hidden="true"></div>

                        <a
                            href="/profile-settings"
                            class="profile-menu-link<?= $isProfileSettingsActive ? ' is-active' : '' ?>"
                            <?= $isProfileSettingsActive ? ' aria-current="page"' : '' ?>
                        >
                            <span class="ikona-mask ikona-user" aria-hidden="true"></span>
                            <span><?= htmlspecialchars($t('profile.nav_link'), ENT_QUOTES, 'UTF-8') ?></span>
                        </a>

                        <div class="profile-menu-divider" aria-hidden="true"></div>

                        <div class="profile-menu-locale">
                            <span class="profile-menu-section-label"><?= htmlspecialchars($t('nav.language_label'), ENT_QUOTES, 'UTF-8') ?></span>
                            <form method="post" action="/locale" class="locale-switcher-form">
                                <input type="hidden" name="csrf_token" value="<?= $escapedCsrf ?>" />
                                <input type="hidden" name="redirect_to" value="<?= htmlspecialchars($redirectTarget, ENT_QUOTES, 'UTF-8') ?>" />
                                <div class="locale-switcher" role="group" aria-label="<?= htmlspecialchars($t('locale.switcher_label'), ENT_QUOTES, 'UTF-8') ?>">
                                    <button
                                        type="submit"
                                        name="locale"
                                        value="pl"
                                        class="locale-switcher-btn<?= $activeLocale === 'pl' ? ' is-active' : '' ?>"
                                        aria-pressed="<?= $activeLocale === 'pl' ? 'true' : 'false' ?>"
                                        aria-label="<?= htmlspecialchars('PL — ' . $t('locale.switch_to_pl'), ENT_QUOTES, 'UTF-8') ?>"
                                        title="<?= htmlspecialchars($t('locale.switch_to_pl'), ENT_QUOTES, 'UTF-8') ?>"
                                    >PL</button>
                                    <button
                                        type="submit"
                                        name="locale"
                                        value="en"
                                        class="locale-switcher-btn<?= $activeLocale === 'en' ? ' is-active' : '' ?>"
                                        aria-pressed="<?= $activeLocale === 'en' ? 'true' : 'false' ?>"
                                        aria-label="<?= htmlspecialchars('EN — ' . $t('locale.switch_to_en'), ENT_QUOTES, 'UTF-8') ?>"
                                        title="<?= htmlspecialchars($t('locale.switch_to_en'), ENT_QUOTES, 'UTF-8') ?>"
                                    >EN</button>
                                </div>
                            </form>
                        </div>

                        <div class="profile-menu-divider" aria-hidden="true"></div>

                        <form method="post" action="/logout" class="logout-form">
                            <input type="hidden" name="csrf_token" value="<?= $escapedCsrf ?>" />
                            <button type="submit" class="logout-button">
                                <span class="ikona-mask ikona-arrow-bracket" aria-hidden="true"></span>
                                <span class="logout-button-label"><?= htmlspecialchars($t('nav.logout'), ENT_QUOTES, 'UTF-8') ?></span>
                            </button>
                        </form>
                    </div>
                </details>
            </div>
        </div>
    </div>

    <nav class="sub-nav-bar desktop-only" aria-label="<?= htmlspecialchars($t('nav.primary_aria'), ENT_QUOTES, 'UTF-8') ?>">
        <div class="sub-nav-container">
            <div class="sub-nav-tabs">
                <a href="/" class="sub-nav-link<?= $isDashboardActive ? ' active' : '' ?>"<?= $isDashboardActive ? ' aria-current="page"' : '' ?>><?= htmlspecialchars($t('nav.dashboard'), ENT_QUOTES, 'UTF-8') ?></a>
                <a href="/reservations" class="sub-nav-link<?= $isReservationsActive ? ' active' : '' ?>"<?= $isReservationsActive ? ' aria-current="page"' : '' ?>><?= htmlspecialchars($t('nav.reservations'), ENT_QUOTES, 'UTF-8') ?></a>
                <?php if ($isStaff): ?>
                    <a href="/staff/messages" class="sub-nav-link<?= $isStaffMessagesActive ? ' active' : '' ?>"<?= $isStaffMessagesActive ? ' aria-current="page"' : '' ?>><?= htmlspecialchars($t('nav.staff_messages'), ENT_QUOTES, 'UTF-8') ?></a>
                <?php endif; ?>
                <?php if ($canAccessAdmin): ?>
                    <a href="/admin/users" class="sub-nav-link<?= $isAdminPanelActive ? ' active' : '' ?>"<?= $isAdminPanelActive ? ' aria-current="page"' : '' ?>><?= htmlspecialchars($t('nav.admin_panel'), ENT_QUOTES, 'UTF-8') ?></a>
                <?php endif; ?>
                <button
                    type="button"
                    class="sub-nav-link sub-nav-link--disabled"
                    disabled
                    aria-disabled="true"
                    title="<?= htmlspecialchars($comingSoonTitle, ENT_QUOTES, 'UTF-8') ?>"
                >
                    <span><?= htmlspecialchars($t('nav.finances'), ENT_QUOTES, 'UTF-8') ?></span>
                    <span class="nav-coming-soon-badge"><?= htmlspecialchars($comingSoonLabel, ENT_QUOTES, 'UTF-8') ?></span>
                </button>
                <button
                    type="button"
                    class="sub-nav-link sub-nav-link--disabled"
                    disabled
                    aria-disabled="true"
                    title="<?= htmlspecialchars($comingSoonTitle, ENT_QUOTES, 'UTF-8') ?>"
                >
                    <span><?= htmlspecialchars($t('nav.applications'), ENT_QUOTES, 'UTF-8') ?></span>
                    <span class="nav-coming-soon-badge"><?= htmlspecialchars($comingSoonLabel, ENT_QUOTES, 'UTF-8') ?></span>
                </button>
            </div>
            <div class="sub-nav-location">
                <span class="ikona-mask ikona-dorm" aria-hidden="true"></span>
                <span><?= htmlspecialchars($t('nav.campus', ['campus' => $userCampus]), ENT_QUOTES, 'UTF-8') ?></span>
            </div>
        </div>
    </nav>
</header>
