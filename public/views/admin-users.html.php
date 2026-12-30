<?php
$user = is_array($currentUser ?? null) ? $currentUser : [];
$dormitoriesList = is_array($dormitories ?? null) ? $dormitories : [];
$dataPayload = is_array($initialData ?? null) ? $initialData : ['items' => [], 'meta' => []];
$items = is_array($dataPayload['items'] ?? null) ? $dataPayload['items'] : [];
$meta = is_array($dataPayload['meta'] ?? null) ? $dataPayload['meta'] : [];
$summary = is_array($meta['summary'] ?? null) ? $meta['summary'] : ['total' => 0, 'active' => 0, 'blocked' => 0];
$filters = is_array($initialFilters ?? null) ? $initialFilters : [];
$globalAdmin = !empty($isGlobalAdmin);

$activeSearch = (string) ($filters['q'] ?? '');
$activeStatus = (string) ($filters['status'] ?? 'all');
$activeRole = (string) ($filters['role'] ?? ($globalAdmin ? 'all' : 'student'));
$activeDorm = (string) ($filters['dormitory'] ?? 'all');
$activePage = max(1, (int) ($meta['page'] ?? 1));
$totalPages = max(1, (int) ($meta['total_pages'] ?? 1));
$perPage = max(1, (int) ($meta['per_page'] ?? 10));
$filteredTotal = max(0, (int) ($meta['total'] ?? count($items)));

$ownDormLabel = trim(((string) ($user['dormitory_code'] ?? '')) . ' ' . ((string) ($user['dormitory_name'] ?? '')));
if ($ownDormLabel === '') {
    $ownDormLabel = (string) ($user['dormitory_code'] ?? 'DS');
}

$roleOptions = [
    'student' => $t('role.student'),
    'porter' => $t('role.porter'),
    'administration' => $t('role.administration'),
    'admin' => $t('role.admin'),
];

$i18nPayload = [
    'statusActive' => $t('admin.users.status_active'),
    'statusBlocked' => $t('admin.users.status_blocked'),
    'blockedReasonTpl' => $t('admin.users.blocked_reason_prefix'),
    'emailMissing' => $t('admin.users.email_missing'),
    'roomShortTpl' => $t('admin.users.room_short'),
    'noDorm' => $t('admin.users.no_dorm'),
    'selfBadge' => $t('admin.users.self_badge'),
    'actionBlock' => $t('admin.users.action_block'),
    'actionUnblock' => $t('admin.users.action_unblock'),
    'actionDelete' => $t('admin.users.action_delete'),
    'roleSelectAriaTpl' => $t('admin.users.role_select_aria'),
    'listCountAriaTpl' => $t('admin.users.list_count_aria'),
    'colUser' => $t('admin.users.col_user'),
    'colIdentifier' => $t('admin.users.col_identifier'),
    'colRole' => $t('admin.users.col_role'),
    'colDormitory' => $t('admin.users.col_dormitory'),
    'colStatus' => $t('admin.users.col_status'),
    'colActions' => $t('admin.users.col_actions'),
    'loading' => $t('admin.users.loading'),
    'errorNetwork' => $t('admin.users.error_network'),
    'errorUnauthenticated' => $t('admin.users.error_unauthenticated'),
    'paginationSummaryTpl' => $t('admin.users.pagination_summary'),
    'paginationSummaryZero' => $t('admin.users.pagination_summary_zero'),
    'paginationPrev' => $t('admin.users.pagination_prev'),
    'paginationNext' => $t('admin.users.pagination_next'),
    'paginationPageTpl' => $t('admin.users.pagination_page'),
    'blockDialogTitle' => $t('admin.users.block_dialog_title'),
    'blockDialogMsgTpl' => $t('admin.users.block_dialog_message'),
    'blockDialogConfirm' => $t('admin.users.block_dialog_confirm'),
    'unblockDialogTitle' => $t('admin.users.unblock_dialog_title'),
    'unblockDialogMsgTpl' => $t('admin.users.unblock_dialog_message'),
    'unblockDialogConfirm' => $t('admin.users.unblock_dialog_confirm'),
    'deleteDialogMsgTpl' => $t('admin.users.delete_dialog_message'),
    'feedbackBlockedTpl' => $t('admin.users.feedback_blocked'),
    'feedbackUnblockedTpl' => $t('admin.users.feedback_unblocked'),
    'feedbackRoleChangedTpl' => $t('admin.users.feedback_role_changed'),
    'feedbackDeletedTpl' => $t('admin.users.feedback_deleted'),
    'roles' => $roleOptions,
];

