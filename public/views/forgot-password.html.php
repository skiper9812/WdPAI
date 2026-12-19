<?php
$localeRedirectTo = '/forgot-password';
$escapedCsrf = htmlspecialchars((string) ($csrfToken ?? ''), ENT_QUOTES, 'UTF-8');
$hasError = !empty($error);
$errorId = 'forgot-password-error';
$invalidFieldMap = array_flip(is_array($invalidFields ?? null) ? $invalidFields : []);

require __DIR__ . '/partials/status-page-header.php';
?>
  <main id="main-content" class="status-page-main">
    <section class="status-card" aria-labelledby="forgot-heading">
      <div class="status-code-badge status-code-badge--info">
        <span class="ikona-mask ikona-lock" aria-hidden="true"></span>
        <span><?= htmlspecialchars($t('auth.forgot_password.badge'), ENT_QUOTES, 'UTF-8') ?></span>
      </div>

      <h1 id="forgot-heading" class="status-card-title">
        <?= htmlspecialchars($t('auth.forgot_password.heading'), ENT_QUOTES, 'UTF-8') ?>
      </h1>

      <p class="status-card-message">
        <?= htmlspecialchars($t('auth.forgot_password.subtitle'), ENT_QUOTES, 'UTF-8') ?>
      </p>

      <?php if (!empty($flash)) {
          require __DIR__ . '/partials/flash.php';
      } ?>

      <?php if ($hasError): ?>
        <div id="<?= $errorId ?>" class="status-card-alert" role="alert">
          <?= htmlspecialchars((string) $error, ENT_QUOTES, 'UTF-8') ?>
        </div>
      <?php endif; ?>

      <form class="status-card-form" action="/forgot-password" method="post" novalidate>
        <input type="hidden" name="csrf_token" value="<?= $escapedCsrf ?>" />

        <div class="status-card-field">
          <label for="forgot_email" class="status-card-label">
            <?= htmlspecialchars($t('auth.forgot_password.email_label'), ENT_QUOTES, 'UTF-8') ?>
          </label>
          <input
            id="forgot_email"
            name="email"
            type="email"
            class="status-card-input<?= isset($invalidFieldMap['email']) ? ' is-invalid' : '' ?>"
            placeholder="<?= htmlspecialchars($t('auth.forgot_password.email_placeholder'), ENT_QUOTES, 'UTF-8') ?>"
            value="<?= htmlspecialchars((string) ($oldEmail ?? ''), ENT_QUOTES, 'UTF-8') ?>"
            autocomplete="email"
            maxlength="255"
            required
            <?php if (isset($invalidFieldMap['email'])): ?>aria-invalid="true" aria-describedby="<?= $errorId ?>"<?php endif; ?>
          />
        </div>

        <div class="status-card-actions">
          <button type="submit" class="ui-btn ui-btn--primary">
            <?= htmlspecialchars($t('auth.forgot_password.submit'), ENT_QUOTES, 'UTF-8') ?>
          </button>
          <a href="/login" class="ui-btn ui-btn--secondary">
            <?= htmlspecialchars($t('common.sign_in'), ENT_QUOTES, 'UTF-8') ?>
          </a>
        </div>
      </form>
    </section>
  </main>
<?php require __DIR__ . '/partials/status-page-footer.php'; ?>
