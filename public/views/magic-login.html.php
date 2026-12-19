<?php
$escapedCsrf = htmlspecialchars((string) ($csrfToken ?? ''), ENT_QUOTES, 'UTF-8');
$escapedToken = htmlspecialchars((string) ($token ?? ''), ENT_QUOTES, 'UTF-8');
$isTokenValid = !empty($tokenValid);
$localeRedirectTo = '/login/magic' . ($escapedToken !== '' ? '?token=' . rawurlencode((string) ($token ?? '')) : '');
$hasError = !empty($error);

require __DIR__ . '/partials/status-page-header.php';
?>
  <main id="main-content" class="status-page-main">
    <section class="status-card" aria-labelledby="magic-heading">
      <div class="status-code-badge status-code-badge--<?= $isTokenValid ? 'info' : 'danger' ?>">
        <span class="ikona-mask ikona-shield" aria-hidden="true"></span>
        <span><?= htmlspecialchars($t('auth.magic_login.badge'), ENT_QUOTES, 'UTF-8') ?></span>
      </div>

      <h1 id="magic-heading" class="status-card-title">
        <?= htmlspecialchars($t('auth.magic_login.heading'), ENT_QUOTES, 'UTF-8') ?>
      </h1>

      <p class="status-card-message">
        <?= htmlspecialchars($t($isTokenValid ? 'auth.magic_login.subtitle' : 'auth.magic_login.invalid_token_hint'), ENT_QUOTES, 'UTF-8') ?>
      </p>

      <?php if ($hasError): ?>
        <div class="status-card-alert" role="alert">
          <?= htmlspecialchars((string) $error, ENT_QUOTES, 'UTF-8') ?>
        </div>
      <?php endif; ?>

      <?php if ($isTokenValid): ?>
        <form class="status-card-form" action="/login/magic" method="post" novalidate>
          <input type="hidden" name="csrf_token" value="<?= $escapedCsrf ?>" />
          <input type="hidden" name="token" value="<?= $escapedToken ?>" />

          <div class="status-card-actions">
            <button type="submit" class="ui-btn ui-btn--primary">
              <?= htmlspecialchars($t('auth.magic_login.submit'), ENT_QUOTES, 'UTF-8') ?>
            </button>
            <a href="/login" class="ui-btn ui-btn--secondary">
              <?= htmlspecialchars($t('common.sign_in'), ENT_QUOTES, 'UTF-8') ?>
            </a>
          </div>
        </form>
      <?php else: ?>
        <div class="status-card-actions">
          <a href="/login" class="ui-btn ui-btn--primary">
            <?= htmlspecialchars($t('common.sign_in'), ENT_QUOTES, 'UTF-8') ?>
          </a>
          <a href="/forgot-password" class="ui-btn ui-btn--secondary">
            <?= htmlspecialchars($t('auth.login.forgot_password'), ENT_QUOTES, 'UTF-8') ?>
          </a>
        </div>
      <?php endif; ?>
    </section>
  </main>
<?php require __DIR__ . '/partials/status-page-footer.php'; ?>
