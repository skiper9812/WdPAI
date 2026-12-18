<div class="logowanie-dark">
  <main class="portal-mieszkaca">
    <aside class="uczelnia-i-domy">
      <header class="politechnika">
        <span class="symbol-uczelni"><span class="ikona ikona-mask ikona-dorm"></span></span>
        <div class="nazwa-uczelni">
          <h1 class="uczelnia"><?= htmlspecialchars($t('app.institution'), ENT_QUOTES, 'UTF-8') ?></h1>
          <span class="portal"><?= htmlspecialchars($t('app.campus_brand'), ENT_QUOTES, 'UTF-8') ?></span>
        </div>
      </header>

      <section class="wprowadzenie-do">
        <span class="semestr">
          <span class="znacznik-semestru"></span>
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
          <button type="button" class="konto-microsoft">
            <span class="microsoft">
              <img class="img" src="/img/red.svg" alt="" />
              <img class="microsoft-2" src="/img/blue.svg" alt="" />
              <img class="microsoft-3" src="/img/green.svg" alt="" />
              <img class="microsoft-4" src="/img/yellow.svg" alt="" />
            </span>
            <span class="konto-uczelniane">
              <span class="dostawca"><?= htmlspecialchars($t('auth.login.sso_microsoft'), ENT_QUOTES, 'UTF-8') ?></span>
              <span class="domena-uczelniana">(@student.pk.edu.pl)</span>
            </span>
            <span class="ikona-2 ikona-mask ikona-arrow-right"></span>
          </button>
          <button type="button" class="wze-krajowy">
            <span class="login-gov"><span class="polska">PL</span></span>
            <span class="metoda-krajowa"><?= htmlspecialchars($t('auth.login.sso_national'), ENT_QUOTES, 'UTF-8') ?></span>
          </button>
        </div>

        <div class="alternatywna-metoda">
          <span class="separator"></span>
          <span class="dane-kwaterunkowe"><?= htmlspecialchars($t('auth.login.divider'), ENT_QUOTES, 'UTF-8') ?></span>
          <span class="separator"></span>
        </div>

        <?php if (!empty($error)): ?>
          <div class="login-error" role="alert">
            <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
          </div>
        <?php endif; ?>

        <form class="dane-kwaterunkowe-2" action="/login" method="post" novalidate>
          <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken ?? '', ENT_QUOTES, 'UTF-8') ?>" />

          <div class="pole-logowania">
            <div class="etykieta-wiersz">
              <label for="dormitory_id" class="tre-2"><?= htmlspecialchars($t('auth.login.dormitory_label'), ENT_QUOTES, 'UTF-8') ?></label>
              <span class="tre-3"><?= htmlspecialchars($t('common.required'), ENT_QUOTES, 'UTF-8') ?></span>
            </div>
            <div class="pole-danych">
              <span class="ikona-3 ikona-mask ikona-house"></span>
              <select id="dormitory_id" name="dormitory_id" class="login-input login-select" required>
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
            <div class="pole-danych">
              <span class="ikona-5 ikona-mask ikona-id"></span>
              <input
                id="identifier"
                name="identifier"
                type="text"
                class="login-input"
                placeholder="<?= htmlspecialchars($t('auth.login.identifier_placeholder'), ENT_QUOTES, 'UTF-8') ?>"
                value="<?= htmlspecialchars((string) ($oldInput['identifier'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                autocomplete="username"
                required
              />
            </div>
          </div>

          <div class="pole-logowania haso-i-odzyskiwanie">
            <div class="etykieta-wiersz">
              <label for="password" class="tre-2"><?= htmlspecialchars($t('auth.login.password_label'), ENT_QUOTES, 'UTF-8') ?></label>
              <a href="#" class="tre-5 tre-5-desktop"><?= htmlspecialchars($t('auth.login.forgot_password'), ENT_QUOTES, 'UTF-8') ?></a>
            </div>
            <div class="pole-danych">
              <span class="ikona-6 ikona-mask ikona-lock"></span>
              <input
                id="password"
                name="password"
                type="password"
                class="login-input"
                placeholder="<?= htmlspecialchars($t('auth.login.password_placeholder'), ENT_QUOTES, 'UTF-8') ?>"
                autocomplete="current-password"
                required
              />
              <button
                type="button"
                id="toggle-password"
                class="ikona-7 ikona-mask ikona-eye"
                aria-label="<?= htmlspecialchars($t('auth.login.show_password'), ENT_QUOTES, 'UTF-8') ?>"
                aria-pressed="false"
                data-label-show="<?= htmlspecialchars($t('auth.login.show_password'), ENT_QUOTES, 'UTF-8') ?>"
                data-label-hide="<?= htmlspecialchars($t('auth.login.hide_password'), ENT_QUOTES, 'UTF-8') ?>"
              ></button>
            </div>
            <a href="#" class="tre-5 odzyskaj-haso nie-pami-tasz-has-a"><?= htmlspecialchars($t('auth.login.forgot_password'), ENT_QUOTES, 'UTF-8') ?></a>
          </div>

          <label class="zapamitaj-urzdzenie">
            <input
              type="checkbox"
              name="remember"
              value="1"
              class="pole-wyboru-input"
              <?= !empty($oldInput['remember']) ? 'checked' : '' ?>
              hidden
            />
            <span class="pole-wyboru"></span>
            <span class="tre-6"><?= htmlspecialchars($t('auth.login.remember'), ENT_QUOTES, 'UTF-8') ?></span>
          </label>

          <button type="submit" class="przycisk">
            <span class="etykieta"><?= htmlspecialchars($t('auth.login.submit'), ENT_QUOTES, 'UTF-8') ?></span>
            <span class="ikona-8 ikona-mask ikona-arrow-bracket"></span>
          </button>

          <aside class="certyfikat">
            <span class="ikona-9 ikona-mask ikona-shield"></span>
            <p class="zabezpieczenia"><?= htmlspecialchars($t('auth.login.cert_line1'), ENT_QUOTES, 'UTF-8') ?><br />&nbsp;&nbsp;•
              <?= htmlspecialchars($t('auth.login.cert_line2'), ENT_QUOTES, 'UTF-8') ?></p>
          </aside>
        </form>
      </div>

      <footer class="rekrutacja-i-kontakt">
        <p class="tre-7"><?= htmlspecialchars($t('auth.login.not_housed'), ENT_QUOTES, 'UTF-8') ?></p>
        <a href="#" class="tre-8"><?= htmlspecialchars($t('auth.login.recruitment_cta'), ENT_QUOTES, 'UTF-8') ?></a>
        <hr class="separator-2" />
        <div class="dyur-i-portiernia">
          <span class="kontakt-telefoniczny"><span class="ikona-mask ikona-telephone-ring"></span></span>
          <div class="portiernia">
            <span class="tre-9"><?= htmlspecialchars($t('auth.login.porter_desk'), ENT_QUOTES, 'UTF-8') ?></span>
            <span class="tre-10">+48 12 628 20 00</span>
          </div>
          <div class="pomoc-dyspozytora">
            <span class="tre-11"><?= htmlspecialchars($t('auth.login.dispatcher_title'), ENT_QUOTES, 'UTF-8') ?></span>
            <span class="tre-12"><?= htmlspecialchars($t('auth.login.dispatcher_subtitle'), ENT_QUOTES, 'UTF-8') ?></span>
          </div>
        </div>
        <div class="obszar-gestw"><span class="wskanik-gestw"></span></div>
      </footer>
    </section>
  </main>
</div>

<script>
  (function () {
    const toggleBtn = document.getElementById('toggle-password');
    const passwordInput = document.getElementById('password');
    if (toggleBtn && passwordInput) {
      toggleBtn.addEventListener('click', function () {
        const isPassword = passwordInput.type === 'password';
        passwordInput.type = isPassword ? 'text' : 'password';
        toggleBtn.setAttribute('aria-pressed', String(isPassword));
        toggleBtn.setAttribute(
          'aria-label',
          isPassword ? (toggleBtn.dataset.labelHide || '') : (toggleBtn.dataset.labelShow || '')
        );
      });
    }
    <?php if ($debugPayload !== null): ?>
    console.log('Login POST received data:', <?= json_encode($debugPayload, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>);
    <?php endif; ?>
  })();
</script>
