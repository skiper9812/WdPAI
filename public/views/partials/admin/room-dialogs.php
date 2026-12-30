<?php
/**
 * Accessible confirmation dialogs for /admin/rooms.
 *
 * Expected scope:
 * - callable $t
 */
?>
<!-- Accessible Deactivate Room Confirmation Dialog -->
<dialog
    id="admin-room-status-dialog"
    class="admin-dialog admin-dialog--danger"
    aria-labelledby="admin-room-status-dialog-title"
    aria-describedby="admin-room-status-dialog-message"
>
    <div class="admin-dialog-accent admin-dialog-accent--danger" aria-hidden="true"></div>
    <div class="admin-dialog-body">
        <div class="admin-dialog-header">
            <span class="admin-dialog-icon admin-dialog-icon--danger" aria-hidden="true">
                <span class="ikona-mask ikona-trash"></span>
            </span>
            <h2 id="admin-room-status-dialog-title" class="admin-dialog-title"><?= htmlspecialchars($t('admin.rooms.deactivate_dialog_title'), ENT_QUOTES, 'UTF-8') ?></h2>
        </div>
        <p id="admin-room-status-dialog-message" class="admin-dialog-message"></p>
        <div class="admin-dialog-actions">
            <button type="button" class="ui-btn ui-btn--secondary" id="admin-room-status-cancel">
                <?= htmlspecialchars($t('admin.users.dialog_cancel'), ENT_QUOTES, 'UTF-8') ?>
            </button>
            <button type="button" class="admin-btn-danger" id="admin-room-status-confirm">
                <?= htmlspecialchars($t('admin.rooms.deactivate_dialog_confirm'), ENT_QUOTES, 'UTF-8') ?>
            </button>
        </div>
    </div>
</dialog>

<!-- Accessible Delete Booking Rule Confirmation Dialog -->
<dialog
    id="admin-rule-delete-dialog"
    class="admin-dialog admin-dialog--danger"
    aria-labelledby="admin-rule-delete-dialog-title"
    aria-describedby="admin-rule-delete-dialog-message"
>
    <div class="admin-dialog-accent admin-dialog-accent--danger" aria-hidden="true"></div>
    <div class="admin-dialog-body">
        <div class="admin-dialog-header">
            <span class="admin-dialog-icon admin-dialog-icon--danger" aria-hidden="true">
                <span class="ikona-mask ikona-trash"></span>
            </span>
            <h2 id="admin-rule-delete-dialog-title" class="admin-dialog-title"><?= htmlspecialchars($t('admin.rooms.rule_delete_dialog_title'), ENT_QUOTES, 'UTF-8') ?></h2>
        </div>
        <p id="admin-rule-delete-dialog-message" class="admin-dialog-message"></p>
        <div class="admin-dialog-actions">
            <button type="button" class="ui-btn ui-btn--secondary" id="admin-rule-delete-cancel">
                <?= htmlspecialchars($t('admin.users.dialog_cancel'), ENT_QUOTES, 'UTF-8') ?>
            </button>
            <button type="button" class="admin-btn-danger" id="admin-rule-delete-confirm">
                <?= htmlspecialchars($t('admin.rooms.rule_delete_confirm'), ENT_QUOTES, 'UTF-8') ?>
            </button>
        </div>
    </div>
</dialog>