$jsonFlags = JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT;
$initialJson = json_encode($dataPayload, $jsonFlags);
$i18nJson = json_encode($i18nPayload, $jsonFlags);
$filtersJson = json_encode($filters, $jsonFlags);

$fromRow = $filteredTotal === 0 ? 0 : (($activePage - 1) * $perPage) + 1;
$toRow = $filteredTotal === 0 ? 0 : min($filteredTotal, $fromRow + count($items) - 1);
$paginationText = $filteredTotal === 0
    ? $t('admin.users.pagination_summary_zero')
    : $t('admin.users.pagination_summary', ['from' => $fromRow, 'to' => $toRow, 'total' => $filteredTotal]);
?>
<?php require __DIR__ . '/partials/navigation.php'; ?>

<main
    id="main-content"
    class="admin-page"
    data-initial-payload="<?= htmlspecialchars((string) $initialJson, ENT_QUOTES, 'UTF-8') ?>"
    data-initial-filters="<?= htmlspecialchars((string) $filtersJson, ENT_QUOTES, 'UTF-8') ?>"
    data-is-global-admin="<?= $globalAdmin ? '1' : '0' ?>"
    data-i18n="<?= htmlspecialchars((string) $i18nJson, ENT_QUOTES, 'UTF-8') ?>"
