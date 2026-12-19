<?php
/**
 * Reusable inline error state partial (for SSR & Fetch API views).
 *
 * Optional variables:
 * - string $stateId          Element id attribute (e.g. 'reservations-error')
 * - bool   $stateHidden      Whether to render with the HTML `hidden` attribute
 * - string $errorTitle       Localized heading (defaults to 'state.error_title')
 * - string $errorMessage     Localized message (defaults to 'state.error_message')
 * - string $errorRetryId     Optional retry <button id="..."> for Fetch API modules
 * - string $errorRetryHref   Optional retry <a href="..."> for SSR pages
 * - string $errorRetryLabel  Optional retry label (defaults to 'state.retry')
 * - string $stateHeadingTag  Optional heading tag: 'h2' | 'h3' | 'p' (defaults to 'h2')
 */
$resolvedId = isset($stateId) && is_string($stateId) && trim($stateId) !== '' ? trim($stateId) : null;
$isHidden = !empty($stateHidden);
$headingTag = isset($stateHeadingTag) && in_array($stateHeadingTag, ['h2', 'h3', 'p'], true)
    ? $stateHeadingTag
    : 'h2';
$resolvedTitle = isset($errorTitle) && is_string($errorTitle) && trim($errorTitle) !== ''
    ? trim($errorTitle)
    : $t('state.error_title');
$resolvedMessage = isset($errorMessage) && is_string($errorMessage) && trim($errorMessage) !== ''
    ? trim($errorMessage)
    : $t('state.error_message');
$resolvedRetryId = isset($errorRetryId) && is_string($errorRetryId) && trim($errorRetryId) !== ''
    ? trim($errorRetryId)
    : null;
$resolvedRetryHref = isset($errorRetryHref) && is_string($errorRetryHref) && trim($errorRetryHref) !== ''
    ? trim($errorRetryHref)
    : null;
$resolvedRetryLabel = isset($errorRetryLabel) && is_string($errorRetryLabel) && trim($errorRetryLabel) !== ''
    ? trim($errorRetryLabel)
    : $t('state.retry');
?>
<div
  <?php if ($resolvedId !== null): ?>id="<?= htmlspecialchars($resolvedId, ENT_QUOTES, 'UTF-8') ?>"<?php endif; ?>
  class="ui-state ui-state--error"
  role="alert"
  aria-live="assertive"
  <?= $isHidden ? 'hidden' : '' ?>
>
  <span class="ui-state-icon ui-state-icon--error" aria-hidden="true">
    <span class="ikona-mask ikona-shield"></span>
  </span>
  <<?= $headingTag ?> class="ui-state-title"><?= htmlspecialchars($resolvedTitle, ENT_QUOTES, 'UTF-8') ?></<?= $headingTag ?>>
  <p class="ui-state-message"><?= htmlspecialchars($resolvedMessage, ENT_QUOTES, 'UTF-8') ?></p>
  <?php if ($resolvedRetryId !== null): ?>
    <div class="ui-state-actions">
      <button type="button" id="<?= htmlspecialchars($resolvedRetryId, ENT_QUOTES, 'UTF-8') ?>" class="ui-btn ui-btn--secondary">
        <?= htmlspecialchars($resolvedRetryLabel, ENT_QUOTES, 'UTF-8') ?>
      </button>
    </div>
  <?php elseif ($resolvedRetryHref !== null): ?>
    <div class="ui-state-actions">
      <a href="<?= htmlspecialchars($resolvedRetryHref, ENT_QUOTES, 'UTF-8') ?>" class="ui-btn ui-btn--secondary">
        <?= htmlspecialchars($resolvedRetryLabel, ENT_QUOTES, 'UTF-8') ?>
      </a>
    </div>
  <?php endif; ?>
</div>
