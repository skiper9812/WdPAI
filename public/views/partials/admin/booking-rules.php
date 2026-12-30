<?php
/**
 * Booking rules management section for /admin/rooms.
 *
 * Expected scope:
 * - callable $t, $renderFilterHiddenFields, $buildPageUrl, $buildEditRuleUrl, $formatRuleValueDisplay
 * - string $escapedCsrf
 * - bool $globalAdmin, $isEditingRule
 * - int $ownDormId, $activePage, $jsonFlags
 * - array $dormitoriesList, $categoryLabels, $manageableRoomsList, $ruleKeyLabels, $ruleHints
 * - array $ruleFormValues, $ruleFieldErrors, $rulesItems
 * - array|null $ruleErr
 */

use App\Model\CommonRoom;
use App\Model\RoomBookingRule;

$activeRoomIdsMap = [];
foreach ($manageableRoomsList as $mRoomItem) {
    /** @var CommonRoom $mRoomItem */
    $activeRoomIdsMap[(string) $mRoomItem->id()] = true;
}

$inactiveEditingRoomOption = null;
if (
    $isEditingRule
    && $ruleFormValues['target_type'] === RoomBookingRule::TARGET_TYPE_ROOM
    && $ruleFormValues['room_id'] !== ''
    && !isset($activeRoomIdsMap[$ruleFormValues['room_id']])
) {
    $matchedRuleForRoom = $editRuleObj ?? null;
    if ($matchedRuleForRoom === null || (string) ($matchedRuleForRoom->roomId() ?? '') !== $ruleFormValues['room_id']) {
        $matchedRuleForRoom = null;
        foreach ($rulesItems as $ruleEntry) {
            /** @var RoomBookingRule $candidateRule */
            $candidateRule = $ruleEntry['rule'];
            if ((string) ($candidateRule->roomId() ?? '') === $ruleFormValues['room_id']) {
                $matchedRuleForRoom = $candidateRule;
                break;
            }
        }
    }

    if ($matchedRuleForRoom !== null) {
        $inactiveEditingRoomOption = [
            'id' => $ruleFormValues['room_id'],
            'label' => sprintf(
                '%s • %s (%s) — %s',
                (string) ($matchedRuleForRoom->dormitoryCode() ?? ''),
                (string) ($matchedRuleForRoom->roomName() ?? ''),
                (string) ($matchedRuleForRoom->roomNumber() ?? ''),
                $t('admin.rooms.status_inactive'),
            ),
        ];
    }
}
?>
<section id="booking-rules" class="admin-card" aria-labelledby="admin-rules-heading">
    <div class="admin-card-header">
        <div class="admin-list-heading-row">
            <h2 id="admin-rules-heading" class="admin-list-heading">
                <?= htmlspecialchars($t('admin.rooms.rules_heading'), ENT_QUOTES, 'UTF-8') ?>
            </h2>
            <span class="admin-count-badge">
                <span aria-hidden="true"><?= count($rulesItems) ?></span>
                <span class="sr-only"><?= htmlspecialchars($t('admin.rooms.rules_count_aria', ['count' => count($rulesItems)]), ENT_QUOTES, 'UTF-8') ?></span>
            </span>
        </div>
        <p class="admin-section-subtitle"><?= htmlspecialchars($t('admin.rooms.rules_subtitle'), ENT_QUOTES, 'UTF-8') ?></p>

        <!-- Add / Edit Booking Rule Form -->
        <div id="booking-rule-form-section" class="admin-rule-form-panel">
            <div class="admin-rule-form-header">
                <h3 id="admin-rule-form-title" class="admin-rule-form-title">
                    <?= htmlspecialchars(
                        $isEditingRule
                            ? $t('admin.rooms.rule_form_edit_title', ['id' => $ruleFormValues['rule_id']])
                            : $t('admin.rooms.rule_form_add_title'),
                        ENT_QUOTES,
                        'UTF-8',
                    ) ?>
                </h3>
                <a
                    id="admin-rule-cancel-edit"
                    href="<?= htmlspecialchars($buildPageUrl($activePage) . '#booking-rules', ENT_QUOTES, 'UTF-8') ?>"
                    class="ui-btn ui-btn--secondary admin-btn-compact"
                    <?= $isEditingRule ? '' : 'hidden' ?>
                >
                    <?= htmlspecialchars($t('admin.rooms.rule_cancel_edit'), ENT_QUOTES, 'UTF-8') ?>
                </a>
            </div>

            <?php if ($ruleErr !== null): ?>
                <div id="admin-rule-form-error" class="admin-dialog-error" role="alert">
                    <?= htmlspecialchars((string) $ruleErr['message'], ENT_QUOTES, 'UTF-8') ?>
                </div>
            <?php endif; ?>

            <form id="admin-rule-form" method="post" action="/admin/rooms/rules" class="admin-rule-form" novalidate>
                <input type="hidden" name="csrf_token" value="<?= $escapedCsrf ?>" />
                <input type="hidden" id="rule-id-input" name="rule_id" value="<?= htmlspecialchars($ruleFormValues['rule_id'], ENT_QUOTES, 'UTF-8') ?>" />
                <?php $renderFilterHiddenFields(); ?>

                <div class="admin-form-grid">
                    <div class="admin-filter-group">
                        <label for="rule-target-type" class="admin-filter-label"><?= htmlspecialchars($t('admin.rooms.rule_field_target_type'), ENT_QUOTES, 'UTF-8') ?></label>
                        <div class="admin-select-wrap">
                            <select id="rule-target-type" name="target_type" class="admin-select">
                                <option value="<?= RoomBookingRule::TARGET_TYPE_CATEGORY ?>"<?= $ruleFormValues['target_type'] === RoomBookingRule::TARGET_TYPE_CATEGORY ? ' selected' : '' ?>>
                                    <?= htmlspecialchars($t('admin.rooms.rule_target_category'), ENT_QUOTES, 'UTF-8') ?>
                                </option>
                                <option value="<?= RoomBookingRule::TARGET_TYPE_ROOM ?>"<?= $ruleFormValues['target_type'] === RoomBookingRule::TARGET_TYPE_ROOM ? ' selected' : '' ?>>
                                    <?= htmlspecialchars($t('admin.rooms.rule_target_room'), ENT_QUOTES, 'UTF-8') ?>
                                </option>
                            </select>
                            <span class="ikona-mask ikona-dropdown admin-select-chevron" aria-hidden="true"></span>
                        </div>
                    </div>

                    <?php $isRoomTarget = $ruleFormValues['target_type'] === RoomBookingRule::TARGET_TYPE_ROOM; ?>
                    <div class="admin-filter-group" id="rule-dormitory-group"<?= $isRoomTarget ? ' hidden' : '' ?>>
                        <label for="rule-dormitory" class="admin-filter-label"><?= htmlspecialchars($t('admin.rooms.rule_field_dormitory'), ENT_QUOTES, 'UTF-8') ?></label>
                        <div class="admin-select-wrap">
                            <?php if (!$globalAdmin): ?>
                                <input type="hidden" name="dormitory_id" value="<?= (int) $ownDormId ?>" />
                            <?php endif; ?>
                            <select
                                id="rule-dormitory"
                                <?= $globalAdmin ? 'name="dormitory_id"' : '' ?>
                                class="admin-select"
                                <?= (!$globalAdmin || $isRoomTarget) ? 'disabled' : '' ?><?= !$globalAdmin ? ' aria-disabled="true"' : '' ?>
                            >
                                <?php if ($globalAdmin): ?>
                                    <option value="all"<?= strtolower($ruleFormValues['dormitory_id']) === 'all' ? ' selected' : '' ?>>
                                        <?= htmlspecialchars($t('admin.rooms.rule_dorm_all'), ENT_QUOTES, 'UTF-8') ?>
                                    </option>
                                <?php endif; ?>
                                <?php foreach ($dormitoriesList as $dorm): ?>
                                    <?php
                                    $dIdStr = (string) ($dorm['id'] ?? '');
                                    $dLabel = trim(((string) ($dorm['code'] ?? '')) . ' ' . ((string) ($dorm['name'] ?? '')));
                                    $isSelected = $ruleFormValues['dormitory_id'] === $dIdStr || !$globalAdmin;
                                    ?>
                                    <option value="<?= htmlspecialchars($dIdStr, ENT_QUOTES, 'UTF-8') ?>"<?= $isSelected ? ' selected' : '' ?>>
                                        <?= htmlspecialchars($dLabel, ENT_QUOTES, 'UTF-8') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <span class="ikona-mask ikona-dropdown admin-select-chevron" aria-hidden="true"></span>
                        </div>
                    </div>

                    <div class="admin-filter-group" id="rule-category-group"<?= $isRoomTarget ? ' hidden' : '' ?>>
                        <label for="rule-category" class="admin-filter-label"><?= htmlspecialchars($t('admin.rooms.rule_field_category'), ENT_QUOTES, 'UTF-8') ?></label>
                        <div class="admin-select-wrap">
                            <select
                                id="rule-category"
                                name="category"
                                class="admin-select"
                                <?= $isRoomTarget ? 'disabled' : '' ?>
                                <?= isset($ruleFieldErrors['category']) ? 'aria-invalid="true" aria-describedby="rule-category-err"' : '' ?>
                            >
                                <?php foreach ($categoryLabels as $catVal => $catLabel): ?>
                                    <option value="<?= htmlspecialchars($catVal, ENT_QUOTES, 'UTF-8') ?>"<?= $ruleFormValues['category'] === $catVal ? ' selected' : '' ?>>
                                        <?= htmlspecialchars($catLabel, ENT_QUOTES, 'UTF-8') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <span class="ikona-mask ikona-dropdown admin-select-chevron" aria-hidden="true"></span>
                        </div>
                        <?php if (isset($ruleFieldErrors['category'])): ?>
                            <p id="rule-category-err" class="admin-field-error" role="alert">
                                <?= htmlspecialchars($ruleFieldErrors['category'], ENT_QUOTES, 'UTF-8') ?>
                            </p>
                        <?php endif; ?>
                    </div>

                    <div class="admin-filter-group" id="rule-room-group"<?= !$isRoomTarget ? ' hidden' : '' ?>>
                        <label for="rule-room-id" class="admin-filter-label"><?= htmlspecialchars($t('admin.rooms.rule_field_room'), ENT_QUOTES, 'UTF-8') ?></label>
                        <div class="admin-select-wrap">
                            <select
                                id="rule-room-id"
                                name="room_id"
                                class="admin-select"
                                <?= !$isRoomTarget ? 'disabled' : '' ?>
                                <?= isset($ruleFieldErrors['room_id']) ? 'aria-invalid="true" aria-describedby="rule-room-err"' : '' ?>
                            >
                                <option value=""><?= htmlspecialchars($t('admin.rooms.rule_field_room'), ENT_QUOTES, 'UTF-8') ?>...</option>
                                <?php foreach ($manageableRoomsList as $mRoom): ?>
                                    <?php
                                    /** @var CommonRoom $mRoom */
                                    $mRoomIdStr = (string) $mRoom->id();
                                    $mRoomLabel = sprintf(
                                        '%s • %s (%s)',
                                        $mRoom->dormitoryCode(),
                                        $mRoom->name(),
                                        $mRoom->roomNumber(),
                                    );
                                    ?>
                                    <option value="<?= htmlspecialchars($mRoomIdStr, ENT_QUOTES, 'UTF-8') ?>"<?= $ruleFormValues['room_id'] === $mRoomIdStr ? ' selected' : '' ?>>
                                        <?= htmlspecialchars($mRoomLabel, ENT_QUOTES, 'UTF-8') ?>
                                    </option>
                                <?php endforeach; ?>
                                <?php if ($inactiveEditingRoomOption !== null): ?>
                                    <option value="<?= htmlspecialchars($inactiveEditingRoomOption['id'], ENT_QUOTES, 'UTF-8') ?>" data-inactive-rule-room="1" selected>
                                        <?= htmlspecialchars($inactiveEditingRoomOption['label'], ENT_QUOTES, 'UTF-8') ?>
                                    </option>
                                <?php endif; ?>
                            </select>
                            <span class="ikona-mask ikona-dropdown admin-select-chevron" aria-hidden="true"></span>
                        </div>
                        <?php if (isset($ruleFieldErrors['room_id'])): ?>
                            <p id="rule-room-err" class="admin-field-error" role="alert">
                                <?= htmlspecialchars($ruleFieldErrors['room_id'], ENT_QUOTES, 'UTF-8') ?>
                            </p>
                        <?php endif; ?>
                    </div>

                    <div class="admin-filter-group">
                        <label for="rule-key-select" class="admin-filter-label"><?= htmlspecialchars($t('admin.rooms.rule_field_key'), ENT_QUOTES, 'UTF-8') ?></label>
                        <div class="admin-select-wrap">
                            <select
                                id="rule-key-select"
                                name="rule_key"
                                class="admin-select"
                                <?= isset($ruleFieldErrors['rule_key']) ? 'aria-invalid="true" aria-describedby="rule-key-err"' : '' ?>
                            >
                                <?php foreach ($ruleKeyLabels as $rKey => $rLabel): ?>
                                    <option value="<?= htmlspecialchars($rKey, ENT_QUOTES, 'UTF-8') ?>"<?= $ruleFormValues['rule_key'] === $rKey ? ' selected' : '' ?>>
                                        <?= htmlspecialchars($rLabel, ENT_QUOTES, 'UTF-8') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <span class="ikona-mask ikona-dropdown admin-select-chevron" aria-hidden="true"></span>
                        </div>
                        <?php if (isset($ruleFieldErrors['rule_key'])): ?>
                            <p id="rule-key-err" class="admin-field-error" role="alert">
                                <?= htmlspecialchars($ruleFieldErrors['rule_key'], ENT_QUOTES, 'UTF-8') ?>
                            </p>
                        <?php endif; ?>
                    </div>

                    <div class="admin-filter-group">
                        <label for="rule-value-input" class="admin-filter-label"><?= htmlspecialchars($t('admin.rooms.rule_field_value'), ENT_QUOTES, 'UTF-8') ?></label>
                        <input
                            type="text"
                            id="rule-value-input"
                            name="rule_value"
                            class="admin-input admin-input--padded"
                            maxlength="64"
                            required
                            value="<?= htmlspecialchars($ruleFormValues['rule_value'], ENT_QUOTES, 'UTF-8') ?>"
                            aria-describedby="rule-value-hint<?= isset($ruleFieldErrors['rule_value']) ? ' rule-value-err' : '' ?>"
                            <?= isset($ruleFieldErrors['rule_value']) ? 'aria-invalid="true"' : '' ?>
                        />
                        <div id="rule-bool-helpers" class="admin-bool-helpers" hidden>
                            <button type="button" class="admin-bool-btn" data-bool-value="true" aria-pressed="false">
                                <?= htmlspecialchars($t('admin.rooms.rule_bool_true'), ENT_QUOTES, 'UTF-8') ?>
                            </button>
                            <button type="button" class="admin-bool-btn" data-bool-value="false" aria-pressed="false">
                                <?= htmlspecialchars($t('admin.rooms.rule_bool_false'), ENT_QUOTES, 'UTF-8') ?>
                            </button>
                        </div>
                        <p id="rule-value-hint" class="admin-dialog-hint">
                            <?= htmlspecialchars($ruleHints[$ruleFormValues['rule_key']] ?? '', ENT_QUOTES, 'UTF-8') ?>
                        </p>
                        <?php if (isset($ruleFieldErrors['rule_value'])): ?>
                            <p id="rule-value-err" class="admin-field-error" role="alert">
                                <?= htmlspecialchars($ruleFieldErrors['rule_value'], ENT_QUOTES, 'UTF-8') ?>
                            </p>
                        <?php endif; ?>
                    </div>

                    <div class="admin-filter-group admin-form-grid-full">
                        <label for="rule-description-input" class="admin-filter-label"><?= htmlspecialchars($t('admin.rooms.rule_field_description'), ENT_QUOTES, 'UTF-8') ?></label>
                        <input
                            type="text"
                            id="rule-description-input"
                            name="description"
                            class="admin-input admin-input--padded"
                            maxlength="255"
                            value="<?= htmlspecialchars($ruleFormValues['description'], ENT_QUOTES, 'UTF-8') ?>"
                            placeholder="<?= htmlspecialchars($t('admin.rooms.rule_description_placeholder'), ENT_QUOTES, 'UTF-8') ?>"
                            <?= isset($ruleFieldErrors['description']) ? 'aria-invalid="true" aria-describedby="rule-desc-err"' : '' ?>
                        />
                        <?php if (isset($ruleFieldErrors['description'])): ?>
                            <p id="rule-desc-err" class="admin-field-error" role="alert">
                                <?= htmlspecialchars($ruleFieldErrors['description'], ENT_QUOTES, 'UTF-8') ?>
                            </p>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="admin-rule-form-footer">
                    <label for="rule-is-active" class="admin-checkbox-label">
                        <input
                            type="checkbox"
                            id="rule-is-active"
                            name="is_active"
                            value="1"
                            class="admin-checkbox"
                            <?= $ruleFormValues['is_active'] ? 'checked' : '' ?>
                        />
                        <span><?= htmlspecialchars($t('admin.rooms.rule_field_active'), ENT_QUOTES, 'UTF-8') ?></span>
                    </label>

                    <button type="submit" id="admin-rule-submit-btn" class="ui-btn ui-btn--primary admin-btn-compact">
                        <?= htmlspecialchars(
                            $isEditingRule
                                ? $t('admin.rooms.rule_submit_save')
                                : $t('admin.rooms.rule_submit_add'),
                            ENT_QUOTES,
                            'UTF-8',
                        ) ?>
                    </button>
                </div>
            </form>
        </div>
    </div>

    <div class="admin-separator" aria-hidden="true"></div>

    <?php if ($rulesItems === []): ?>
        <div class="ui-state ui-state--empty admin-state-pad" role="status" aria-live="polite">
            <span class="ui-state-icon" aria-hidden="true">
                <span class="ikona-mask ikona-info"></span>
            </span>
            <h3 class="ui-state-title"><?= htmlspecialchars($t('admin.rooms.rules_empty_title'), ENT_QUOTES, 'UTF-8') ?></h3>
            <p class="ui-state-message"><?= htmlspecialchars($t('admin.rooms.rules_empty_message'), ENT_QUOTES, 'UTF-8') ?></p>
        </div>
    <?php else: ?>
        <div class="admin-table-wrap">
            <table class="admin-users-table admin-rules-table">
                <caption class="sr-only"><?= htmlspecialchars($t('admin.rooms.rules_heading'), ENT_QUOTES, 'UTF-8') ?></caption>
                <thead>
                    <tr>
                        <th scope="col" class="admin-col-rule-scope"><?= htmlspecialchars($t('admin.rooms.rules_col_scope'), ENT_QUOTES, 'UTF-8') ?></th>
                        <th scope="col" class="admin-col-rule-name"><?= htmlspecialchars($t('admin.rooms.rules_col_rule'), ENT_QUOTES, 'UTF-8') ?></th>
                        <th scope="col" class="admin-col-rule-value"><?= htmlspecialchars($t('admin.rooms.rules_col_value'), ENT_QUOTES, 'UTF-8') ?></th>
                        <th scope="col" class="admin-col-rule-status"><?= htmlspecialchars($t('admin.rooms.rules_col_status'), ENT_QUOTES, 'UTF-8') ?></th>
                        <th scope="col" class="admin-col-rule-actions"><?= htmlspecialchars($t('admin.rooms.rules_col_actions'), ENT_QUOTES, 'UTF-8') ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($rulesItems as $entry): ?>
                        <?php
                        /** @var RoomBookingRule $rule */
                        $rule = $entry['rule'];
                        $canManage = !empty($entry['can_manage']);
                        $ruleId = $rule->id();
                        $ruleKeyLabel = $ruleKeyLabels[$rule->ruleKey()] ?? $rule->ruleKey();

                        if ($rule->roomId() !== null) {
                            $scopeDorm = trim(((string) $rule->dormitoryCode()) . ' ' . ((string) $rule->dormitoryName()));
                            $scopeLabel = $t('admin.rooms.rule_scope_room', [
                                'room' => (string) ($rule->roomName() ?? ''),
                                'number' => (string) ($rule->roomNumber() ?? ''),
                            ]);
                        } else {
                            $scopeDorm = $rule->dormitoryId() !== null
                                ? trim(((string) $rule->dormitoryCode()) . ' ' . ((string) $rule->dormitoryName()))
                                : $t('admin.rooms.rule_scope_campus');
                            $catKey = (string) ($rule->category() ?? 'other');
                            $scopeLabel = $t('admin.rooms.rule_scope_category', [
                                'category' => $categoryLabels[$catKey] ?? $catKey,
                            ]);
                        }

                        $ruleRoomIdStr = $rule->roomId() !== null ? (string) $rule->roomId() : '';
                        $ruleRoomLabel = '';
                        if ($ruleRoomIdStr !== '') {
                            $ruleRoomLabel = sprintf(
                                '%s • %s (%s)',
                                (string) ($rule->dormitoryCode() ?? ''),
                                (string) ($rule->roomName() ?? ''),
                                (string) ($rule->roomNumber() ?? ''),
                            );
                            if (!isset($activeRoomIdsMap[$ruleRoomIdStr])) {
                                $ruleRoomLabel .= ' — ' . $t('admin.rooms.status_inactive');
                            }
                        }

                        $ruleJson = json_encode([
                            'id' => $ruleId,
                            'target_type' => $rule->targetType(),
                            'dormitory_id' => $rule->dormitoryId() !== null ? (string) $rule->dormitoryId() : 'all',
                            'category' => (string) ($rule->category() ?? 'laundry'),
                            'room_id' => $ruleRoomIdStr,
                            'room_label' => $ruleRoomLabel,
                            'rule_key' => $rule->ruleKey(),
                            'rule_value' => $rule->ruleValue(),
                            'description' => $rule->description(),
                            'is_active' => $rule->isActive(),
                        ], $jsonFlags);
                        ?>
                        <tr class="admin-user-row admin-rule-row">
                            <td class="admin-cell admin-rule-cell--scope">
                                <div class="admin-user-text">
                                    <span class="admin-user-name"><?= htmlspecialchars($scopeDorm, ENT_QUOTES, 'UTF-8') ?></span>
                                    <span class="admin-user-email"><?= htmlspecialchars($scopeLabel, ENT_QUOTES, 'UTF-8') ?></span>
                                </div>
                            </td>
                            <td class="admin-cell admin-rule-cell--name">
                                <div class="admin-user-text">
                                    <span class="admin-user-name"><?= htmlspecialchars($ruleKeyLabel, ENT_QUOTES, 'UTF-8') ?></span>
                                    <?php if ($rule->description() !== ''): ?>
                                        <span class="admin-rule-desc"><?= htmlspecialchars($rule->description(), ENT_QUOTES, 'UTF-8') ?></span>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td class="admin-cell admin-rule-cell--value">
                                <span class="admin-identifier-code"><?= htmlspecialchars($formatRuleValueDisplay($rule), ENT_QUOTES, 'UTF-8') ?></span>
                            </td>
                            <td class="admin-cell admin-rule-cell--status">
                                <span class="admin-status-pill <?= $rule->isActive() ? 'admin-status-pill--active' : 'admin-status-pill--inactive' ?>">
                                    <span class="admin-status-dot" aria-hidden="true"></span>
                                    <span><?= htmlspecialchars(
                                        $rule->isActive()
                                            ? $t('admin.rooms.rule_status_active')
                                            : $t('admin.rooms.rule_status_inactive'),
                                        ENT_QUOTES,
                                        'UTF-8',
                                    ) ?></span>
                                </span>
                            </td>
                            <td class="admin-cell admin-rule-cell--actions">
                                <div class="admin-row-actions">
                                    <?php if (!$canManage): ?>
                                        <span class="admin-self-badge"><?= htmlspecialchars($t('admin.rooms.rule_readonly_badge'), ENT_QUOTES, 'UTF-8') ?></span>
                                    <?php else: ?>
                                        <?php $ruleAriaContext = $ruleKeyLabel . ' — ' . $scopeDorm . ', ' . $scopeLabel; ?>
                                        <a
                                            href="<?= htmlspecialchars($buildEditRuleUrl($ruleId), ENT_QUOTES, 'UTF-8') ?>"
                                            class="admin-action-btn admin-action-btn--block"
                                            data-action="edit-rule"
                                            data-rule="<?= htmlspecialchars((string) $ruleJson, ENT_QUOTES, 'UTF-8') ?>"
                                        >
                                            <span><?= htmlspecialchars($t('admin.rooms.rule_action_edit'), ENT_QUOTES, 'UTF-8') ?><span class="sr-only"> (<?= htmlspecialchars($ruleAriaContext, ENT_QUOTES, 'UTF-8') ?>)</span></span>
                                        </a>

                                        <form method="post" action="/admin/rooms/rules/<?= $ruleId ?>/toggle" class="admin-inline-form">
                                            <input type="hidden" name="csrf_token" value="<?= $escapedCsrf ?>" />
                                            <input type="hidden" name="desired_active" value="<?= $rule->isActive() ? '0' : '1' ?>" />
                                            <?php $renderFilterHiddenFields(); ?>
                                            <button
                                                type="submit"
                                                class="admin-action-btn <?= $rule->isActive() ? 'admin-action-btn--maintenance' : 'admin-action-btn--unblock' ?>"
                                            >
                                                <span><?= htmlspecialchars(
                                                    $rule->isActive()
                                                        ? $t('admin.rooms.rule_action_disable')
                                                        : $t('admin.rooms.rule_action_enable'),
                                                    ENT_QUOTES,
                                                    'UTF-8',
                                                ) ?><span class="sr-only"> (<?= htmlspecialchars($ruleAriaContext, ENT_QUOTES, 'UTF-8') ?>)</span></span>
                                            </button>
                                        </form>

                                        <form
                                            method="post"
                                            action="/admin/rooms/rules/<?= $ruleId ?>/delete"
                                            class="admin-inline-form"
                                            data-rule-delete-form="1"
                                            data-rule-label="<?= htmlspecialchars($ruleKeyLabel, ENT_QUOTES, 'UTF-8') ?>"
                                            data-rule-scope="<?= htmlspecialchars($scopeDorm . ' — ' . $scopeLabel, ENT_QUOTES, 'UTF-8') ?>"
                                        >
                                            <input type="hidden" name="csrf_token" value="<?= $escapedCsrf ?>" />
                                            <?php $renderFilterHiddenFields(); ?>
                                            <button type="submit" class="admin-action-btn admin-action-btn--delete">
                                                <span class="ikona-mask ikona-trash" aria-hidden="true"></span>
                                                <span><?= htmlspecialchars($t('admin.rooms.rule_action_delete'), ENT_QUOTES, 'UTF-8') ?><span class="sr-only"> (<?= htmlspecialchars($ruleAriaContext, ENT_QUOTES, 'UTF-8') ?>)</span></span>
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>

    <div class="admin-separator" aria-hidden="true"></div>

    <div class="admin-footnote">
        <span class="ikona-mask ikona-info admin-footnote-icon" aria-hidden="true"></span>
        <p class="admin-footnote-text">
            <?= htmlspecialchars(
                $globalAdmin ? $t('admin.rooms.footnote_admin') : $t('admin.rooms.footnote_dorm'),
                ENT_QUOTES,
                'UTF-8',
            ) ?>
        </p>
    </div>
</section>
