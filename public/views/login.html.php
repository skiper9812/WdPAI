<?php
$hasError = !empty($error);
$errorId = 'login-error';
$invalidFieldsMap = is_array($invalidFields ?? null) ? array_flip($invalidFields) : [];
$isFieldInvalid = static function (string $field) use ($hasError, $invalidFieldsMap): bool {
    return $hasError && isset($invalidFieldsMap[$field]);
};
$ssoUnavailableTitle = $t('auth.login.sso_unavailable_title');
$comingSoonLabel = $t('common.coming_soon');
$activeLocale = (string) ($locale ?? 'pl');
$escapedCsrf = htmlspecialchars((string) ($csrfToken ?? ''), ENT_QUOTES, 'UTF-8');
?>
<div class="logowanie-dark">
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
          <article class="dom-studencki">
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
          <input type="hidden" name="redirect_to" value="/login" />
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

    <section class="logowanie-i-pomoc">
      <div class="metody-logowania">
        <header class="nagwek-logowania">
          <div class="tytu-i-wersja">
            <h2 class="text-wrapper-2"><?= htmlspecialchars($t('auth.login.heading'), ENT_QUOTES, 'UTF-8') ?></h2>
            <span class="etykieta-statusu status"><?= htmlspecialchars($t('app.version'), ENT_QUOTES, 'UTF-8') ?></span>
          </div>
          <p class="text-wrapper"><?= htmlspecialchars($t('auth.login.subtitle'), ENT_QUOTES, 'UTF-8') ?></p>
        </header>

        <div class="logowanie-przez-SSO">
          <button
            type="button"
            class="konto-microsoft sso-placeholder"
            disabled
            aria-disabled="true"
            title="<?= htmlspecialchars($ssoUnavailableTitle, ENT_QUOTES, 'UTF-8') ?>"
          >
            <span class="microsoft" aria-hidden="true">
              <img class="img" src="/img/red.svg" alt="" />
              <img class="microsoft-2" src="/img/blue.svg" alt="" />
              <img class="microsoft-3" src="/img/green.svg" alt="" />
              <img class="microsoft-4" src="/img/yellow.svg" alt="" />
            </span>
            <span class="konto-uczelniane">
              <span class="dostawca"><?= htmlspecialchars($t('auth.login.sso_microsoft'), ENT_QUOTES, 'UTF-8') ?></span>
              <span class="domena-uczelniana">(@student.pk.edu.pl)</span>
            </span>
            <span class="sso-badge"><?= htmlspecialchars($comingSoonLabel, ENT_QUOTES, 'UTF-8') ?></span>
          </button>
          <button
            type="button"
            class="wze-krajowy sso-placeholder"
            disabled
            aria-disabled="true"
            title="<?= htmlspecialchars($ssoUnavailableTitle, ENT_QUOTES, 'UTF-8') ?>"
          >
            <span class="login-gov" aria-hidden="true"><span class="polska">PL</span></span>
            <span class="metoda-krajowa"><?= htmlspecialchars($t('auth.login.sso_national'), ENT_QUOTES, 'UTF-8') ?></span>
            <span class="sso-badge"><?= htmlspecialchars($comingSoonLabel, ENT_QUOTES, 'UTF-8') ?></span>
          </button>
        </div>

        <div class="alternatywna-metoda">
          <span class="separator" aria-hidden="true"></span>
          <span class="dane-kwaterunkowe"><?= htmlspecialchars($t('auth.login.divider'), ENT_QUOTES, 'UTF-8') ?></span>
          <span class="separator" aria-hidden="true"></span>
        </div>

        <?php if (!empty($flash)) {
            require __DIR__ . '/partials/flash.php';
        } ?>

        <?php if ($hasError): ?>
          <div id="<?= $errorId ?>" class="login-error" role="alert">
            <?= htmlspecialchars((string) $error, ENT_QUOTES, 'UTF-8') ?>
          </div>
        <?php endif; ?>

        <?php if (!empty($showMagicLinkOption)): ?>
          <form class="login-magic-box" action="/login/magic-link" method="post">
            <input type="hidden" name="csrf_token" value="<?= $escapedCsrf ?>" />
            <input type="hidden" name="dormitory_id" value="<?= htmlspecialchars((string) ($oldInput['dormitory_id'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" />
            <input type="hidden" name="identifier" value="<?= htmlspecialchars((string) ($oldInput['identifier'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" />
            <p class="login-magic-text"><?= htmlspecialchars($t('auth.login.magic_link_prompt'), ENT_QUOTES, 'UTF-8') ?></p>
            <button type="submit" class="login-magic-btn">
              <?= htmlspecialchars($t('auth.login.magic_link_cta'), ENT_QUOTES, 'UTF-8') ?>
            </button>
          </form>
        <?php endif; ?>

        <form class="dane-kwaterunkowe-2" action="/login" method="post" novalidate>
          <input type="hidden" name="csrf_token" value="<?= $escapedCsrf ?>" />

          <div class="pole-logowania">
            <div class="etykieta-wiersz">
              <label for="dormitory_id" class="tre-2"><?= htmlspecialchars($t('auth.login.dormitory_label'), ENT_QUOTES, 'UTF-8') ?></label>
              <span class="tre-3"><?= htmlspecialchars($t('common.required'), ENT_QUOTES, 'UTF-8') ?></span>
            </div>
            <div class="pole-danych<?= $isFieldInvalid('dormitory_id') ? ' field-invalid' : '' ?>">
              <span class="ikona-3 ikona-mask ikona-house" aria-hidden="true"></span>
              <select
                id="dormitory_id"
                name="dormitory_id"
                class="login-input login-select"
                required
                <?php if ($isFieldInvalid('dormitory_id')): ?>aria-invalid="true" aria-describedby="<?= $errorId ?>"<?php endif; ?>
              >
                <option value="" disabled <?= empty($oldInput['dormitory_id']) ? 'selected' : '' ?>><?= htmlspecialchars($t('auth.login.dormitory_placeholder'), ENT_QUOTES, 'UTF-8') ?></option>
                <?php foreach ($dormitories ?? [] as $dorm): ?>
                  <?php $selected = (string) ($oldInput['dormitory_id'] ?? '') === (string) $dorm->id(); ?>
                  <option value="<?= htmlspecialchars((string) $dorm->id(), ENT_QUOTES, 'UTF-8') ?>" <?= $selected ? 'selected' : '' ?>>
                    <?= htmlspecialchars($dorm->displayLabel(), ENT_QUOTES, 'UTF-8') ?>
                  </option>
                <?php endforeach; ?>
              </select>
              <span class="ikona-4 ikona-mask ikona-dropdown" aria-hidden="true"></span>
            </div>
          </div>

          <div class="pole-logowania">
            <label for="identifier" class="tre-2"><?= htmlspecialchars($t('auth.login.identifier_label'), ENT_QUOTES, 'UTF-8') ?></label>
            <div class="pole-danych<?= $isFieldInvalid('identifier') ? ' field-invalid' : '' ?>">
              <span class="ikona-5 ikona-mask ikona-id" aria-hidden="true"></span>
              <input
                id="identifier"
                name="identifier"
                type="text"
                class="login-input"
                placeholder="<?= htmlspecialchars($t('auth.login.identifier_placeholder'), ENT_QUOTES, 'UTF-8') ?>"
                value="<?= htmlspecialchars((string) ($oldInput['identifier'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                autocomplete="username"
                maxlength="64"
                required
                <?php if ($isFieldInvalid('identifier')): ?>aria-invalid="true" aria-describedby="<?= $errorId ?>"<?php endif; ?>
              />
            </div>
          </div>

          <div class="pole-logowania haso-i-odzyskiwanie">
            <div class="etykieta-wiersz">
              <label for="password" class="tre-2"><?= htmlspecialchars($t('auth.login.password_label'), ENT_QUOTES, 'UTF-8') ?></label>
              <a href="/forgot-password" class="tre-5 tre-5-desktop"><?= htmlspecialchars($t('auth.login.forgot_password'), ENT_QUOTES, 'UTF-8') ?></a>
            </div>
            <div class="pole-danych<?= $isFieldInvalid('password') ? ' field-invalid' : '' ?>">
              <span class="ikona-6 ikona-mask ikona-lock" aria-hidden="true"></span>
              <input
                id="password"
                name="password"
                type="password"
                class="login-input"
                placeholder="<?= htmlspecialchars($t('auth.login.password_placeholder'), ENT_QUOTES, 'UTF-8') ?>"
                autocomplete="current-password"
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
            <a href="/forgot-password" class="tre-5 odzyskaj-haso nie-pami-tasz-has-a"><?= htmlspecialchars($t('auth.login.forgot_password'), ENT_QUOTES, 'UTF-8') ?></a>
          </div>

          <label class="zapamitaj-urzdzenie" for="remember">
            <input
              id="remember"
              type="checkbox"
              name="remember"
              value="1"
              class="pole-wyboru-input sr-only"
              <?= !empty($oldInput['remember']) ? 'checked' : '' ?>
            />
            <span class="pole-wyboru" aria-hidden="true"></span>
            <span class="tre-6"><?= htmlspecialchars($t('auth.login.remember'), ENT_QUOTES, 'UTF-8') ?></span>
          </label>

          <button type="submit" class="przycisk">
            <span class="etykieta"><?= htmlspecialchars($t('auth.login.submit'), ENT_QUOTES, 'UTF-8') ?></span>
            <span class="ikona-8 ikona-mask ikona-arrow-bracket" aria-hidden="true"></span>
          </button>

          <aside class="certyfikat">
            <span class="ikona-9 ikona-mask ikona-shield" aria-hidden="true"></span>
            <p class="zabezpieczenia"><?= htmlspecialchars($t('auth.login.cert_line1'), ENT_QUOTES, 'UTF-8') ?><br />&nbsp;&nbsp;•
              <?= htmlspecialchars($t('auth.login.cert_line2'), ENT_QUOTES, 'UTF-8') ?></p>
          </aside>
        </form>
      </div>

      <footer class="rekrutacja-i-kontakt">
        <p class="tre-7"><?= htmlspecialchars($t('auth.login.not_housed'), ENT_QUOTES, 'UTF-8') ?></p>
        <a href="/register" class="tre-8"><?= htmlspecialchars($t('auth.login.recruitment_cta'), ENT_QUOTES, 'UTF-8') ?></a>
        <hr class="separator-2" />
        <div class="dyur-i-portiernia">
          <span class="kontakt-telefoniczny" aria-hidden="true"><span class="ikona-mask ikona-telephone-ring"></span></span>
          <div class="portiernia">
            <span class="tre-9"><?= htmlspecialchars($t('auth.login.porter_desk'), ENT_QUOTES, 'UTF-8') ?></span>
            <span class="tre-10">+48 12 628 20 00</span>
          </div>
          <div class="pomoc-dyspozytora">
            <span class="tre-11"><?= htmlspecialchars($t('auth.login.dispatcher_title'), ENT_QUOTES, 'UTF-8') ?></span>
            <span class="tre-12"><?= htmlspecialchars($t('auth.login.dispatcher_subtitle'), ENT_QUOTES, 'UTF-8') ?></span>
          </div>
        </div>
        <div class="obszar-gestw" aria-hidden="true"><span class="wskanik-gestw"></span></div>
      </footer>
    </section>
  </main>
</div>
