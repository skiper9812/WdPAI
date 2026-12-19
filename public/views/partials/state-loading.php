<?php
/**
 * Reusable loading state partial (for SSR & Fetch API views).
 *
 * Optional variables:
 * - string $stateId         Element id attribute (e.g. 'reservations-loading')
 * - bool   $stateHidden     Whether to render with the HTML `hidden` attribute
 * - string $loadingMessage  Localized loading text (defaults to 'state.loading')
 */
$resolvedId = isset($stateId) && is_string($stateId) && trim($stateId) !== '' ? trim($stateId) : null;
$isHidden = !empty($stateHidden);
$resolvedMessage = isset($loadingMessage) && is_string($loadingMessage) && trim($loadingMessage) !== ''
    ? trim($loadingMessage)
    : $t('state.loading');
?>
<div
  <?php if ($resolvedId !== null): ?>id="<?= htmlspecialchars($resolvedId, ENT_QUOTES, 'UTF-8') ?>"<?php endif; ?>
  class="ui-state ui-state--loading"
  role="status"
  aria-live="polite"
  aria-busy="true"
  <?= $isHidden ? 'hidden' : '' ?>
>
  <span class="ui-spinner" aria-hidden="true"></span>
  <p class="ui-state-message"><?= htmlspecialchars($resolvedMessage, ENT_QUOTES, 'UTF-8') ?></p>
</div>
