<?php
/**
 * Shared layout partial for standalone HTTP status pages (403, 404).
 *
 * Expected variables from caller:
 * - int    $statusCode       HTTP status code (e.g. 403, 404)
 * - string $statusVariant    Badge/icon modifier: 'info' | 'danger'
 * - string $statusIconClass  Mask icon class (e.g. 'ikona-search', 'ikona-lock')
 * - string $statusHeading    Localized <h1> heading
 * - string $statusMessage    Localized primary description
 * - string $statusHint       Localized secondary guidance
 * - string $localeRedirectTo Safe internal path for POST /locale redirect_to
 */
$isAuthenticated = !empty($currentUser);
$safeVariant = in_array($statusVariant ?? 'info', ['info', 'danger'], true) ? $statusVariant : 'info';
$safeIconClass = preg_match('/^[a-z0-9-]+$/', (string) ($statusIconClass ?? '')) === 1
    ? (string) $statusIconClass
    : 'ikona-shield';

require __DIR__ . '/status-page-header.php';
?>
  <main id="main-content" class="status-page-main">
    <section class="status-card" aria-labelledby="status-heading">
      <div class="status-code-badge status-code-badge--<?= htmlspecialchars($safeVariant, ENT_QUOTES, 'UTF-8') ?>">
        <span class="ikona-mask <?= htmlspecialchars($safeIconClass, ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></span>
        <span>HTTP <?= htmlspecialchars((string) ($statusCode ?? 404), ENT_QUOTES, 'UTF-8') ?></span>
      </div>

      <h1 id="status-heading" class="status-card-title">
        <?= htmlspecialchars((string) ($statusHeading ?? ''), ENT_QUOTES, 'UTF-8') ?>
      </h1>

      <p class="status-card-message">
        <?= htmlspecialchars((string) ($statusMessage ?? ''), ENT_QUOTES, 'UTF-8') ?>
      </p>

      <?php if (!empty($statusHint)): ?>
        <p class="status-card-hint">
          <?= htmlspecialchars((string) $statusHint, ENT_QUOTES, 'UTF-8') ?>
        </p>
      <?php endif; ?>

      <div class="status-card-actions">
        <a href="/" class="ui-btn ui-btn--primary">
          <?= htmlspecialchars($t('common.back_home'), ENT_QUOTES, 'UTF-8') ?>
        </a>
        <?php if (!$isAuthenticated): ?>
          <a href="/login" class="ui-btn ui-btn--secondary">
            <?= htmlspecialchars($t('common.sign_in'), ENT_QUOTES, 'UTF-8') ?>
          </a>
        <?php endif; ?>
      </div>
    </section>
  </main>
<?php require __DIR__ . '/status-page-footer.php'; ?>
