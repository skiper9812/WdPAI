<?php
$user = is_array($currentUser ?? null) ? $currentUser : [];
$profileData = is_array($profile ?? null) ? $profile : [];

$fullName = trim((string) ($profileData['full_name'] ?? $user['full_name'] ?? ''));
if ($fullName === '') {
    $fullName = $t('user.unknown');
}

$roleLabel = trim((string) ($profileData['role_label'] ?? $user['role_label'] ?? ''));
$statusBadge = trim((string) ($profileData['status_badge'] ?? $user['status_badge'] ?? ''));
$dormLabel = trim((string) ($profileData['dormitory_label'] ?? $user['dormitory_label'] ?? ''));
$roomLabel = trim((string) ($profileData['room_label'] ?? $user['room_label'] ?? ''));

if ($dormLabel !== '' && $roomLabel !== '') {
    $dormAndRoom = $dormLabel . ' • ' . $roomLabel;
    $identityMeta = $dormAndRoom;
} elseif ($dormLabel !== '') {
    $dormAndRoom = $dormLabel . ' • ' . $t('profile.overview.no_room');
    $identityMeta = $dormLabel;
} elseif ($roomLabel !== '') {
    $dormAndRoom = $roomLabel;
    $identityMeta = $roomLabel;
} else {
    $dormAndRoom = $t('profile.overview.no_room');
    $identityMeta = '';
}

$identifier = trim((string) ($profileData['identifier'] ?? $user['identifier'] ?? ''));
if ($identifier === '') {
    $identifier = '—';
}

$rawEmail = $profileData['email'] ?? null;
$emailDisplay = is_string($rawEmail) && trim($rawEmail) !== '' ? trim($rawEmail) : null;
$isEmailVerified = (bool) ($profileData['is_email_verified'] ?? false);

$escapedCsrf = htmlspecialchars((string) ($csrfToken ?? ''), ENT_QUOTES, 'UTF-8');
$hasPasswordError = isset($passwordError) && is_string($passwordError) && $passwordError !== '';
$passwordInvalidMap = array_flip(is_array($passwordInvalidFields ?? null) ? $passwordInvalidFields : []);
$hasDeleteError = isset($deleteError) && is_string($deleteError) && $deleteError !== '';
$deleteInvalidMap = array_flip(is_array($deleteInvalidFields ?? null) ? $deleteInvalidFields : []);
?>
<?php require __DIR__ . '/partials/navigation.php'; ?>

