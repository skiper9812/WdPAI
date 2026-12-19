<?php
/**
 * Reusable flash alert partial for SSR views.
 *
 * Accepts either:
 * - $flashes: array<int, array{type?: string, message?: string, title?: string}>
 * - $flash:   array{type?: string, message?: string, title?: string}
 *
 * Renders nothing when no non-empty messages are provided.
 */
$flashItems = [];

if (isset($flashes) && is_array($flashes)) {
    foreach ($flashes as $item) {
        if (is_array($item)) {
            $flashItems[] = $item;
        }
    }
}

if (isset($flash) && is_array($flash) && isset($flash['message'])) {
    $flashItems[] = $flash;
}

$validFlashItems = [];
foreach ($flashItems as $item) {
    $message = isset($item['message']) && is_string($item['message']) ? trim($item['message']) : '';
    if ($message === '') {
        continue;
    }

    $rawType = isset($item['type']) && is_string($item['type']) ? strtolower(trim($item['type'])) : 'info';
    $type = in_array($rawType, ['success', 'error', 'warning', 'info'], true) ? $rawType : 'info';
    $title = isset($item['title']) && is_string($item['title']) && trim($item['title']) !== ''
        ? trim($item['title'])
        : $t('flash.type_' . $type);

    $validFlashItems[] = [
        'type' => $type,
        'title' => $title,
        'message' => $message,
    ];
}

if ($validFlashItems === []) {
    return;
}

$flashIconMap = [
    'success' => 'ikona-check',
    'error' => 'ikona-shield',
    'warning' => 'ikona-announcement',
    'info' => 'ikona-bell',
];
?>
<div class="ui-flash-list" role="region" aria-label="<?= htmlspecialchars($t('flash.region_label'), ENT_QUOTES, 'UTF-8') ?>">
  <?php foreach ($validFlashItems as $item): ?>
    <?php
    $isAlert = $item['type'] === 'error';
    $roleAttr = $isAlert ? 'alert' : 'status';
    $liveAttr = $isAlert ? 'assertive' : 'polite';
    $iconClass = $flashIconMap[$item['type']] ?? 'ikona-bell';
    ?>
    <div class="ui-flash ui-flash--<?= htmlspecialchars($item['type'], ENT_QUOTES, 'UTF-8') ?>" role="<?= $roleAttr ?>" aria-live="<?= $liveAttr ?>">
      <span class="ui-flash-icon" aria-hidden="true">
        <span class="ikona-mask <?= htmlspecialchars($iconClass, ENT_QUOTES, 'UTF-8') ?>"></span>
      </span>
      <div class="ui-flash-body">
        <strong class="ui-flash-title"><?= htmlspecialchars($item['title'], ENT_QUOTES, 'UTF-8') ?>:</strong>
        <span class="ui-flash-message"><?= htmlspecialchars($item['message'], ENT_QUOTES, 'UTF-8') ?></span>
      </div>
    </div>
  <?php endforeach; ?>
</div>
