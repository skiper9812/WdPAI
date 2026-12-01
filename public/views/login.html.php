<div class="logowanie-dark">
  <main class="portal-mieszkaca">
    <aside class="uczelnia-i-domy">
      <header class="politechnika">
        <span class="symbol-uczelni"><span class="ikona ikona-mask ikona-dorm"></span></span>
        <div class="nazwa-uczelni">
          <h1 class="uczelnia">Politechnika Krakowska</h1>
          <span class="portal">OSIEDLE STUDENCKIE PK</span>
        </div>
      </header>

      <section class="wprowadzenie-do">
        <span class="semestr">
          <span class="znacznik-semestru"></span>
          <span class="okres">Semestr letni 2024/2025</span>
        </span>
        <h2 class="powitanie">Witaj w Portalu Mieszkańca<br />Domów Studenckich PK</h2>
        <p class="tre">Zarządzaj rezerwacją sal wspólnych, pralniami, opłatami i sprawami kwaterunkowymi w jednym
          miejscu.</p>
      </section>

      <section class="domy-studenckie-w">
        <h3 class="kampus">DOMY STUDENCKIE W<br />KAMPUSIE</h3>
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

      <button id="theme-toggle" class="przelacznik-motywu" type="button" aria-label="Zmień motyw">
        <span class="ikona-motyw ikona-mask ikona-slonce"></span>
        <span class="ikona-motyw ikona-mask ikona-ksiezyc"></span>
        <span class="etykieta-motywu">Tryb ciemny</span>
      </button>
    </aside>

    <section class="logowanie-i-pomoc">
      <div class="metody-logowania">
        <header class="nagwek-logowania">
          <div class="tytu-i-wersja">
            <h2 class="text-wrapper-2">Logowanie do Portalu Mieszkańca</h2>
            <span class="etykieta-statusu status">Wersja 3.4</span>
          </div>
          <p class="text-wrapper">Zaloguj się kontem uczelnianym PK lub danymi kwaterunkowymi DS</p>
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
              <span class="dostawca">Konto Microsoft 365 PK</span>
              <span class="domena-uczelniana">(@student.pk.edu.pl)</span>
            </span>
            <span class="ikona-2 ikona-mask ikona-arrow-right"></span>
          </button>
          <button type="button" class="wze-krajowy">
            <span class="login-gov"><span class="polska">PL</span></span>
            <span class="metoda-krajowa">Węzeł Krajowy (login.gov.pl / mObywatel)</span>
          </button>
        </div>

        <div class="alternatywna-metoda">
          <span class="separator"></span>
          <span class="dane-kwaterunkowe">LUB ZALOGUJ SIĘ DANYMI KWATERUNKOWYMI</span>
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
              <label for="dormitory_id" class="tre-2">Wybierz Twój Dom Studencki</label>
              <span class="tre-3">Wymagane</span>
            </div>
            <div class="pole-danych">
              <span class="ikona-3 ikona-mask ikona-house"></span>
              <select id="dormitory_id" name="dormitory_id" class="login-input login-select" required>
                <option value="" disabled <?= empty($oldInput['dormitory_id']) ? 'selected' : '' ?>>Wybierz dom studencki...</option>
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
            <label for="identifier" class="tre-2">Numer albumu / PESEL / Identyfikator kwaterunkowy</label>
            <div class="pole-danych">
              <span class="ikona-5 ikona-mask ikona-id"></span>
              <input
                id="identifier"
                name="identifier"
                type="text"
                class="login-input"
                placeholder="np. 123456 lub numer umowy"
                value="<?= htmlspecialchars((string) ($oldInput['identifier'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                autocomplete="username"
                required
              />
            </div>
          </div>

          <div class="pole-logowania haso-i-odzyskiwanie">
            <div class="etykieta-wiersz">
              <label for="password" class="tre-2">Hasło dostępu</label>
              <a href="#" class="tre-5 tre-5-desktop">Nie pamiętasz hasła?</a>
            </div>
            <div class="pole-danych">
              <span class="ikona-6 ikona-mask ikona-lock"></span>
              <input
                id="password"
                name="password"
                type="password"
                class="login-input"
                placeholder="Wprowadź hasło"
                autocomplete="current-password"
                required
              />
              <button
                type="button"
                id="toggle-password"
                class="ikona-7 ikona-mask ikona-eye"
                aria-label="Pokaż hasło"
                aria-pressed="false"
              ></button>
            </div>
            <a href="#" class="tre-5 odzyskaj-haso nie-pami-tasz-has-a">Nie pamiętasz hasła?</a>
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
            <span class="tre-6">Zapamiętaj na tym urządzeniu (zgodnie z RODO PK)</span>
          </label>

          <button type="submit" class="przycisk">
            <span class="etykieta">Zaloguj się do systemu mieszkańca</span>
            <span class="ikona-8 ikona-mask ikona-arrow-bracket"></span>
          </button>

          <aside class="certyfikat">
            <span class="ikona-9 ikona-mask ikona-shield"></span>
            <p class="zabezpieczenia">Zabezpieczone certyfikatem Politechniki Krakowskiej<br />&nbsp;&nbsp;•
              Autoryzacja e-Dziekanat / USOS</p>
          </aside>
        </form>
      </div>

      <footer class="rekrutacja-i-kontakt">
        <p class="tre-7">Nie jesteś jeszcze zakwaterowany?</p>
        <a href="#" class="tre-8">Złóż wniosek o przydział pokoju w systemie rekrutacji DS →</a>
        <hr class="separator-2" />
        <div class="dyur-i-portiernia">
          <span class="kontakt-telefoniczny"><span class="ikona-mask ikona-telephone-ring"></span></span>
          <div class="portiernia">
            <span class="tre-9">Dyżur &amp; Portiernia 24/7</span>
            <span class="tre-10">+48 12 628 20 00</span>
          </div>
          <div class="pomoc-dyspozytora">
            <span class="tre-11">Dyspozytor DS</span>
            <span class="tre-12">Awaria / Pomoc</span>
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
        toggleBtn.setAttribute('aria-label', isPassword ? 'Ukryj hasło' : 'Pokaż hasło');
      });
    }
    <?php if ($debugPayload !== null): ?>
    console.log('Login POST received data:', <?= json_encode($debugPayload, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>);
    <?php endif; ?>
  })();
</script>
