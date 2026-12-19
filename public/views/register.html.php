<?php
$hasError = !empty($error);
$errorId = 'register-error';
$invalidFieldsMap = is_array($invalidFields ?? null) ? array_flip($invalidFields) : [];
$isFieldInvalid = static function (string $field) use ($hasError, $invalidFieldsMap): bool {
    return $hasError && isset($invalidFieldsMap[$field]);
};
$activeLocale = (string) ($locale ?? 'pl');
$escapedCsrf = htmlspecialchars((string) ($csrfToken ?? ''), ENT_QUOTES, 'UTF-8');
$old = is_array($oldInput ?? null) ? $oldInput : [];
?>
<div class="logowanie-dark register-page">
  <main id="main-content" class="portal-mieszkaca">
    <aside class="uczelnia-i-domy">
      <header class="politechnika">
        <span class="symbol-uczelni" aria-hidden="true"><span class="ikona ikona-mask ikona-dorm"></span></span>
        <div class="nazwa-uczelni">
          <h1 class="uczelnia"><?= htmlspecialchars($t('app.institution'), ENT_QUOTES, 'UTF-8') ?></h1>
          <span class="portal"><?= htmlspecialchars($t('app.campus_brand'), ENT_QUOTES, 'UTF-8') ?></span>
        </div>
      </header>

      <section class="wprowadzenie-do">
        <span class="semestr">
          <span class="znacznik-semestru" aria-hidden="true"></span>
          <span class="okres"><?= htmlspecialchars($t('auth.login.semester_badge'), ENT_QUOTES, 'UTF-8') ?></span>
        </span>
        <h2 class="powitanie"><?= htmlspecialchars($t('auth.login.hero_title_line1'), ENT_QUOTES, 'UTF-8') ?><br /><?= htmlspecialchars($t('auth.login.hero_title_line2'), ENT_QUOTES, 'UTF-8') ?></h2>
        <p class="tre"><?= htmlspecialchars($t('auth.login.hero_description'), ENT_QUOTES, 'UTF-8') ?></p>
      </section>

      <section class="domy-studenckie-w">
        <h3 class="kampus"><?= htmlspecialchars($t('auth.login.campus_dorms_line1'), ENT_QUOTES, 'UTF-8') ?><br /><?= htmlspecialchars($t('auth.login.campus_dorms_line2'), ENT_QUOTES, 'UTF-8') ?></h3>
        <?php foreach ($dormitories ?? [] as $dorm): ?>
          <article class="dom-studencki" data-dormitory-id="<?= htmlspecialchars((string) $dorm->id(), ENT_QUOTES, 'UTF-8') ?>">
            <header class="dom-naglowek">
              <h4 class="nazwa-akademika">
                <?= htmlspecialchars($dorm->code(), ENT_QUOTES, 'UTF-8') ?><br />
                <?= htmlspecialchars($dorm->name(), ENT_QUOTES, 'UTF-8') ?>
              </h4>
              <span class="etykieta-statusu status"><?= htmlspecialchars($dorm->campus(), ENT_QUOTES, 'UTF-8') ?></span>
            </header>
            <p class="text-wrapper"><?= htmlspecialchars($dorm->description(), ENT_QUOTES, 'UTF-8') ?></p>
          </article>
        <?php endforeach; ?>
      </section>

      <div class="login-controls-bar">
        <button
          id="theme-toggle"
          class="przelacznik-motywu"
          type="button"
          aria-pressed="false"
          aria-label="<?= htmlspecialchars($t('theme.toggle_aria'), ENT_QUOTES, 'UTF-8') ?>"
          data-label-light="<?= htmlspecialchars($t('theme.light'), ENT_QUOTES, 'UTF-8') ?>"
          data-label-dark="<?= htmlspecialchars($t('theme.dark'), ENT_QUOTES, 'UTF-8') ?>"
          data-aria-to-light="<?= htmlspecialchars($t('theme.switch_to_light'), ENT_QUOTES, 'UTF-8') ?>"
          data-aria-to-dark="<?= htmlspecialchars($t('theme.switch_to_dark'), ENT_QUOTES, 'UTF-8') ?>"
        >
          <span class="ikona-motyw ikona-mask ikona-slonce" aria-hidden="true"></span>
          <span class="ikona-motyw ikona-mask ikona-ksiezyc" aria-hidden="true"></span>
          <span class="etykieta-motywu"><?= htmlspecialchars($t('theme.dark'), ENT_QUOTES, 'UTF-8') ?></span>
        </button>

        <form method="post" action="/locale" class="login-locale-form">
          <input type="hidden" name="csrf_token" value="<?= $escapedCsrf ?>" />
          <input type="hidden" name="redirect_to" value="/register" />
          <div class="login-locale-switcher" role="group" aria-label="<?= htmlspecialchars($t('locale.switcher_label'), ENT_QUOTES, 'UTF-8') ?>">
            <button
              type="submit"
              name="locale"
              value="pl"
              class="login-locale-btn<?= $activeLocale === 'pl' ? ' is-active' : '' ?>"
              aria-pressed="<?= $activeLocale === 'pl' ? 'true' : 'false' ?>"
              aria-label="<?= htmlspecialchars('PL — ' . $t('locale.switch_to_pl'), ENT_QUOTES, 'UTF-8') ?>"
              title="<?= htmlspecialchars($t('locale.switch_to_pl'), ENT_QUOTES, 'UTF-8') ?>"
            >PL</button>
            <button
              type="submit"
              name="locale"
              value="en"
              class="login-locale-btn<?= $activeLocale === 'en' ? ' is-active' : '' ?>"
              aria-pressed="<?= $activeLocale === 'en' ? 'true' : 'false' ?>"
              aria-label="<?= htmlspecialchars('EN — ' . $t('locale.switch_to_en'), ENT_QUOTES, 'UTF-8') ?>"
              title="<?= htmlspecialchars($t('locale.switch_to_en'), ENT_QUOTES, 'UTF-8') ?>"
            >EN</button>
          </div>
        </form>
      </div>
    </aside>

    <section class="logowanie-i-pomoc register-panel">
      <div class="metody-logowania register-content">
        <p class="register-mobile-eyebrow"><?= htmlspecialchars($t('auth.register.mobile_eyebrow'), ENT_QUOTES, 'UTF-8') ?></p>

        <header class="nagwek-logowania">
          <div class="tytu-i-wersja">
            <h2 class="text-wrapper-2 register-heading"><?= htmlspecialchars($t('auth.register.heading'), ENT_QUOTES, 'UTF-8') ?></h2>
            <span class="etykieta-statusu status"><?= htmlspecialchars($t('app.version'), ENT_QUOTES, 'UTF-8') ?></span>
          </div>
          <p class="text-wrapper"><?= htmlspecialchars($t('auth.register.subtitle'), ENT_QUOTES, 'UTF-8') ?></p>
        </header>

        <?php if (!empty($flash)) {
            require __DIR__ . '/partials/flash.php';
        } ?>

        <?php if ($hasError): ?>
          <div id="<?= $errorId ?>" class="login-error" role="alert">
            <?= htmlspecialchars((string) $error, ENT_QUOTES, 'UTF-8') ?>
          </div>
        <?php endif; ?>

        <div id="register-client-feedback" class="register-client-feedback" role="alert" hidden></div>

        <form
          id="register-form"
          class="dane-kwaterunkowe-2 register-form"
          action="/register"
          method="post"
          novalidate
          data-msg-summary="<?= htmlspecialchars($t('auth.register.client_validation_summary'), ENT_QUOTES, 'UTF-8') ?>"
          data-msg-short="<?= htmlspecialchars($t('auth.register.password_too_short'), ENT_QUOTES, 'UTF-8') ?>"
          data-msg-mismatch="<?= htmlspecialchars($t('auth.register.password_mismatch'), ENT_QUOTES, 'UTF-8') ?>"
        >
          <input type="hidden" name="csrf_token" value="<?= $escapedCsrf ?>" />

          <div class="pole-logowania">
            <label for="full_name" class="tre-2"><?= htmlspecialchars($t('auth.register.full_name_label'), ENT_QUOTES, 'UTF-8') ?></label>
            <div class="pole-danych<?= $isFieldInvalid('full_name') ? ' field-invalid' : '' ?>">
              <span class="register-glyph-icon" aria-hidden="true">&#9673;</span>
              <input
                id="full_name"
                name="full_name"
                type="text"
                class="login-input"
                placeholder="<?= htmlspecialchars($t('auth.register.full_name_placeholder'), ENT_QUOTES, 'UTF-8') ?>"
                value="<?= htmlspecialchars((string) ($old['full_name'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                autocomplete="name"
                maxlength="120"
                required
                <?php if ($isFieldInvalid('full_name')): ?>aria-invalid="true" aria-describedby="<?= $errorId ?>"<?php endif; ?>
              />
            </div>
          </div>

          <div class="pole-logowania">
            <label for="email" class="tre-2"><?= htmlspecialchars($t('auth.register.email_label'), ENT_QUOTES, 'UTF-8') ?></label>
            <div class="pole-danych<?= $isFieldInvalid('email') ? ' field-invalid' : '' ?>">
              <span class="register-glyph-icon" aria-hidden="true">@</span>
              <input
                id="email"
                name="email"
                type="email"
                class="login-input"
                placeholder="<?= htmlspecialchars($t('auth.register.email_placeholder'), ENT_QUOTES, 'UTF-8') ?>"
                value="<?= htmlspecialchars((string) ($old['email'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                autocomplete="email"
                maxlength="255"
                required
                <?php if ($isFieldInvalid('email')): ?>aria-invalid="true" aria-describedby="<?= $errorId ?>"<?php endif; ?>
              />
            </div>
          </div>

          <div class="pole-logowania">
            <label for="identifier" class="tre-2"><?= htmlspecialchars($t('auth.register.identifier_label'), ENT_QUOTES, 'UTF-8') ?></label>
            <div class="pole-danych<?= $isFieldInvalid('identifier') ? ' field-invalid' : '' ?>">
              <span class="ikona-5 ikona-mask ikona-id" aria-hidden="true"></span>
              <input
                id="identifier"
                name="identifier"
                type="text"
                inputmode="numeric"
                class="login-input"
                placeholder="<?= htmlspecialchars($t('auth.register.identifier_placeholder'), ENT_QUOTES, 'UTF-8') ?>"
                value="<?= htmlspecialchars((string) ($old['identifier'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                autocomplete="username"
                maxlength="64"
                required
                <?php if ($isFieldInvalid('identifier')): ?>aria-invalid="true" aria-describedby="<?= $errorId ?>"<?php endif; ?>
              />
            </div>
          </div>

          <div class="pole-logowania">
            <label for="dormitory_id" class="tre-2"><?= htmlspecialchars($t('auth.register.dormitory_label'), ENT_QUOTES, 'UTF-8') ?></label>
            <div class="pole-danych<?= $isFieldInvalid('dormitory_id') ? ' field-invalid' : '' ?>">
              <span class="ikona-3 ikona-mask ikona-house" aria-hidden="true"></span>
              <select
                id="dormitory_id"
                name="dormitory_id"
                class="login-input login-select"
                required
                <?php if ($isFieldInvalid('dormitory_id')): ?>aria-invalid="true" aria-describedby="<?= $errorId ?>"<?php endif; ?>
              >
                <option value="" disabled <?= empty($old['dormitory_id']) ? 'selected' : '' ?>><?= htmlspecialchars($t('auth.register.dormitory_placeholder'), ENT_QUOTES, 'UTF-8') ?></option>
                <?php foreach ($dormitories ?? [] as $dorm): ?>
                  <?php $selected = (string) ($old['dormitory_id'] ?? '') === (string) $dorm->id(); ?>
                  <option value="<?= htmlspecialchars((string) $dorm->id(), ENT_QUOTES, 'UTF-8') ?>" <?= $selected ? 'selected' : '' ?>>
                    <?= htmlspecialchars($dorm->displayLabel(), ENT_QUOTES, 'UTF-8') ?>
                  </option>
                <?php endforeach; ?>
              </select>
              <span class="ikona-4 ikona-mask ikona-dropdown" aria-hidden="true"></span>
            </div>
          </div>

          <div class="pole-logowania">
            <label for="password" class="tre-2"><?= htmlspecialchars($t('auth.register.password_label'), ENT_QUOTES, 'UTF-8') ?></label>
            <div class="pole-danych<?= $isFieldInvalid('password') ? ' field-invalid' : '' ?>">
              <span class="ikona-6 ikona-mask ikona-lock" aria-hidden="true"></span>
              <input
                id="password"
                name="password"
                type="password"
                class="login-input"
                placeholder="<?= htmlspecialchars($t('auth.register.password_placeholder'), ENT_QUOTES, 'UTF-8') ?>"
                autocomplete="new-password"
                minlength="8"
                maxlength="128"
                required
                <?php if ($isFieldInvalid('password')): ?>aria-invalid="true" aria-describedby="<?= $errorId ?>"<?php endif; ?>
              />
              <button
                type="button"
                id="toggle-password"
                class="ikona-7"
                aria-label="<?= htmlspecialchars($t('auth.login.show_password'), ENT_QUOTES, 'UTF-8') ?>"
                aria-pressed="false"
                data-label-show="<?= htmlspecialchars($t('auth.login.show_password'), ENT_QUOTES, 'UTF-8') ?>"
                data-label-hide="<?= htmlspecialchars($t('auth.login.hide_password'), ENT_QUOTES, 'UTF-8') ?>"
              >
                <span class="ikona-mask ikona-eye" aria-hidden="true"></span>
              </button>
            </div>
          </div>

          <div class="pole-logowania">
            <label for="password_confirm" class="tre-2"><?= htmlspecialchars($t('auth.register.password_confirm_label'), ENT_QUOTES, 'UTF-8') ?></label>
            <div class="pole-danych<?= $isFieldInvalid('password_confirm') ? ' field-invalid' : '' ?>">
              <span class="ikona-6 ikona-mask ikona-lock" aria-hidden="true"></span>
              <input
                id="password_confirm"
                name="password_confirm"
                type="password"
                class="login-input"
                placeholder="<?= htmlspecialchars($t('auth.register.password_confirm_placeholder'), ENT_QUOTES, 'UTF-8') ?>"
                autocomplete="new-password"
                minlength="8"
                maxlength="128"
                required
                <?php if ($isFieldInvalid('password_confirm')): ?>aria-invalid="true" aria-describedby="<?= $errorId ?>"<?php endif; ?>
              />
              <button
                type="button"
                id="toggle-password-confirm"
                class="ikona-7"
                aria-label="<?= htmlspecialchars($t('auth.login.show_password'), ENT_QUOTES, 'UTF-8') ?>"
                aria-pressed="false"
                data-label-show="<?= htmlspecialchars($t('auth.login.show_password'), ENT_QUOTES, 'UTF-8') ?>"
                data-label-hide="<?= htmlspecialchars($t('auth.login.hide_password'), ENT_QUOTES, 'UTF-8') ?>"
              >
                <span class="ikona-mask ikona-eye" aria-hidden="true"></span>
              </button>
            </div>
          </div>

          <p id="password-match-hint" class="register-field-hint" role="status" aria-live="polite" hidden></p>

          <label class="zapamitaj-urzdzenie register-consent<?= $isFieldInvalid('privacy_consent') ? ' field-invalid' : '' ?>" for="privacy_consent">
            <input
              id="privacy_consent"
              type="checkbox"
              name="privacy_consent"
              value="1"
              class="pole-wyboru-input sr-only"
              required
              <?= !empty($old['privacy_consent']) ? 'checked' : '' ?>
              <?php if ($isFieldInvalid('privacy_consent')): ?>aria-invalid="true" aria-describedby="<?= $errorId ?>"<?php endif; ?>
            />
            <span class="pole-wyboru" aria-hidden="true"></span>
            <span class="tre-6 register-consent-text"><?= htmlspecialchars($t('auth.register.privacy_consent'), ENT_QUOTES, 'UTF-8') ?></span>
          </label>

          <aside class="register-verification-note">
            <p class="register-verification-title"><?= htmlspecialchars($t('auth.register.verification_title'), ENT_QUOTES, 'UTF-8') ?></p>
            <p class="register-verification-body"><?= htmlspecialchars($t('auth.register.verification_body'), ENT_QUOTES, 'UTF-8') ?></p>
          </aside>

          <button type="submit" class="przycisk register-submit">
            <span class="etykieta"><?= htmlspecialchars($t('auth.register.submit'), ENT_QUOTES, 'UTF-8') ?></span>
          </button>

          <p class="register-login-prompt">
            <span><?= htmlspecialchars($t('auth.register.already_have_account'), ENT_QUOTES, 'UTF-8') ?></span>
            <a href="/login" class="register-login-link"><?= htmlspecialchars($t('auth.register.sign_in_link'), ENT_QUOTES, 'UTF-8') ?></a>
          </p>
        </form>
      </div>

      <footer class="rekrutacja-i-kontakt register-support-footer">
        <hr class="separator-2" />
        <p class="register-support-line">
          <span><?= htmlspecialchars($t('auth.register.support_question'), ENT_QUOTES, 'UTF-8') ?></span>
          <a href="tel:+48126282000" class="register-support-phone">+48 12 628 20 00</a>
        </p>
        <p class="register-support-hours"><?= htmlspecialchars($t('auth.register.support_hours'), ENT_QUOTES, 'UTF-8') ?></p>
      </footer>
    </section>
  </main>
</div>