<main id="main-content" class="profile-settings-page">
    <div class="profile-settings-container">
        <nav class="profile-breadcrumb" aria-label="<?= htmlspecialchars($t('profile.breadcrumb_aria'), ENT_QUOTES, 'UTF-8') ?>">
            <a href="/" class="profile-breadcrumb-home desktop-only">
                <?= htmlspecialchars($t('profile.breadcrumb_home'), ENT_QUOTES, 'UTF-8') ?>
            </a>
            <span class="profile-breadcrumb-sep desktop-only" aria-hidden="true">
                <span class="ikona-mask ikona-chevron-right"></span>
            </span>
            <span class="profile-breadcrumb-current desktop-only" aria-current="page">
                <?= htmlspecialchars($t('profile.breadcrumb_current'), ENT_QUOTES, 'UTF-8') ?>
            </span>

            <a href="/" class="profile-back-link mobile-only">
                <span class="ikona-mask ikona-arrow-left" aria-hidden="true"></span>
                <span><?= htmlspecialchars($t('profile.back_to_dashboard'), ENT_QUOTES, 'UTF-8') ?></span>
            </a>
        </nav>

        <section class="profile-hero" aria-labelledby="profile-settings-heading">
            <div class="profile-hero-copy">
                <span class="profile-hero-eyebrow"><?= htmlspecialchars($t('profile.hero_eyebrow'), ENT_QUOTES, 'UTF-8') ?></span>
                <h1 id="profile-settings-heading" class="profile-hero-title"><?= htmlspecialchars($t('profile.heading'), ENT_QUOTES, 'UTF-8') ?></h1>
                <p class="profile-hero-subtitle"><?= htmlspecialchars($t('profile.subtitle'), ENT_QUOTES, 'UTF-8') ?></p>
            </div>

            <div class="profile-identity-card">
                <div class="profile-identity-status">
                    <span class="profile-identity-dot" aria-hidden="true"></span>
                    <span class="profile-identity-badge"><?= htmlspecialchars($statusBadge, ENT_QUOTES, 'UTF-8') ?></span>
                </div>
                <div class="profile-identity-name"><?= htmlspecialchars($fullName, ENT_QUOTES, 'UTF-8') ?></div>
                <?php if ($identityMeta !== ''): ?>
                    <div class="profile-identity-meta"><?= htmlspecialchars($identityMeta, ENT_QUOTES, 'UTF-8') ?></div>
                <?php endif; ?>
            </div>
        </section>

        <?php if (!empty($flash)) {
            require __DIR__ . '/partials/flash.php';
        } ?>

        <div class="profile-layout">
            <div class="profile-sidebar">
                <nav class="profile-side-card profile-side-nav" aria-label="<?= htmlspecialchars($t('profile.sidebar_aria'), ENT_QUOTES, 'UTF-8') ?>">
                    <span class="profile-side-title"><?= htmlspecialchars($t('profile.sidebar_title'), ENT_QUOTES, 'UTF-8') ?></span>
                    <a href="#account-overview" class="profile-side-link is-active" data-profile-nav="account-overview">
                        <span class="ikona-mask ikona-user" aria-hidden="true"></span>
                        <span class="profile-side-link-text"><?= htmlspecialchars($t('profile.nav_overview'), ENT_QUOTES, 'UTF-8') ?></span>
                        <span class="ikona-mask ikona-chevron-right profile-side-chevron" aria-hidden="true"></span>
                    </a>
                    <a href="#security" class="profile-side-link" data-profile-nav="security">
                        <span class="ikona-mask ikona-lock" aria-hidden="true"></span>
                        <span class="profile-side-link-text"><?= htmlspecialchars($t('profile.nav_security'), ENT_QUOTES, 'UTF-8') ?></span>
                        <span class="ikona-mask ikona-chevron-right profile-side-chevron" aria-hidden="true"></span>
                    </a>
                    <a href="#preferences" class="profile-side-link" data-profile-nav="preferences">
                        <span class="ikona-mask ikona-document" aria-hidden="true"></span>
                        <span class="profile-side-link-text"><?= htmlspecialchars($t('profile.nav_preferences'), ENT_QUOTES, 'UTF-8') ?></span>
                        <span class="ikona-mask ikona-chevron-right profile-side-chevron" aria-hidden="true"></span>
                    </a>
                    <a href="#danger-zone" class="profile-side-link profile-side-link--danger" data-profile-nav="danger-zone">
                        <span class="ikona-mask ikona-trash" aria-hidden="true"></span>
                        <span class="profile-side-link-text"><?= htmlspecialchars($t('profile.nav_danger'), ENT_QUOTES, 'UTF-8') ?></span>
                        <span class="ikona-mask ikona-chevron-right profile-side-chevron" aria-hidden="true"></span>
                    </a>
                </nav>

                <div class="profile-side-card profile-help-card">
                    <div class="profile-help-header">
                        <span class="ikona-mask ikona-info" aria-hidden="true"></span>
                        <h2 class="profile-help-title"><?= htmlspecialchars($t('profile.help.title'), ENT_QUOTES, 'UTF-8') ?></h2>
                    </div>
                    <p class="profile-help-body"><?= htmlspecialchars($t('profile.help.body'), ENT_QUOTES, 'UTF-8') ?></p>
                    <a href="mailto:<?= htmlspecialchars($t('profile.help.email'), ENT_QUOTES, 'UTF-8') ?>" class="profile-help-contact">
                        <span><?= htmlspecialchars($t('profile.help.email'), ENT_QUOTES, 'UTF-8') ?></span>
                        <span class="ikona-mask ikona-arrow-right" aria-hidden="true"></span>
                    </a>
                </div>
            </div>

            <div class="profile-sections">
                <!-- 1. Account Overview (read-only) -->
                <section id="account-overview" class="profile-card" aria-labelledby="profile-overview-heading">
                    <header class="profile-card-header">
                        <span class="profile-card-icon" aria-hidden="true">
                            <span class="ikona-mask ikona-user"></span>
                        </span>
                        <div class="profile-card-heading-group">
                            <div class="profile-card-title-row">
                                <h2 id="profile-overview-heading" class="profile-card-title"><?= htmlspecialchars($t('profile.overview.heading'), ENT_QUOTES, 'UTF-8') ?></h2>
                                <span class="profile-pill profile-pill--info"><?= htmlspecialchars($t('profile.overview.readonly_badge'), ENT_QUOTES, 'UTF-8') ?></span>
                            </div>
                            <p class="profile-card-subtitle"><?= htmlspecialchars($t('profile.overview.subtitle'), ENT_QUOTES, 'UTF-8') ?></p>
                        </div>
                    </header>

                    <dl class="profile-readonly-grid">
                        <div class="profile-readonly-item">
                            <dt class="profile-field-label"><?= htmlspecialchars($t('profile.overview.full_name'), ENT_QUOTES, 'UTF-8') ?></dt>
                            <dd class="profile-readonly-box">
                                <span class="profile-readonly-value"><?= htmlspecialchars($fullName, ENT_QUOTES, 'UTF-8') ?></span>
                            </dd>
                        </div>

                        <div class="profile-readonly-item">
                            <dt class="profile-field-label"><?= htmlspecialchars($t('profile.overview.role'), ENT_QUOTES, 'UTF-8') ?></dt>
                            <dd class="profile-readonly-box">
                                <span class="profile-readonly-value"><?= htmlspecialchars($roleLabel, ENT_QUOTES, 'UTF-8') ?></span>
                            </dd>
                        </div>

                        <div class="profile-readonly-item">
                            <dt class="profile-field-label"><?= htmlspecialchars($t('profile.overview.dorm_and_room'), ENT_QUOTES, 'UTF-8') ?></dt>
                            <dd class="profile-readonly-box">
                                <span class="profile-readonly-value"><?= htmlspecialchars($dormAndRoom, ENT_QUOTES, 'UTF-8') ?></span>
                            </dd>
                        </div>

                        <div class="profile-readonly-item">
                            <dt class="profile-field-label"><?= htmlspecialchars($t('profile.overview.identifier'), ENT_QUOTES, 'UTF-8') ?></dt>
                            <dd class="profile-readonly-box profile-readonly-box--muted">
                                <span class="profile-readonly-value profile-readonly-mono"><?= htmlspecialchars($identifier, ENT_QUOTES, 'UTF-8') ?></span>
                                <span class="ikona-mask ikona-lock profile-readonly-lock" aria-hidden="true"></span>
                            </dd>
                        </div>

                        <div class="profile-readonly-item profile-readonly-item--full">
                            <dt class="profile-field-label"><?= htmlspecialchars($t('profile.overview.email'), ENT_QUOTES, 'UTF-8') ?></dt>
                            <dd class="profile-readonly-box profile-readonly-box--email">
                                <span class="profile-readonly-value<?= $emailDisplay === null ? ' profile-readonly-value--empty' : '' ?>">
                                    <?= htmlspecialchars($emailDisplay ?? $t('profile.overview.email_missing'), ENT_QUOTES, 'UTF-8') ?>
                                </span>
                                <?php if ($isEmailVerified): ?>
                                    <span class="profile-pill profile-pill--success">
                                        <span class="ikona-mask ikona-check" aria-hidden="true"></span>
                                        <span><?= htmlspecialchars($t('profile.overview.verified_badge'), ENT_QUOTES, 'UTF-8') ?></span>
                                    </span>
                                <?php else: ?>
                                    <span class="profile-pill profile-pill--warning">
                                        <span class="ikona-mask ikona-info" aria-hidden="true"></span>
                                        <span><?= htmlspecialchars($t('profile.overview.unverified_badge'), ENT_QUOTES, 'UTF-8') ?></span>
                                    </span>
                                <?php endif; ?>
                            </dd>
                        </div>
                    </dl>

                    <p class="profile-hint-row">
                        <span class="ikona-mask ikona-info" aria-hidden="true"></span>
                        <span><?= htmlspecialchars($t('profile.overview.readonly_note'), ENT_QUOTES, 'UTF-8') ?></span>
                    </p>
                </section>

                <!-- 2. Security & Password -->
                <section id="security" class="profile-card" aria-labelledby="profile-security-heading">
                    <header class="profile-card-header">
                        <span class="profile-card-icon" aria-hidden="true">
                            <span class="ikona-mask ikona-lock"></span>
                        </span>
                        <div class="profile-card-heading-group">
                            <h2 id="profile-security-heading" class="profile-card-title"><?= htmlspecialchars($t('profile.security.heading'), ENT_QUOTES, 'UTF-8') ?></h2>
                            <p class="profile-card-subtitle"><?= htmlspecialchars($t('profile.security.subtitle'), ENT_QUOTES, 'UTF-8') ?></p>
                        </div>
                    </header>

                    <form
                        id="profile-password-form"
                        class="profile-form"
                        method="post"
                        action="/profile-settings/password"
                        novalidate
                        data-msg-missing="<?= htmlspecialchars($t('profile.security.err_missing'), ENT_QUOTES, 'UTF-8') ?>"
                        data-msg-policy="<?= htmlspecialchars($t('profile.security.err_policy'), ENT_QUOTES, 'UTF-8') ?>"
                        data-msg-mismatch="<?= htmlspecialchars($t('profile.security.err_mismatch'), ENT_QUOTES, 'UTF-8') ?>"
                    >
                        <input type="hidden" name="csrf_token" value="<?= $escapedCsrf ?>" />

                        <div
                            id="profile-password-feedback"
                            class="profile-feedback<?= $hasPasswordError ? ' profile-feedback--error' : '' ?>"
                            role="<?= $hasPasswordError ? 'alert' : 'status' ?>"
                            <?= $hasPasswordError ? '' : 'aria-live="polite" hidden' ?>
                            tabindex="-1"
                        ><?= $hasPasswordError ? htmlspecialchars($passwordError, ENT_QUOTES, 'UTF-8') : '' ?></div>

                        <div class="profile-field profile-field--narrow">
                            <label for="current_password" class="profile-field-label"><?= htmlspecialchars($t('profile.security.current_password'), ENT_QUOTES, 'UTF-8') ?></label>
                            <div class="profile-input-wrap">
                                <input
                                    id="current_password"
                                    name="current_password"
                                    type="password"
                                    class="profile-input profile-input--password<?= isset($passwordInvalidMap['current_password']) ? ' is-invalid' : '' ?>"
                                    placeholder="<?= htmlspecialchars($t('profile.security.current_placeholder'), ENT_QUOTES, 'UTF-8') ?>"
                                    autocomplete="current-password"
                                    maxlength="128"
                                    required
                                    <?php if (isset($passwordInvalidMap['current_password'])): ?>aria-invalid="true" aria-describedby="profile-password-feedback"<?php endif; ?>
                                />
                                <button
                                    type="button"
                                    class="profile-eye-btn"
                                    data-password-toggle="current_password"
                                    aria-label="<?= htmlspecialchars($t('auth.login.show_password'), ENT_QUOTES, 'UTF-8') ?>"
                                    aria-pressed="false"
                                    data-label-show="<?= htmlspecialchars($t('auth.login.show_password'), ENT_QUOTES, 'UTF-8') ?>"
                                    data-label-hide="<?= htmlspecialchars($t('auth.login.hide_password'), ENT_QUOTES, 'UTF-8') ?>"
                                >
                                    <span class="ikona-mask ikona-eye" aria-hidden="true"></span>
                                </button>
                            </div>
                        </div>

                        <div class="profile-fields-row">
                            <div class="profile-field">
                                <label for="new_password" class="profile-field-label"><?= htmlspecialchars($t('profile.security.new_password'), ENT_QUOTES, 'UTF-8') ?></label>
                                <div class="profile-input-wrap">
                                    <input
                                        id="new_password"
                                        name="new_password"
                                        type="password"
                                        class="profile-input profile-input--password<?= isset($passwordInvalidMap['new_password']) ? ' is-invalid' : '' ?>"
                                        placeholder="<?= htmlspecialchars($t('profile.security.new_placeholder'), ENT_QUOTES, 'UTF-8') ?>"
                                        autocomplete="new-password"
                                        minlength="8"
                                        maxlength="128"
                                        aria-describedby="profile-password-policy<?= isset($passwordInvalidMap['new_password']) ? ' profile-password-feedback' : '' ?>"
                                        <?php if (isset($passwordInvalidMap['new_password'])): ?>aria-invalid="true"<?php endif; ?>
                                        required
                                    />
                                    <button
                                        type="button"
                                        class="profile-eye-btn"
                                        data-password-toggle="new_password"
                                        aria-label="<?= htmlspecialchars($t('auth.login.show_password'), ENT_QUOTES, 'UTF-8') ?>"
                                        aria-pressed="false"
                                        data-label-show="<?= htmlspecialchars($t('auth.login.show_password'), ENT_QUOTES, 'UTF-8') ?>"
                                        data-label-hide="<?= htmlspecialchars($t('auth.login.hide_password'), ENT_QUOTES, 'UTF-8') ?>"
                                    >
                                        <span class="ikona-mask ikona-eye" aria-hidden="true"></span>
                                    </button>
                                </div>
                            </div>

                            <div class="profile-field">
                                <label for="new_password_confirm" class="profile-field-label"><?= htmlspecialchars($t('profile.security.confirm_password'), ENT_QUOTES, 'UTF-8') ?></label>
                                <div class="profile-input-wrap">
                                    <input
                                        id="new_password_confirm"
                                        name="new_password_confirm"
                                        type="password"
                                        class="profile-input profile-input--password<?= isset($passwordInvalidMap['new_password_confirm']) ? ' is-invalid' : '' ?>"
                                        placeholder="<?= htmlspecialchars($t('profile.security.confirm_placeholder'), ENT_QUOTES, 'UTF-8') ?>"
                                        autocomplete="new-password"
                                        minlength="8"
                                        maxlength="128"
                                        required
                                        <?php if (isset($passwordInvalidMap['new_password_confirm'])): ?>aria-invalid="true" aria-describedby="profile-password-feedback"<?php endif; ?>
                                    />
                                    <button
                                        type="button"
                                        class="profile-eye-btn"
                                        data-password-toggle="new_password_confirm"
                                        aria-label="<?= htmlspecialchars($t('auth.login.show_password'), ENT_QUOTES, 'UTF-8') ?>"
                                        aria-pressed="false"
                                        data-label-show="<?= htmlspecialchars($t('auth.login.show_password'), ENT_QUOTES, 'UTF-8') ?>"
                                        data-label-hide="<?= htmlspecialchars($t('auth.login.hide_password'), ENT_QUOTES, 'UTF-8') ?>"
                                    >
                                        <span class="ikona-mask ikona-eye" aria-hidden="true"></span>
                                    </button>
                                </div>
                            </div>
                        </div>

                        <p id="profile-password-policy" class="profile-hint-row">
                            <span class="ikona-mask ikona-info" aria-hidden="true"></span>
                            <span><?= htmlspecialchars($t('profile.security.policy_hint'), ENT_QUOTES, 'UTF-8') ?></span>
                        </p>

                        <p id="profile-password-live-hint" class="profile-inline-error" role="status" aria-live="polite" hidden></p>

                        <div class="profile-card-divider" aria-hidden="true"></div>

                        <div class="profile-form-actions">
                            <button type="submit" class="profile-btn-primary">
                                <span class="ikona-mask ikona-lock" aria-hidden="true"></span>
                                <span><?= htmlspecialchars($t('profile.security.submit'), ENT_QUOTES, 'UTF-8') ?></span>
                            </button>
                        </div>
                    </form>
                </section>

                <!-- 3. Preferences (extensible future options placeholder) -->
                <section id="preferences" class="profile-card" aria-labelledby="profile-preferences-heading">
                    <header class="profile-card-header">
                        <span class="profile-card-icon" aria-hidden="true">
                            <span class="ikona-mask ikona-document"></span>
                        </span>
                        <div class="profile-card-heading-group">
                            <div class="profile-card-title-row">
                                <h2 id="profile-preferences-heading" class="profile-card-title"><?= htmlspecialchars($t('profile.preferences.heading'), ENT_QUOTES, 'UTF-8') ?></h2>
                                <span class="profile-pill profile-pill--info"><?= htmlspecialchars($t('common.coming_soon'), ENT_QUOTES, 'UTF-8') ?></span>
                            </div>
                            <p class="profile-card-subtitle"><?= htmlspecialchars($t('profile.preferences.subtitle'), ENT_QUOTES, 'UTF-8') ?></p>
                        </div>
                    </header>

                    <div class="profile-preferences-grid">
                        <article class="profile-pref-slot">
                            <div class="profile-pref-slot-header">
                                <h3 class="profile-pref-slot-title"><?= htmlspecialchars($t('profile.preferences.language_title'), ENT_QUOTES, 'UTF-8') ?></h3>
                                <span class="profile-pill profile-pill--muted"><?= htmlspecialchars($t('common.coming_soon'), ENT_QUOTES, 'UTF-8') ?></span>
                            </div>
                            <p class="profile-pref-slot-desc"><?= htmlspecialchars($t('profile.preferences.language_desc'), ENT_QUOTES, 'UTF-8') ?></p>
                        </article>

                        <article class="profile-pref-slot">
                            <div class="profile-pref-slot-header">
                                <h3 class="profile-pref-slot-title"><?= htmlspecialchars($t('profile.preferences.notifications_title'), ENT_QUOTES, 'UTF-8') ?></h3>
                                <span class="profile-pill profile-pill--muted"><?= htmlspecialchars($t('common.coming_soon'), ENT_QUOTES, 'UTF-8') ?></span>
                            </div>
                            <p class="profile-pref-slot-desc"><?= htmlspecialchars($t('profile.preferences.notifications_desc'), ENT_QUOTES, 'UTF-8') ?></p>
                        </article>

                        <article class="profile-pref-slot">
                            <div class="profile-pref-slot-header">
                                <h3 class="profile-pref-slot-title"><?= htmlspecialchars($t('profile.preferences.sessions_title'), ENT_QUOTES, 'UTF-8') ?></h3>
                                <span class="profile-pill profile-pill--muted"><?= htmlspecialchars($t('common.coming_soon'), ENT_QUOTES, 'UTF-8') ?></span>
                            </div>
                            <p class="profile-pref-slot-desc"><?= htmlspecialchars($t('profile.preferences.sessions_desc'), ENT_QUOTES, 'UTF-8') ?></p>
                        </article>
                    </div>
                </section>

                <!-- 4. Danger Zone -->
                <section id="danger-zone" class="profile-card profile-card--danger" aria-labelledby="profile-danger-heading">
                    <header class="profile-card-header">
                        <span class="profile-card-icon profile-card-icon--danger" aria-hidden="true">
                            <span class="ikona-mask ikona-trash"></span>
                        </span>
                        <div class="profile-card-heading-group">
                            <h2 id="profile-danger-heading" class="profile-card-title"><?= htmlspecialchars($t('profile.danger.heading'), ENT_QUOTES, 'UTF-8') ?></h2>
                            <p class="profile-card-subtitle"><?= htmlspecialchars($t('profile.danger.subtitle'), ENT_QUOTES, 'UTF-8') ?></p>
                        </div>
                    </header>

                    <div class="profile-danger-notice">
                        <span class="ikona-mask ikona-info" aria-hidden="true"></span>
                        <p class="profile-danger-consequences"><?= htmlspecialchars($t('profile.danger.consequences'), ENT_QUOTES, 'UTF-8') ?></p>
                    </div>

                    <form
                        id="profile-delete-form"
                        class="profile-form"
                        method="post"
                        action="/profile-settings/delete"
                        novalidate
                        data-msg-password="<?= htmlspecialchars($t('profile.danger.err_password'), ENT_QUOTES, 'UTF-8') ?>"
                        data-msg-confirm="<?= htmlspecialchars($t('profile.danger.err_confirm'), ENT_QUOTES, 'UTF-8') ?>"
                    >
                        <input type="hidden" name="csrf_token" value="<?= $escapedCsrf ?>" />

                        <div
                            id="profile-delete-feedback"
                            class="profile-feedback<?= $hasDeleteError ? ' profile-feedback--error' : '' ?>"
                            role="<?= $hasDeleteError ? 'alert' : 'status' ?>"
                            <?= $hasDeleteError ? '' : 'aria-live="polite" hidden' ?>
                            tabindex="-1"
                        ><?= $hasDeleteError ? htmlspecialchars($deleteError, ENT_QUOTES, 'UTF-8') : '' ?></div>

                        <div class="profile-field profile-field--narrow">
                            <label for="delete_current_password" class="profile-field-label"><?= htmlspecialchars($t('profile.danger.current_password'), ENT_QUOTES, 'UTF-8') ?></label>
                            <div class="profile-input-wrap">
                                <input
                                    id="delete_current_password"
                                    name="current_password"
                                    type="password"
                                    class="profile-input profile-input--password<?= isset($deleteInvalidMap['current_password']) ? ' is-invalid' : '' ?>"
                                    placeholder="<?= htmlspecialchars($t('profile.danger.current_placeholder'), ENT_QUOTES, 'UTF-8') ?>"
                                    autocomplete="current-password"
                                    maxlength="128"
                                    required
                                    <?php if (isset($deleteInvalidMap['current_password'])): ?>aria-invalid="true" aria-describedby="profile-delete-feedback"<?php endif; ?>
                                />
                                <button
                                    type="button"
                                    class="profile-eye-btn"
                                    data-password-toggle="delete_current_password"
                                    aria-label="<?= htmlspecialchars($t('auth.login.show_password'), ENT_QUOTES, 'UTF-8') ?>"
                                    aria-pressed="false"
                                    data-label-show="<?= htmlspecialchars($t('auth.login.show_password'), ENT_QUOTES, 'UTF-8') ?>"
                                    data-label-hide="<?= htmlspecialchars($t('auth.login.hide_password'), ENT_QUOTES, 'UTF-8') ?>"
                                >
                                    <span class="ikona-mask ikona-eye" aria-hidden="true"></span>
                                </button>
                            </div>
                        </div>

                        <div class="profile-danger-confirm-row">
                            <div class="profile-checkbox-wrap">
                                <input
                                    type="checkbox"
                                    id="confirm_delete"
                                    name="confirm_delete"
                                    value="1"
                                    class="sr-only profile-checkbox-input<?= isset($deleteInvalidMap['confirm_delete']) ? ' is-invalid' : '' ?>"
                                    required
                                    <?php if (isset($deleteInvalidMap['confirm_delete'])): ?>aria-invalid="true" aria-describedby="profile-delete-feedback"<?php endif; ?>
                                />
                                <label for="confirm_delete" class="profile-checkbox-label">
                                    <span class="profile-checkbox-visual" aria-hidden="true"></span>
                                    <span class="profile-checkbox-text"><?= htmlspecialchars($t('profile.danger.confirm_checkbox'), ENT_QUOTES, 'UTF-8') ?></span>
                                </label>
                            </div>

                            <button type="submit" class="profile-btn-danger">
                                <span class="ikona-mask ikona-trash" aria-hidden="true"></span>
                                <span><?= htmlspecialchars($t('profile.danger.submit'), ENT_QUOTES, 'UTF-8') ?></span>
                            </button>
                        </div>
                    </form>
                </section>
            </div>
        </div>
    </div>
</main>

<?php require __DIR__ . '/partials/footer.php'; ?>

<?php require __DIR__ . '/partials/mobile-nav.php'; ?>