>
    <div class="admin-container">
        <nav class="admin-breadcrumb desktop-only" aria-label="<?= htmlspecialchars($t('admin.users.breadcrumb_aria'), ENT_QUOTES, 'UTF-8') ?>">
            <a href="/" class="admin-breadcrumb-link"><?= htmlspecialchars($t('admin.users.breadcrumb_home'), ENT_QUOTES, 'UTF-8') ?></a>
            <span class="ikona-mask ikona-chevron-right admin-breadcrumb-sep" aria-hidden="true"></span>
            <span class="admin-breadcrumb-current" aria-current="page"><?= htmlspecialchars($t('admin.users.breadcrumb_current'), ENT_QUOTES, 'UTF-8') ?></span>
        </nav>

        <div class="admin-mobile-back mobile-only">
            <a href="/" class="admin-back-link">
                <span class="ikona-mask ikona-arrow-left" aria-hidden="true"></span>
                <span><?= htmlspecialchars($t('admin.users.back_to_portal'), ENT_QUOTES, 'UTF-8') ?></span>
            </a>
        </div>

        <nav class="admin-section-tabs" aria-label="<?= htmlspecialchars($t('admin.nav.aria'), ENT_QUOTES, 'UTF-8') ?>">
            <a href="/admin/users" class="admin-section-tab is-active" aria-current="page">
                <span class="ikona-mask ikona-user" aria-hidden="true"></span>
                <span><?= htmlspecialchars($t('admin.nav.users'), ENT_QUOTES, 'UTF-8') ?></span>
            </a>
            <a href="/admin/rooms" class="admin-section-tab">
                <span class="ikona-mask ikona-dorm" aria-hidden="true"></span>
                <span><?= htmlspecialchars($t('admin.nav.rooms'), ENT_QUOTES, 'UTF-8') ?></span>
            </a>
        </nav>

        <section class="admin-hero" aria-labelledby="admin-users-heading">
            <div class="admin-hero-copy">
                <span class="admin-hero-eyebrow"><?= htmlspecialchars($t('admin.users.hero_eyebrow'), ENT_QUOTES, 'UTF-8') ?></span>
                <h1 id="admin-users-heading" class="admin-hero-title"><?= htmlspecialchars($t('admin.users.heading'), ENT_QUOTES, 'UTF-8') ?></h1>
                <p class="admin-hero-subtitle">
                    <?= htmlspecialchars(
                        $globalAdmin
                            ? $t('admin.users.subtitle_admin')
                            : $t('admin.users.subtitle_dorm', ['dorm' => $ownDormLabel]),
                        ENT_QUOTES,
                        'UTF-8',
                    ) ?>
                </p>
            </div>

            <dl class="admin-summary-box">
                <div class="admin-summary-stat">
                    <dt class="admin-summary-label"><?= htmlspecialchars($t('admin.users.stat_all'), ENT_QUOTES, 'UTF-8') ?></dt>
                    <dd class="admin-summary-value" id="admin-stat-total"><?= (int) ($summary['total'] ?? 0) ?></dd>
                </div>
                <div class="admin-summary-stat">
                    <dt class="admin-summary-label"><?= htmlspecialchars($t('admin.users.stat_active'), ENT_QUOTES, 'UTF-8') ?></dt>
                    <dd class="admin-summary-value admin-summary-value--active" id="admin-stat-active"><?= (int) ($summary['active'] ?? 0) ?></dd>
                </div>
                <div class="admin-summary-stat">
                    <dt class="admin-summary-label"><?= htmlspecialchars($t('admin.users.stat_blocked'), ENT_QUOTES, 'UTF-8') ?></dt>
                    <dd class="admin-summary-value admin-summary-value--blocked" id="admin-stat-blocked"><?= (int) ($summary['blocked'] ?? 0) ?></dd>
                </div>
            </dl>
        </section>

        <section class="admin-card" aria-labelledby="admin-list-heading">
            <div class="admin-card-header">
                <div class="admin-list-heading-row">
                    <h2 id="admin-list-heading" class="admin-list-heading">
                        <?= htmlspecialchars(
                            $globalAdmin
                                ? $t('admin.users.list_heading')
                                : $t('admin.users.list_heading_dorm', ['dorm' => $ownDormLabel]),
                            ENT_QUOTES,
                            'UTF-8',
                        ) ?>
                    </h2>
                    <span
                        class="admin-count-badge"
                        id="admin-filtered-count"
                        role="status"
                        aria-live="polite"
                        aria-label="<?= htmlspecialchars($t('admin.users.list_count_aria', ['count' => $filteredTotal]), ENT_QUOTES, 'UTF-8') ?>"
                    ><?= $filteredTotal ?></span>
                </div>

                <div id="admin-feedback" class="ui-flash" role="status" aria-live="polite" tabindex="-1" hidden></div>

                <form id="admin-filters-form" class="admin-filters" method="get" action="/admin/users" role="search">
                    <div class="admin-filter-group admin-filter-group--search">
                        <label for="admin-search" class="admin-filter-label"><?= htmlspecialchars($t('admin.users.filter_search_label'), ENT_QUOTES, 'UTF-8') ?></label>
                        <div class="admin-search-wrap">
                            <span class="ikona-mask ikona-search admin-search-icon" aria-hidden="true"></span>
                            <input
                                type="search"
                                id="admin-search"
                                name="q"
                                class="admin-input admin-input--search"
                                maxlength="100"
                                autocomplete="off"
                                value="<?= htmlspecialchars($activeSearch, ENT_QUOTES, 'UTF-8') ?>"
                                placeholder="<?= htmlspecialchars($t('admin.users.filter_search_placeholder'), ENT_QUOTES, 'UTF-8') ?>"
                            />
                        </div>
                    </div>

                    <div class="admin-filter-pair">
                        <div class="admin-filter-group admin-filter-group--select">
                            <label for="admin-filter-status" class="admin-filter-label"><?= htmlspecialchars($t('admin.users.filter_status_label'), ENT_QUOTES, 'UTF-8') ?></label>
                            <div class="admin-select-wrap">
                                <select id="admin-filter-status" name="status" class="admin-select">
                                    <option value="all"<?= $activeStatus === 'all' ? ' selected' : '' ?>><?= htmlspecialchars($t('admin.users.filter_status_all'), ENT_QUOTES, 'UTF-8') ?></option>
                                    <option value="active"<?= $activeStatus === 'active' ? ' selected' : '' ?>><?= htmlspecialchars($t('admin.users.filter_status_active'), ENT_QUOTES, 'UTF-8') ?></option>
                                    <option value="blocked"<?= $activeStatus === 'blocked' ? ' selected' : '' ?>><?= htmlspecialchars($t('admin.users.filter_status_blocked'), ENT_QUOTES, 'UTF-8') ?></option>
                                </select>
                                <span class="ikona-mask ikona-dropdown admin-select-chevron" aria-hidden="true"></span>
                            </div>
                        </div>

                        <div class="admin-filter-group admin-filter-group--select">
                            <label for="admin-filter-role" class="admin-filter-label"><?= htmlspecialchars($t('admin.users.filter_role_label'), ENT_QUOTES, 'UTF-8') ?></label>
                            <div class="admin-select-wrap">
                                <select
                                    id="admin-filter-role"
                                    name="role"
                                    class="admin-select"
                                    <?= !$globalAdmin ? 'disabled aria-disabled="true"' : '' ?>
                                >
                                    <?php if ($globalAdmin): ?>
                                        <option value="all"<?= $activeRole === 'all' ? ' selected' : '' ?>><?= htmlspecialchars($t('admin.users.filter_role_all'), ENT_QUOTES, 'UTF-8') ?></option>
                                        <?php foreach ($roleOptions as $roleValue => $roleLabel): ?>
                                            <option value="<?= htmlspecialchars($roleValue, ENT_QUOTES, 'UTF-8') ?>"<?= $activeRole === $roleValue ? ' selected' : '' ?>>
                                                <?= htmlspecialchars($roleLabel, ENT_QUOTES, 'UTF-8') ?>
                                            </option>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <option value="student" selected><?= htmlspecialchars($t('role.student'), ENT_QUOTES, 'UTF-8') ?></option>
                                    <?php endif; ?>
                                </select>
                                <span class="ikona-mask ikona-dropdown admin-select-chevron" aria-hidden="true"></span>
                            </div>
                        </div>
                    </div>

                    <div class="admin-filter-group admin-filter-group--dorm">
                        <label for="admin-filter-dormitory" class="admin-filter-label"><?= htmlspecialchars($t('admin.users.filter_dorm_label'), ENT_QUOTES, 'UTF-8') ?></label>
                        <div class="admin-select-wrap">
                            <select
                                id="admin-filter-dormitory"
                                name="dormitory"
                                class="admin-select"
                                <?= !$globalAdmin ? 'disabled aria-disabled="true"' : '' ?>
                            >
                                <?php if ($globalAdmin): ?>
                                    <option value="all"<?= strtolower($activeDorm) === 'all' ? ' selected' : '' ?>><?= htmlspecialchars($t('admin.users.filter_dorm_all'), ENT_QUOTES, 'UTF-8') ?></option>
                                <?php endif; ?>
                                <?php foreach ($dormitoriesList as $dorm): ?>
                                    <?php
                                    $dCode = strtoupper((string) ($dorm['code'] ?? ''));
                                    $dName = trim((string) ($dorm['name'] ?? ''));
                                    $dSelected = strtoupper($activeDorm) === $dCode || (!$globalAdmin);
                                    ?>
                                    <option value="<?= htmlspecialchars($dCode, ENT_QUOTES, 'UTF-8') ?>"<?= $dSelected ? ' selected' : '' ?>>
                                        <?= htmlspecialchars(trim($dCode . ' ' . $dName), ENT_QUOTES, 'UTF-8') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <span class="ikona-mask ikona-dropdown admin-select-chevron" aria-hidden="true"></span>
                        </div>
                    </div>

                    <noscript>
                        <button type="submit" class="ui-btn ui-btn--primary"><?= htmlspecialchars($t('admin.users.filter_search_label'), ENT_QUOTES, 'UTF-8') ?></button>
                    </noscript>
                </form>
            </div>

            <div class="admin-separator" aria-hidden="true"></div>

            <div id="admin-users-region" aria-busy="false">
                <?php
                $stateId = 'admin-loading-state';
                $stateHidden = true;
                $loadingMessage = $t('admin.users.loading');
                require __DIR__ . '/partials/state-loading.php';
                ?>

                <?php
                $stateId = 'admin-error-state';
                $stateHidden = true;
                $errorTitle = $t('admin.users.error_title');
                $errorMessage = $t('admin.users.error_network');
                $errorRetryId = 'admin-retry-btn';
                $errorRetryHref = null;
                $errorRetryLabel = $t('state.retry');
                $stateHeadingTag = 'h3';
                require __DIR__ . '/partials/state-error.php';
                ?>

                <div
                    id="admin-empty-state"
                    class="ui-state ui-state--empty admin-state-pad"
                    role="status"
                    aria-live="polite"
                    <?= $items !== [] ? 'hidden' : '' ?>
                >
                    <span class="ui-state-icon" aria-hidden="true">
                        <span class="ikona-mask ikona-search"></span>
                    </span>
                    <h3 class="ui-state-title"><?= htmlspecialchars($t('admin.users.empty_title'), ENT_QUOTES, 'UTF-8') ?></h3>
                    <p class="ui-state-message"><?= htmlspecialchars($t('admin.users.empty_message'), ENT_QUOTES, 'UTF-8') ?></p>
                    <div class="ui-state-actions">
                        <button type="button" id="admin-reset-filters-btn" class="ui-btn ui-btn--secondary">
                            <?= htmlspecialchars($t('admin.users.empty_reset'), ENT_QUOTES, 'UTF-8') ?>
                        </button>
                    </div>
                </div>

                <div id="admin-table-wrap" class="admin-table-wrap"<?= $items === [] ? ' hidden' : '' ?>>
                    <table class="admin-users-table">
                        <caption class="sr-only"><?= htmlspecialchars($t('admin.users.heading'), ENT_QUOTES, 'UTF-8') ?></caption>
                        <thead>
                            <tr>
                                <th scope="col" class="admin-col-user"><?= htmlspecialchars($t('admin.users.col_user'), ENT_QUOTES, 'UTF-8') ?></th>
                                <th scope="col" class="admin-col-id"><?= htmlspecialchars($t('admin.users.col_identifier'), ENT_QUOTES, 'UTF-8') ?></th>
                                <th scope="col" class="admin-col-role"><?= htmlspecialchars($t('admin.users.col_role'), ENT_QUOTES, 'UTF-8') ?></th>
                                <th scope="col" class="admin-col-dorm"><?= htmlspecialchars($t('admin.users.col_dormitory'), ENT_QUOTES, 'UTF-8') ?></th>
                                <th scope="col" class="admin-col-status"><?= htmlspecialchars($t('admin.users.col_status'), ENT_QUOTES, 'UTF-8') ?></th>
                                <th scope="col" class="admin-col-actions"><?= htmlspecialchars($t('admin.users.col_actions'), ENT_QUOTES, 'UTF-8') ?></th>
                            </tr>
                        </thead>
                        <tbody id="admin-users-tbody">
                            <?php foreach ($items as $item): ?>
                                <?php
                                $uId = (int) ($item['id'] ?? 0);
                                $uName = (string) ($item['full_name'] ?? '');
                                $uEmail = isset($item['email']) && $item['email'] !== null && $item['email'] !== ''
                                    ? (string) $item['email']
                                    : $t('admin.users.email_missing');
                                $uIdentifier = (string) ($item['identifier'] ?? '');
                                $uRole = (string) ($item['role'] ?? 'student');
                                $uRoleLabel = (string) ($item['role_label'] ?? ($roleOptions[$uRole] ?? $uRole));
                                $uIsStaffIcon = in_array($uRole, ['administration', 'admin'], true);
                                $uDormText = trim(((string) ($item['dormitory_code'] ?? '')) . ' ' . ((string) ($item['dormitory_name'] ?? '')));
                                if ($uDormText === '') {
                                    $uDormText = $t('admin.users.no_dorm');
                                }
                                $uRoom = trim((string) ($item['room_number'] ?? ''));
                                if ($uRoom !== '') {
                                    $uDormText .= ' · ' . $t('admin.users.room_short', ['room' => $uRoom]);
                                }
                                $uBlocked = !empty($item['is_blocked']);
                                $uBlockedReason = trim((string) ($item['blocked_reason'] ?? ''));
                                $uIsSelf = !empty($item['is_self']);
                                $uCanBlock = !empty($item['can_block']);
                                $uCanChangeRole = !empty($item['can_change_role']);
                                $uCanDelete = !empty($item['can_delete']);
                                ?>
                                <tr class="admin-user-row" data-user-id="<?= $uId ?>">
                                    <td class="admin-cell admin-cell--user">
                                        <div class="admin-user-identity">
                                            <span class="admin-role-icon<?= $uIsStaffIcon ? ' admin-role-icon--staff' : '' ?>" aria-hidden="true">
                                                <span class="ikona-mask <?= $uIsStaffIcon ? 'ikona-shield' : 'ikona-user' ?>"></span>
                                            </span>
                                            <div class="admin-user-text">
                                                <span class="admin-user-name"><?= htmlspecialchars($uName, ENT_QUOTES, 'UTF-8') ?></span>
                                                <span class="admin-user-email"><?= htmlspecialchars($uEmail, ENT_QUOTES, 'UTF-8') ?></span>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="admin-cell admin-cell--id">
                                        <span class="admin-identifier-code"><?= htmlspecialchars($uIdentifier, ENT_QUOTES, 'UTF-8') ?></span>
                                    </td>
                                    <td class="admin-cell admin-cell--role">
                                        <?php if ($uCanChangeRole): ?>
                                            <div class="admin-select-wrap admin-select-wrap--compact">
                                                <select
                                                    id="admin-user-role-<?= $uId ?>"
                                                    name="role"
                                                    class="admin-select admin-select--role"
                                                    data-action="change-role"
                                                    data-user-id="<?= $uId ?>"
                                                    data-current-role="<?= htmlspecialchars($uRole, ENT_QUOTES, 'UTF-8') ?>"
                                                    aria-label="<?= htmlspecialchars($t('admin.users.role_select_aria', ['name' => $uName]), ENT_QUOTES, 'UTF-8') ?>"
                                                >
                                                    <?php foreach ($roleOptions as $rVal => $rLabel): ?>
                                                        <option value="<?= htmlspecialchars($rVal, ENT_QUOTES, 'UTF-8') ?>"<?= $uRole === $rVal ? ' selected' : '' ?>>
                                                            <?= htmlspecialchars($rLabel, ENT_QUOTES, 'UTF-8') ?>
                                                        </option>
                                                    <?php endforeach; ?>
                                                </select>
                                                <span class="ikona-mask ikona-dropdown admin-select-chevron" aria-hidden="true"></span>
                                            </div>
                                        <?php else: ?>
                                            <span class="admin-cell-text"><?= htmlspecialchars($uRoleLabel, ENT_QUOTES, 'UTF-8') ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="admin-cell admin-cell--dorm">
                                        <span class="admin-cell-text"><?= htmlspecialchars($uDormText, ENT_QUOTES, 'UTF-8') ?></span>
                                    </td>
                                    <td class="admin-cell admin-cell--status">
                                        <div class="admin-status-wrap">
                                            <span class="admin-status-pill <?= $uBlocked ? 'admin-status-pill--blocked' : 'admin-status-pill--active' ?>">
                                                <span class="admin-status-dot" aria-hidden="true"></span>
                                                <span><?= htmlspecialchars($uBlocked ? $t('admin.users.status_blocked') : $t('admin.users.status_active'), ENT_QUOTES, 'UTF-8') ?></span>
                                            </span>
                                            <?php if ($uBlocked && $uBlockedReason !== ''): ?>
                                                <span class="admin-blocked-reason" title="<?= htmlspecialchars($uBlockedReason, ENT_QUOTES, 'UTF-8') ?>">
                                                    <?= htmlspecialchars($t('admin.users.blocked_reason_prefix', ['reason' => $uBlockedReason]), ENT_QUOTES, 'UTF-8') ?>
                                                </span>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                    <td class="admin-cell admin-cell--actions">
                                        <div class="admin-row-actions">
                                            <?php if ($uIsSelf): ?>
                                                <span class="admin-self-badge"><?= htmlspecialchars($t('admin.users.self_badge'), ENT_QUOTES, 'UTF-8') ?></span>
                                            <?php else: ?>
                                                <?php if ($uCanBlock): ?>
                                                    <button
                                                        type="button"
                                                        class="admin-action-btn <?= $uBlocked ? 'admin-action-btn--unblock' : 'admin-action-btn--block' ?>"
                                                        data-action="<?= $uBlocked ? 'unblock' : 'block' ?>"
                                                        data-user-id="<?= $uId ?>"
                                                    >
                                                        <span class="ikona-mask <?= $uBlocked ? 'ikona-unlock' : 'ikona-lock' ?>" aria-hidden="true"></span>
                                                        <span><?= htmlspecialchars($uBlocked ? $t('admin.users.action_unblock') : $t('admin.users.action_block'), ENT_QUOTES, 'UTF-8') ?><span class="sr-only"> (<?= htmlspecialchars($uName, ENT_QUOTES, 'UTF-8') ?>)</span></span>
                                                    </button>
                                                <?php endif; ?>
                                                <?php if ($uCanDelete): ?>
                                                    <button
                                                        type="button"
                                                        class="admin-action-btn admin-action-btn--delete"
                                                        data-action="delete"
                                                        data-user-id="<?= $uId ?>"
                                                    >
                                                        <span class="ikona-mask ikona-trash" aria-hidden="true"></span>
                                                        <span><?= htmlspecialchars($t('admin.users.action_delete'), ENT_QUOTES, 'UTF-8') ?><span class="sr-only"> (<?= htmlspecialchars($uName, ENT_QUOTES, 'UTF-8') ?>)</span></span>
                                                    </button>
                                                <?php endif; ?>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="admin-separator" aria-hidden="true"></div>

            <div class="admin-pagination-bar">
                <p class="admin-pagination-summary" id="admin-pagination-summary"><?= htmlspecialchars($paginationText, ENT_QUOTES, 'UTF-8') ?></p>
                <nav
                    class="admin-pagination"
                    id="admin-pagination-nav"
                    aria-label="<?= htmlspecialchars($t('admin.users.pagination_aria'), ENT_QUOTES, 'UTF-8') ?>"
                >
                    <button
                        type="button"
                        class="admin-page-btn"
                        id="admin-page-prev"
                        aria-label="<?= htmlspecialchars($t('admin.users.pagination_prev'), ENT_QUOTES, 'UTF-8') ?>"
                        <?= $activePage <= 1 ? 'disabled' : '' ?>
                    >
                        <span class="ikona-mask ikona-chevron-right admin-icon-flip" aria-hidden="true"></span>
                    </button>
                    <div class="admin-page-numbers" id="admin-page-numbers">
                        <?php for ($p = 1; $p <= $totalPages; $p++): ?>
                            <button
                                type="button"
                                class="admin-page-btn<?= $p === $activePage ? ' is-active' : '' ?>"
                                data-page="<?= $p ?>"
                                aria-label="<?= htmlspecialchars($t('admin.users.pagination_page', ['page' => $p]), ENT_QUOTES, 'UTF-8') ?>"
                                <?= $p === $activePage ? 'aria-current="page"' : '' ?>
                            ><?= $p ?></button>
                        <?php endfor; ?>
                    </div>
                    <button
                        type="button"
                        class="admin-page-btn"
                        id="admin-page-next"
                        aria-label="<?= htmlspecialchars($t('admin.users.pagination_next'), ENT_QUOTES, 'UTF-8') ?>"
                        <?= $activePage >= $totalPages ? 'disabled' : '' ?>
                    >
                        <span class="ikona-mask ikona-chevron-right" aria-hidden="true"></span>
                    </button>
                </nav>
            </div>

            <div class="admin-separator" aria-hidden="true"></div>

            <div class="admin-footnote">
                <span class="ikona-mask ikona-info admin-footnote-icon" aria-hidden="true"></span>
                <p class="admin-footnote-text">
                    <?= htmlspecialchars(
                        $globalAdmin ? $t('admin.users.footnote_admin') : $t('admin.users.footnote_dorm'),
                        ENT_QUOTES,
                        'UTF-8',
                    ) ?>
                </p>
            </div>
        </section>
    </div>

    <!-- Accessible Block / Unblock Dialog -->
    <dialog
        id="admin-block-dialog"
        class="admin-dialog"
        aria-labelledby="admin-block-dialog-title"
        aria-describedby="admin-block-dialog-message"
    >
        <div class="admin-dialog-accent" aria-hidden="true"></div>
        <form id="admin-block-form" class="admin-dialog-body" method="dialog" novalidate>
            <div class="admin-dialog-header">
                <span class="admin-dialog-icon" aria-hidden="true">
                    <span class="ikona-mask ikona-lock" id="admin-block-dialog-icon"></span>
                </span>
                <h2 id="admin-block-dialog-title" class="admin-dialog-title"><?= htmlspecialchars($t('admin.users.block_dialog_title'), ENT_QUOTES, 'UTF-8') ?></h2>
            </div>
            <p id="admin-block-dialog-message" class="admin-dialog-message"></p>

            <div class="admin-dialog-field" id="admin-block-reason-group">
                <label for="admin-block-reason" class="admin-filter-label"><?= htmlspecialchars($t('admin.users.block_reason_label'), ENT_QUOTES, 'UTF-8') ?></label>
                <textarea
                    id="admin-block-reason"
                    name="reason"
                    class="admin-textarea"
                    rows="3"
                    maxlength="255"
                    placeholder="<?= htmlspecialchars($t('admin.users.block_reason_placeholder'), ENT_QUOTES, 'UTF-8') ?>"
                    aria-describedby="admin-block-reason-hint"
                ></textarea>
                <p id="admin-block-reason-hint" class="admin-dialog-hint">
                    <?= htmlspecialchars($t('admin.users.block_reason_hint', ['max' => 255]), ENT_QUOTES, 'UTF-8') ?>
                </p>
            </div>

            <div id="admin-block-error" class="admin-dialog-error" role="alert" hidden></div>

            <div class="admin-dialog-actions">
                <button type="button" class="ui-btn ui-btn--secondary" id="admin-block-cancel">
                    <?= htmlspecialchars($t('admin.users.dialog_cancel'), ENT_QUOTES, 'UTF-8') ?>
                </button>
                <button type="submit" class="ui-btn ui-btn--primary" id="admin-block-confirm">
                    <?= htmlspecialchars($t('admin.users.block_dialog_confirm'), ENT_QUOTES, 'UTF-8') ?>
                </button>
            </div>
        </form>
    </dialog>

    <?php if ($globalAdmin): ?>
        <!-- Accessible Delete Account Dialog (admin only) -->
        <dialog
            id="admin-delete-dialog"
            class="admin-dialog admin-dialog--danger"
            aria-labelledby="admin-delete-dialog-title"
            aria-describedby="admin-delete-dialog-message"
        >
            <div class="admin-dialog-accent admin-dialog-accent--danger" aria-hidden="true"></div>
            <form id="admin-delete-form" class="admin-dialog-body" method="dialog" novalidate>
                <div class="admin-dialog-header">
                    <span class="admin-dialog-icon admin-dialog-icon--danger" aria-hidden="true">
                        <span class="ikona-mask ikona-trash"></span>
                    </span>
                    <h2 id="admin-delete-dialog-title" class="admin-dialog-title"><?= htmlspecialchars($t('admin.users.delete_dialog_title'), ENT_QUOTES, 'UTF-8') ?></h2>
                </div>
                <p id="admin-delete-dialog-message" class="admin-dialog-message"></p>

                <div id="admin-delete-error" class="admin-dialog-error" role="alert" hidden></div>

                <div class="admin-dialog-actions">
                    <button type="button" class="ui-btn ui-btn--secondary" id="admin-delete-cancel">
                        <?= htmlspecialchars($t('admin.users.dialog_cancel'), ENT_QUOTES, 'UTF-8') ?>
                    </button>
                    <button type="submit" class="admin-btn-danger" id="admin-delete-confirm">
                        <?= htmlspecialchars($t('admin.users.delete_dialog_confirm'), ENT_QUOTES, 'UTF-8') ?>
                    </button>
                </div>
            </form>
        </dialog>
    <?php endif; ?>
</main>

<?php require __DIR__ . '/partials/footer.php'; ?>
<?php require __DIR__ . '/partials/mobile-nav.php'; ?>
