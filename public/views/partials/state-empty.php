<?php
/**
 * Reusable empty state partial (for SSR & Fetch API views).
 *
 * Optional variables:
 * - string $stateId           Element id attribute (e.g. 'reservations-empty')
 * - bool   $stateHidden       Whether to render with the HTML `hidden` attribute
 * - string $emptyIconClass    Mask icon class (defaults to 'ikona-calendar')
 * - string $emptyTitle        Localized heading (defaults to 'state.empty_title')
 * - string $emptyMessage      Localized description (defaults to 'state.empty_message')
 * - string $emptyActionHref   Optional CTA link URL
 * - string $emptyActionLabel  Optional CTA link label
 * - string $stateHeadingTag   Optional heading tag: 'h2' | 'h3' | 'p' (defaults to 'h2')
 */
$resolvedId = isset($stateId) && is_string($stateId) && trim($stateId) !== '' ? trim($stateId) : null;
$isHidden = !empty($stateHidden);
$headingTag = isset($stateHeadingTag) && in_array($stateHeadingTag, ['h2', 'h3', 'p'], true)
    ? $stateHeadingTag
    : 'h2';
$resolvedIcon = isset($emptyIconClass) && is_string($emptyIconClass) && preg_match('/^[a-z0-9-]+$/', $emptyIconClass) === 1
    ? $emptyIconClass
    : 'ikona-calendar';
$resolvedTitle = isset($emptyTitle) && is_string($emptyTitle) && trim($emptyTitle) !== ''
    ? trim($emptyTitle)
    : $t('state.empty_title');
$resolvedMessage = isset($emptyMessage) && is_string($emptyMessage) && trim($emptyMessage) !== ''
    ? trim($emptyMessage)
    : $t('state.empty_message');
$resolvedActionHref = isset($emptyActionHref) && is_string($emptyActionHref) && trim($emptyActionHref) !== ''
    ? trim($emptyActionHref)
    : null;
$resolvedActionLabel = isset($emptyActionLabel) && is_string($emptyActionLabel) && trim($emptyActionLabel) !== ''
    ? trim($emptyActionLabel)
    : null;
?>
<div
  <?php if ($resolvedId !== null): ?>id="<?= htmlspecialchars($resolvedId, ENT_QUOTES, 'UTF-8') ?>"<?php endif; ?>
  class="ui-state ui-state--empty"
  role="status"
  aria-live="polite"
  <?= $isHidden ? 'hidden' : '' ?>
>
  <span class="ui-state-icon" aria-hidden="true">
    <span class="ikona-mask <?= htmlspecialchars($resolvedIcon, ENT_QUOTES, 'UTF-8') ?>"></span>
  </span>
  <<?= $headingTag ?> class="ui-state-title"><?= htmlspecialchars($resolvedTitle, ENT_QUOTES, 'UTF-8') ?></<?= $headingTag ?>>
  <p class="ui-state-message"><?= htmlspecialchars($resolvedMessage, ENT_QUOTES, 'UTF-8') ?></p>
  <?php if ($resolvedActionHref !== null && $resolvedActionLabel !== null): ?>
    <div class="ui-state-actions">
      <a href="<?= htmlspecialchars($resolvedActionHref, ENT_QUOTES, 'UTF-8') ?>" class="ui-btn ui-btn--primary">
        <?= htmlspecialchars($resolvedActionLabel, ENT_QUOTES, 'UTF-8') ?>
      </a>
    </div>
  <?php endif; ?>
</div>
