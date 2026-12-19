<?php
$escapedCsrf = htmlspecialchars((string) ($csrfToken ?? ''), ENT_QUOTES, 'UTF-8');
$escapedToken = htmlspecialchars((string) ($token ?? ''), ENT_QUOTES, 'UTF-8');
$isTokenValid = !empty($tokenValid);
$localeRedirectTo = '/reset-password' . ($escapedToken !== '' ? '?token=' . rawurlencode((string) ($token ?? '')) : '');
$hasError = !empty($error);
$errorId = 'reset-password-error';
$invalidFieldMap = array_flip(is_array($invalidFields ?? null) ? $invalidFields : []);

require __DIR__ . '/partials/status-page-header.php';
?>
  <main id="main-content" class="status-page-main">
    <section class="status-card" aria-labelledby="reset-heading">
      <div class="status-code-badge status-code-badge--<?= $isTokenValid ? 'info' : 'danger' ?>">
        <span class="ikona-mask ikona-lock" aria-hidden="true"></span>
        <span><?= htmlspecialchars($t('auth.reset_password.badge'), ENT_QUOTES, 'UTF-8') ?></span>
      </div>

      <h1 id="reset-heading" class="status-card-title">
        <?= htmlspecialchars($t('auth.reset_password.heading'), ENT_QUOTES, 'UTF-8') ?>
      </h1>

      <p class="status-card-message">
        <?= htmlspecialchars($t($isTokenValid ? 'auth.reset_password.subtitle' : 'auth.reset_password.invalid_token_hint'), ENT_QUOTES, 'UTF-8') ?>
      </p>

      <?php if ($hasError): ?>
        <div id="<?= $errorId ?>" class="status-card-alert" role="alert">
          <?= htmlspecialchars((string) $error, ENT_QUOTES, 'UTF-8') ?>
        </div>
      <?php endif; ?>

      <?php if ($isTokenValid): ?>
        <form class="status-card-form" action="/reset-password" method="post" novalidate>
          <input type="hidden" name="csrf_token" value="<?= $escapedCsrf ?>" />
          <input type="hidden" name="token" value="<?= $escapedToken ?>" />

          <div class="status-card-field">
            <label for="reset_password" class="status-card-label">
              <?= htmlspecialchars($t('auth.reset_password.password_label'), ENT_QUOTES, 'UTF-8') ?>
            </label>
            <div class="status-card-input-wrap">
              <input
                id="reset_password"
                name="password"
                type="password"
                class="status-card-input status-card-input--password<?= isset($invalidFieldMap['password']) ? ' is-invalid' : '' ?>"
                placeholder="<?= htmlspecialchars($t('auth.register.password_placeholder'), ENT_QUOTES, 'UTF-8') ?>"
                autocomplete="new-password"
                minlength="8"
                maxlength="128"
                required
                <?php if (isset($invalidFieldMap['password'])): ?>aria-invalid="true" aria-describedby="<?= $errorId ?>"<?php endif; ?>
              />
              <button
                type="button"
                class="status-card-eye-btn"
                data-password-toggle
                data-target="reset_password"
                aria-label="<?= htmlspecialchars($t('auth.login.show_password'), ENT_QUOTES, 'UTF-8') ?>"
                aria-pressed="false"
                data-label-show="<?= htmlspecialchars($t('auth.login.show_password'), ENT_QUOTES, 'UTF-8') ?>"
                data-label-hide="<?= htmlspecialchars($t('auth.login.hide_password'), ENT_QUOTES, 'UTF-8') ?>"
              >
                <span class="ikona-mask ikona-eye" aria-hidden="true"></span>
              </button>
            </div>
          </div>

          <div class="status-card-field">
            <label for="reset_password_confirm" class="status-card-label">
              <?= htmlspecialchars($t('auth.reset_password.password_confirm_label'), ENT_QUOTES, 'UTF-8') ?>
            </label>
            <div class="status-card-input-wrap">
              <input
                id="reset_password_confirm"
                name="password_confirm"
                type="password"
                class="status-card-input status-card-input--password<?= isset($invalidFieldMap['password_confirm']) ? ' is-invalid' : '' ?>"
                placeholder="<?= htmlspecialchars($t('auth.register.password_confirm_placeholder'), ENT_QUOTES, 'UTF-8') ?>"
                autocomplete="new-password"
                minlength="8"
                maxlength="128"
                required
                <?php if (isset($invalidFieldMap['password_confirm'])): ?>aria-invalid="true" aria-describedby="<?= $errorId ?>"<?php endif; ?>
              />
              <button
                type="button"
                class="status-card-eye-btn"
                data-password-toggle
                data-target="reset_password_confirm"
                aria-label="<?= htmlspecialchars($t('auth.login.show_password'), ENT_QUOTES, 'UTF-8') ?>"
                aria-pressed="false"
                data-label-show="<?= htmlspecialchars($t('auth.login.show_password'), ENT_QUOTES, 'UTF-8') ?>"
                data-label-hide="<?= htmlspecialchars($t('auth.login.hide_password'), ENT_QUOTES, 'UTF-8') ?>"
              >
                <span class="ikona-mask ikona-eye" aria-hidden="true"></span>
              </button>
            </div>
          </div>

          <div class="status-card-actions">
            <button type="submit" class="ui-btn ui-btn--primary">
              <?= htmlspecialchars($t('auth.reset_password.submit'), ENT_QUOTES, 'UTF-8') ?>
            </button>
            <a href="/login" class="ui-btn ui-btn--secondary">
              <?= htmlspecialchars($t('common.sign_in'), ENT_QUOTES, 'UTF-8') ?>
            </a>
          </div>
        </form>
      <?php else: ?>
        <div class="status-card-actions">
          <a href="/forgot-password" class="ui-btn ui-btn--primary">
            <?= htmlspecialchars($t('auth.reset_password.request_new'), ENT_QUOTES, 'UTF-8') ?>
          </a>
          <a href="/login" class="ui-btn ui-btn--secondary">
            <?= htmlspecialchars($t('common.sign_in'), ENT_QUOTES, 'UTF-8') ?>
          </a>
        </div>
      <?php endif; ?>
    </section>
  </main>
<?php require __DIR__ . '/partials/status-page-footer.php'; ?>
