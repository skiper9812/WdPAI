<?php
/**
 * Single common-room management card for /admin/rooms.
 *
 * Expected scope:
 * - App\Model\CommonRoom $room
 * - callable $t, $resolveRoomPhoto, $renderFilterHiddenFields
 * - string $escapedCsrf
 * - array $categoryLabels, $upcomingCounts
 * - array|null $metadataErr, $photoErr, $deactivationConfirmErr
 */

use App\Model\CommonRoom;

$rId = $room->id();
$rName = $room->name();
$rLocation = $room->location();
$rDesc = $room->description();
$rCapacity = $room->capacity();
$rSlotMinutes = $room->slotMinutes();
$rCategory = $room->category();
$rCategoryLabel = $categoryLabels[$rCategory] ?? $rCategory;
$rStatus = $room->availabilityStatus();
$isRoomActive = $room->isActive();
$isMaintenance = $rStatus === CommonRoom::STATUS_MAINTENANCE;
$nextStatus = $isMaintenance ? CommonRoom::STATUS_AVAILABLE : CommonRoom::STATUS_MAINTENANCE;
$upcomingCount = (int) ($upcomingCounts[$rId] ?? 0);
$photoUrl = $resolveRoomPhoto($room->photoPath(), $rCategory);
$isCustomPhoto = is_string($room->photoPath()) && str_starts_with($room->photoPath(), '/uploads/rooms/');

$hasMetaErr = $metadataErr !== null && (int) ($metadataErr['roomId'] ?? 0) === $rId;
$metaErrFields = $hasMetaErr && is_array($metadataErr['fields'] ?? null) ? $metadataErr['fields'] : [];
$metaOld = $hasMetaErr && is_array($metadataErr['old'] ?? null) ? $metadataErr['old'] : [];

$formName = $hasMetaErr ? (string) ($metaOld['name'] ?? $rName) : $rName;
$formLocation = $hasMetaErr ? (string) ($metaOld['location'] ?? $rLocation) : $rLocation;
$formCapacity = $hasMetaErr ? (string) ($metaOld['capacity'] ?? (string) $rCapacity) : (string) $rCapacity;
$formSlotMinutes = $hasMetaErr ? (string) ($metaOld['slot_minutes'] ?? (string) $rSlotMinutes) : (string) $rSlotMinutes;
$formDesc = $hasMetaErr ? (string) ($metaOld['description'] ?? $rDesc) : $rDesc;

