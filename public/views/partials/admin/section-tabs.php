<?php
/**
 * Shared section navigation tabs for /admin/users and /admin/rooms.
 *
 * Expected scope:
 * - callable $t
 * - string $activeAdminSection ('users' | 'rooms')
 */
$currentSection = ($activeAdminSection ?? 'users') === 'rooms' ? 'rooms' : 'users';
?>
<nav class="admin-section-tabs" aria-label="<?= htmlspecialchars($t('admin.nav.aria'), ENT_QUOTES, 'UTF-8') ?>">
    <a
        href="/admin/users"
        class="admin-section-tab<?= $currentSection === 'users' ? ' is-active' : '' ?>"
        <?= $currentSection === 'users' ? 'aria-current="page"' : '' ?>
    >
        <span class="ikona-mask ikona-user" aria-hidden="true"></span>
        <span><?= htmlspecialchars($t('admin.nav.users'), ENT_QUOTES, 'UTF-8') ?></span>
    </a>
    <a
        href="/admin/rooms"
        class="admin-section-tab<?= $currentSection === 'rooms' ? ' is-active' : '' ?>"
        <?= $currentSection === 'rooms' ? 'aria-current="page"' : '' ?>
    >
        <span class="ikona-mask ikona-dorm" aria-hidden="true"></span>
        <span><?= htmlspecialchars($t('admin.nav.rooms'), ENT_QUOTES, 'UTF-8') ?></span>
    </a>
</nav>
