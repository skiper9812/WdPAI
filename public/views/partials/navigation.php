<header class="nawigacja-portalu">
    <div class="nav-container">
        <div class="nav-brand">
            <div class="symbol-uczelni">
                <span class="ikona-mask ikona-dorm"></span>
            </div>
            <div class="nazwa-uczelni">
                <div class="uczelnia">Politechnika Krakowska</div>
                <div class="portal">OSIEDLE STUDENCKIE PK</div>
            </div>
        </div>

        <div class="nav-search desktop-only">
            <span class="ikona-mask ikona-search"></span>
            <span class="nav-search-text">Szukaj kursu, opłaty, wniosku...</span>
        </div>

        <div class="nav-semester desktop-only">
            <span class="ikona-mask ikona-calendar"></span>
            <span class="nav-semester-text">2024/25 Semestr Letni</span>
            <span class="ikona-mask ikona-dropdown"></span>
        </div>

        <div class="nav-actions">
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

            <button type="button" class="powiadomienia" aria-label="Powiadomienia">
                <span class="ikona-mask ikona-bell"></span>
                <span class="nowe-powiadomienia"></span>
            </button>

            <div class="nav-user desktop-only">
                <?php
                    $userName = $currentUser['full_name'] ?? 'Piotr Kątniak';
                    $userLocation = $currentUser['location_label'] ?? 'Pokój 330 • DS-4 Balon';
                ?>
                <div class="nav-user-info">
                    <span class="nav-user-name"><?= htmlspecialchars($userName, ENT_QUOTES, 'UTF-8') ?></span>
                    <span class="nav-user-room"><?= htmlspecialchars($userLocation, ENT_QUOTES, 'UTF-8') ?></span>
                </div>
                <div class="nav-avatar">
                    <span class="ikona-mask ikona-user"></span>
                </div>
            </div>
        </div>
    </div>

    <nav class="sub-nav-bar desktop-only" aria-label="Nawigacja główna">
        <div class="sub-nav-container">
            <div class="sub-nav-tabs">
                <a href="/" class="sub-nav-link active">Pulpit główny</a>
                <a href="#" class="sub-nav-link">Rezerwacje</a>
                <a href="#" class="sub-nav-link">Finanse i Opłaty</a>
                <a href="#" class="sub-nav-link">Wnioski i Formularze</a>
                <a href="#" class="sub-nav-link">Więcej</a>
            </div>
            <div class="sub-nav-location">
                <span class="ikona-mask ikona-dorm"></span>
                <span>Kampus Czyżyny</span>
            </div>
        </div>
    </nav>
</header>