$hasPhotoErr = $photoErr !== null && (int) ($photoErr['roomId'] ?? 0) === $rId;
$hasDeactivateErr = $deactivationConfirmErr !== null && (int) ($deactivationConfirmErr['roomId'] ?? 0) === $rId;
?>
<article id="room-<?= $rId ?>" class="admin-room-card<?= !$isRoomActive ? ' admin-room-card--inactive' : '' ?>" aria-labelledby="room-title-<?= $rId ?>">
    <div class="admin-room-media">
        <div class="admin-room-photo-frame">
            <img
                src="<?= htmlspecialchars($photoUrl, ENT_QUOTES, 'UTF-8') ?>"
                alt="<?= htmlspecialchars($rName, ENT_QUOTES, 'UTF-8') ?>"
                class="admin-room-photo"
                data-room-preview="<?= $rId ?>"
                data-original-src="<?= htmlspecialchars($photoUrl, ENT_QUOTES, 'UTF-8') ?>"
                loading="lazy"
            />
            <span class="admin-room-photo-badge admin-room-photo-badge--top">
                <?= htmlspecialchars($room->dormitoryCode() . ' · ' . $room->roomNumber(), ENT_QUOTES, 'UTF-8') ?>
            </span>
            <span class="admin-room-photo-badge admin-room-photo-badge--bottom">
                <?= htmlspecialchars(
                    $isCustomPhoto
                        ? $t('admin.rooms.photo_badge_custom')
                        : $t('admin.rooms.photo_badge_default'),
                    ENT_QUOTES,
                    'UTF-8',
                ) ?>
            </span>
        </div>

        <form
            method="post"
            action="/admin/rooms/<?= $rId ?>/photo"
            enctype="multipart/form-data"
            class="admin-room-photo-form"
            data-room-photo-form="<?= $rId ?>"
            novalidate
        >
            <input type="hidden" name="csrf_token" value="<?= $escapedCsrf ?>" />
            <input type="hidden" name="MAX_FILE_SIZE" value="5242880" />
            <?php $renderFilterHiddenFields(); ?>

            <label for="room-photo-input-<?= $rId ?>" class="admin-filter-label">
                <?= htmlspecialchars($t('admin.rooms.photo_label'), ENT_QUOTES, 'UTF-8') ?>
            </label>
            <input
                type="file"
                id="room-photo-input-<?= $rId ?>"
                name="photo"
                class="admin-file-input"
                accept="image/jpeg,image/png,image/webp"
                data-room-photo-input="<?= $rId ?>"
                aria-describedby="room-photo-hint-<?= $rId ?><?= $hasPhotoErr ? ' room-photo-error-' . $rId : '' ?>"
                <?= $hasPhotoErr ? 'aria-invalid="true"' : '' ?>
                <?= !$isRoomActive ? 'disabled aria-disabled="true"' : 'required' ?>
            />
            <p id="room-photo-hint-<?= $rId ?>" class="admin-dialog-hint">
                <?= htmlspecialchars($t('admin.rooms.photo_hint'), ENT_QUOTES, 'UTF-8') ?>
            </p>
            <p
                id="room-photo-selected-<?= $rId ?>"
                class="admin-file-selected"
                role="status"
                aria-live="polite"
                hidden
            ></p>
            <p
                id="room-photo-error-<?= $rId ?>"
                class="admin-field-error"
                role="alert"
                <?= $hasPhotoErr ? '' : 'hidden' ?>
            ><?= $hasPhotoErr ? htmlspecialchars((string) $photoErr['message'], ENT_QUOTES, 'UTF-8') : '' ?></p>

            <button
                type="submit"
                class="ui-btn ui-btn--secondary admin-btn-compact admin-btn-full"
                <?= !$isRoomActive ? 'disabled aria-disabled="true"' : '' ?>
            >
                <?= htmlspecialchars($t('admin.rooms.photo_submit'), ENT_QUOTES, 'UTF-8') ?><span class="sr-only"> (<?= htmlspecialchars($rName, ENT_QUOTES, 'UTF-8') ?>)</span>
            </button>
        </form>
    </div>

    <div class="admin-room-body">
        <div class="admin-room-top">
            <div class="admin-room-title-group">
                <div class="admin-room-tags">
                    <span class="admin-room-chip"><?= htmlspecialchars(trim($room->dormitoryCode() . ' ' . $room->dormitoryName()), ENT_QUOTES, 'UTF-8') ?></span>
                    <span class="admin-room-chip"><?= htmlspecialchars($rCategoryLabel, ENT_QUOTES, 'UTF-8') ?></span>
                    <span class="admin-room-chip admin-room-chip--mono"><?= htmlspecialchars($room->code(), ENT_QUOTES, 'UTF-8') ?></span>
                </div>
                <h3 id="room-title-<?= $rId ?>" class="admin-room-title"><?= htmlspecialchars($rName, ENT_QUOTES, 'UTF-8') ?></h3>
                <p class="admin-room-location">
                    <?= htmlspecialchars(
                        $rLocation !== '' ? $rLocation : $t('admin.rooms.location_empty'),
                        ENT_QUOTES,
                        'UTF-8',
                    ) ?>
                </p>
            </div>

            <div class="admin-room-status-actions">
                <?php if (!$isRoomActive): ?>
                    <span class="admin-status-pill admin-status-pill--inactive">
                        <span class="admin-status-dot" aria-hidden="true"></span>
                        <span><?= htmlspecialchars($t('admin.rooms.status_inactive'), ENT_QUOTES, 'UTF-8') ?></span>
                    </span>
                <?php else: ?>
                    <span class="admin-status-pill <?= $isMaintenance ? 'admin-status-pill--maintenance' : 'admin-status-pill--active' ?>">
                        <span class="admin-status-dot" aria-hidden="true"></span>
                        <span><?= htmlspecialchars(
                            $isMaintenance
                                ? $t('admin.rooms.status_maintenance')
                                : $t('admin.rooms.status_available'),
                            ENT_QUOTES,
                            'UTF-8',
                        ) ?></span>
                    </span>

                    <form method="post" action="/admin/rooms/<?= $rId ?>/availability" class="admin-inline-form">
                        <input type="hidden" name="csrf_token" value="<?= $escapedCsrf ?>" />
                        <input type="hidden" name="availability_status" value="<?= htmlspecialchars($nextStatus, ENT_QUOTES, 'UTF-8') ?>" />
                        <?php $renderFilterHiddenFields(); ?>
                        <button
                            type="submit"
                            class="admin-action-btn <?= $isMaintenance ? 'admin-action-btn--unblock' : 'admin-action-btn--maintenance' ?>"
                        >
                            <span class="ikona-mask <?= $isMaintenance ? 'ikona-check' : 'ikona-broom' ?>" aria-hidden="true"></span>
                            <span><?= htmlspecialchars(
                                $isMaintenance
                                    ? $t('admin.rooms.toggle_to_available')
                                    : $t('admin.rooms.toggle_to_maintenance'),
                                ENT_QUOTES,
                                'UTF-8',
                            ) ?><span class="sr-only"> (<?= htmlspecialchars($rName, ENT_QUOTES, 'UTF-8') ?>)</span></span>
                        </button>
                    </form>
                <?php endif; ?>

                <form
                    method="post"
                    action="/admin/rooms/<?= $rId ?>/status"
                    class="admin-inline-form"
                    data-room-status-form="<?= $rId ?>"
                    data-desired-active="<?= $isRoomActive ? '0' : '1' ?>"
                    data-room-name="<?= htmlspecialchars($rName, ENT_QUOTES, 'UTF-8') ?>"
                    data-upcoming-count="<?= $upcomingCount ?>"
                >
                    <input type="hidden" name="csrf_token" value="<?= $escapedCsrf ?>" />
                    <input type="hidden" name="is_active" value="<?= $isRoomActive ? '0' : '1' ?>" />
                    <input type="hidden" name="confirm_cancel_bookings" value="0" />
                    <?php $renderFilterHiddenFields(); ?>
                    <button
                        type="submit"
                        class="admin-action-btn <?= $isRoomActive ? 'admin-action-btn--delete' : 'admin-action-btn--unblock' ?>"
                    >
                        <span class="ikona-mask <?= $isRoomActive ? 'ikona-trash' : 'ikona-check' ?>" aria-hidden="true"></span>
                        <span><?= htmlspecialchars(
                            $isRoomActive
                                ? $t('admin.rooms.action_deactivate')
                                : $t('admin.rooms.action_reactivate'),
                            ENT_QUOTES,
                            'UTF-8',
                        ) ?><span class="sr-only"> (<?= htmlspecialchars($rName, ENT_QUOTES, 'UTF-8') ?>)</span></span>
                    </button>
                </form>
            </div>
        </div>

        <?php if ($hasDeactivateErr): ?>
            <div class="admin-room-confirm-warning" role="alert">
                <p class="admin-room-confirm-warning-text">
                    <?= htmlspecialchars((string) $deactivationConfirmErr['message'], ENT_QUOTES, 'UTF-8') ?>
                </p>
                <form method="post" action="/admin/rooms/<?= $rId ?>/status" class="admin-inline-form">
                    <input type="hidden" name="csrf_token" value="<?= $escapedCsrf ?>" />
                    <input type="hidden" name="is_active" value="0" />
                    <input type="hidden" name="confirm_cancel_bookings" value="1" />
                    <?php $renderFilterHiddenFields(); ?>
                    <button type="submit" class="admin-btn-danger admin-btn-compact">
                        <?= htmlspecialchars(
                            $t('admin.rooms.confirm_deactivate_cancel_btn', [
                                'count' => (int) ($deactivationConfirmErr['count'] ?? 0),
                            ]),
                            ENT_QUOTES,
                            'UTF-8',
                        ) ?>
                    </button>
                </form>
            </div>
        <?php endif; ?>

        <?php if (!$isRoomActive): ?>
            <p class="admin-room-inactive-notice" role="status">
                <?= htmlspecialchars($t('admin.rooms.inactive_notice'), ENT_QUOTES, 'UTF-8') ?>
            </p>
        <?php endif; ?>

        <p class="admin-room-description">
            <?= htmlspecialchars(
                $rDesc !== '' ? $rDesc : $t('admin.rooms.description_empty'),
                ENT_QUOTES,
                'UTF-8',
            ) ?>
        </p>

        <div class="admin-room-specs">
            <span class="admin-room-spec"><?= htmlspecialchars($t('admin.rooms.room_number_badge', ['number' => $room->roomNumber()]), ENT_QUOTES, 'UTF-8') ?></span>
            <span class="admin-room-spec"><?= htmlspecialchars($t('admin.rooms.capacity_badge', ['max' => $rCapacity]), ENT_QUOTES, 'UTF-8') ?></span>
            <span class="admin-room-spec"><?= htmlspecialchars($t('admin.rooms.slot_badge', ['minutes' => $rSlotMinutes]), ENT_QUOTES, 'UTF-8') ?></span>
            <?php if ($isRoomActive && $upcomingCount > 0): ?>
                <span class="admin-room-spec admin-room-spec--warning">
                    <?= htmlspecialchars($t('admin.rooms.upcoming_bookings_badge', ['count' => $upcomingCount]), ENT_QUOTES, 'UTF-8') ?>
                </span>
            <?php endif; ?>
        </div>

        <?php if ($isRoomActive): ?>
        <details class="admin-room-edit-drawer"<?= $hasMetaErr ? ' open' : '' ?>>
            <summary class="admin-room-edit-summary">
                <span><?= htmlspecialchars($t('admin.rooms.edit_toggle'), ENT_QUOTES, 'UTF-8') ?></span>
                <span class="ikona-mask ikona-dropdown admin-drawer-chevron" aria-hidden="true"></span>
            </summary>

            <form method="post" action="/admin/rooms/<?= $rId ?>/metadata" class="admin-room-edit-form" novalidate>
                <input type="hidden" name="csrf_token" value="<?= $escapedCsrf ?>" />
                <?php $renderFilterHiddenFields(); ?>

                <?php if ($hasMetaErr): ?>
                    <div class="admin-dialog-error" role="alert">
                        <?= htmlspecialchars((string) $metadataErr['message'], ENT_QUOTES, 'UTF-8') ?>
                    </div>
                <?php endif; ?>

                <div class="admin-form-grid">
                    <div class="admin-filter-group">
                        <label for="room-name-<?= $rId ?>" class="admin-filter-label"><?= htmlspecialchars($t('admin.rooms.field_name'), ENT_QUOTES, 'UTF-8') ?></label>
                        <input
                            type="text"
                            id="room-name-<?= $rId ?>"
                            name="name"
                            class="admin-input admin-input--padded"
                            minlength="2"
                            maxlength="120"
                            required
                            value="<?= htmlspecialchars($formName, ENT_QUOTES, 'UTF-8') ?>"
                            <?= isset($metaErrFields['name']) ? 'aria-invalid="true" aria-describedby="room-name-err-' . $rId . '"' : '' ?>
                        />
                        <?php if (isset($metaErrFields['name'])): ?>
                            <p id="room-name-err-<?= $rId ?>" class="admin-field-error" role="alert">
                                <?= htmlspecialchars($metaErrFields['name'], ENT_QUOTES, 'UTF-8') ?>
                            </p>
                        <?php endif; ?>
                    </div>

                    <div class="admin-filter-group">
                        <label for="room-location-<?= $rId ?>" class="admin-filter-label"><?= htmlspecialchars($t('admin.rooms.field_location'), ENT_QUOTES, 'UTF-8') ?></label>
                        <input
                            type="text"
                            id="room-location-<?= $rId ?>"
                            name="location"
                            class="admin-input admin-input--padded"
                            maxlength="120"
                            value="<?= htmlspecialchars($formLocation, ENT_QUOTES, 'UTF-8') ?>"
                            <?= isset($metaErrFields['location']) ? 'aria-invalid="true" aria-describedby="room-location-err-' . $rId . '"' : '' ?>
                        />
                        <?php if (isset($metaErrFields['location'])): ?>
                            <p id="room-location-err-<?= $rId ?>" class="admin-field-error" role="alert">
                                <?= htmlspecialchars($metaErrFields['location'], ENT_QUOTES, 'UTF-8') ?>
                            </p>
                        <?php endif; ?>
                    </div>

                    <div class="admin-filter-group">
                        <label for="room-capacity-<?= $rId ?>" class="admin-filter-label"><?= htmlspecialchars($t('admin.rooms.field_capacity'), ENT_QUOTES, 'UTF-8') ?></label>
                        <input
                            type="number"
                            id="room-capacity-<?= $rId ?>"
                            name="capacity"
                            class="admin-input admin-input--padded"
                            min="1"
                            max="500"
                            required
                            value="<?= htmlspecialchars($formCapacity, ENT_QUOTES, 'UTF-8') ?>"
                            <?= isset($metaErrFields['capacity']) ? 'aria-invalid="true" aria-describedby="room-capacity-err-' . $rId . '"' : '' ?>
                        />
                        <?php if (isset($metaErrFields['capacity'])): ?>
                            <p id="room-capacity-err-<?= $rId ?>" class="admin-field-error" role="alert">
                                <?= htmlspecialchars($metaErrFields['capacity'], ENT_QUOTES, 'UTF-8') ?>
                            </p>
                        <?php endif; ?>
                    </div>

                    <div class="admin-filter-group">
                        <label for="room-slot-<?= $rId ?>" class="admin-filter-label"><?= htmlspecialchars($t('admin.rooms.field_slot_minutes'), ENT_QUOTES, 'UTF-8') ?></label>
                        <div class="admin-select-wrap">
                            <select
                                id="room-slot-<?= $rId ?>"
                                name="slot_minutes"
                                class="admin-select"
                                <?= isset($metaErrFields['slot_minutes']) ? 'aria-invalid="true" aria-describedby="room-slot-err-' . $rId . '"' : '' ?>
                            >
                                <?php foreach (CommonRoom::VALID_SLOT_MINUTES as $minutesOpt): ?>
                                    <option value="<?= $minutesOpt ?>"<?= (string) $minutesOpt === $formSlotMinutes ? ' selected' : '' ?>>
                                        <?= htmlspecialchars($t('admin.rooms.slot_minutes_option', ['minutes' => $minutesOpt]), ENT_QUOTES, 'UTF-8') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <span class="ikona-mask ikona-dropdown admin-select-chevron" aria-hidden="true"></span>
                        </div>
                        <?php if (isset($metaErrFields['slot_minutes'])): ?>
                            <p id="room-slot-err-<?= $rId ?>" class="admin-field-error" role="alert">
                                <?= htmlspecialchars($metaErrFields['slot_minutes'], ENT_QUOTES, 'UTF-8') ?>
                            </p>
                        <?php endif; ?>
                    </div>

                    <div class="admin-filter-group admin-form-grid-full">
                        <label for="room-desc-<?= $rId ?>" class="admin-filter-label"><?= htmlspecialchars($t('admin.rooms.field_description'), ENT_QUOTES, 'UTF-8') ?></label>
                        <textarea
                            id="room-desc-<?= $rId ?>"
                            name="description"
                            class="admin-textarea"
                            rows="3"
                            maxlength="1000"
                            <?= isset($metaErrFields['description']) ? 'aria-invalid="true" aria-describedby="room-desc-err-' . $rId . '"' : '' ?>
                        ><?= htmlspecialchars($formDesc, ENT_QUOTES, 'UTF-8') ?></textarea>
                        <?php if (isset($metaErrFields['description'])): ?>
                            <p id="room-desc-err-<?= $rId ?>" class="admin-field-error" role="alert">
                                <?= htmlspecialchars($metaErrFields['description'], ENT_QUOTES, 'UTF-8') ?>
                            </p>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="admin-form-submit-row">
                    <button type="submit" class="ui-btn ui-btn--primary admin-btn-compact">
                        <?= htmlspecialchars($t('admin.rooms.edit_submit'), ENT_QUOTES, 'UTF-8') ?><span class="sr-only"> (<?= htmlspecialchars($rName, ENT_QUOTES, 'UTF-8') ?>)</span>
                    </button>
                </div>
            </form>
        </details>
        <?php endif; ?>
    </div>
</article>
