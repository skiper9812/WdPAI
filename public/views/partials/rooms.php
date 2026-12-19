<?php
$user = is_array($currentUser ?? null) ? $currentUser : [];
$userDormCode = trim((string) ($user['dormitory_code'] ?? ''));
$yourDormSuffix = $t('rooms.your_dorm_suffix');
$ds3Label = 'DS-3 Bartek' . ($userDormCode === 'DS-3' ? $yourDormSuffix : '');
$ds4Label = 'DS-4 Balon' . ($userDormCode === 'DS-4' ? $yourDormSuffix : '');
?>
<section class="rooms-section desktop-only">
    <div class="section-header">
        <div class="section-title-group">
            <h2 class="section-heading"><?= htmlspecialchars($t('rooms.heading'), ENT_QUOTES, 'UTF-8') ?></h2>
            <p class="section-description"><?= htmlspecialchars($t('rooms.description'), ENT_QUOTES, 'UTF-8') ?></p>
        </div>
        <a href="/reservations" class="catalog-link">
            <span><?= htmlspecialchars($t('rooms.catalog_link'), ENT_QUOTES, 'UTF-8') ?></span>
            <span class="ikona-mask ikona-arrow-right" aria-hidden="true"></span>
        </a>
    </div>

    <div class="rooms-grid">
        <article class="room-card">
            <div class="room-header-visual room-bg-laundry">
                <span class="room-availability-tag tag-green"><span class="pill-dot" aria-hidden="true"></span><?= htmlspecialchars($t('rooms.laundry_tag'), ENT_QUOTES, 'UTF-8') ?></span>
                <span class="room-dorms-tag">DS-1, DS-2, DS-3, DS-4</span>
            </div>
            <div class="room-body">
                <h3 class="room-title"><?= htmlspecialchars($t('rooms.laundry_title'), ENT_QUOTES, 'UTF-8') ?></h3>
                <p class="room-desc"><?= htmlspecialchars($t('rooms.laundry_desc'), ENT_QUOTES, 'UTF-8') ?></p>
                <div class="room-footer">
                    <span class="room-price"><?= htmlspecialchars($t('rooms.laundry_price'), ENT_QUOTES, 'UTF-8') ?></span>
                    <a href="/reservations?category=laundry" class="btn-reserve-room"><?= htmlspecialchars($t('rooms.btn_reserve'), ENT_QUOTES, 'UTF-8') ?></a>
                </div>
            </div>
        </article>

        <article class="room-card">
            <div class="room-header-visual room-bg-billiards">
                <span class="room-availability-tag tag-dark"><?= htmlspecialchars($t('rooms.billiards_tag'), ENT_QUOTES, 'UTF-8') ?></span>
                <span class="room-dorms-tag">DS-2 &amp; DS-4</span>
            </div>
            <div class="room-body">
                <h3 class="room-title"><?= htmlspecialchars($t('rooms.billiards_title'), ENT_QUOTES, 'UTF-8') ?></h3>
                <p class="room-desc"><?= htmlspecialchars($t('rooms.billiards_desc'), ENT_QUOTES, 'UTF-8') ?></p>
                <div class="room-footer">
                    <span class="room-price-free"><?= htmlspecialchars($t('rooms.billiards_price'), ENT_QUOTES, 'UTF-8') ?></span>
                    <a href="/reservations?category=billiards" class="btn-reserve-room"><?= htmlspecialchars($t('rooms.btn_select_slot'), ENT_QUOTES, 'UTF-8') ?></a>
                </div>
            </div>
        </article>

        <article class="room-card">
            <div class="room-header-visual room-bg-boardgames">
                <span class="room-availability-tag tag-green"><span class="pill-dot" aria-hidden="true"></span><?= htmlspecialchars($t('rooms.boardgames_tag'), ENT_QUOTES, 'UTF-8') ?></span>
                <span class="room-dorms-tag"><?= htmlspecialchars($ds3Label, ENT_QUOTES, 'UTF-8') ?></span>
            </div>
            <div class="room-body">
                <h3 class="room-title"><?= htmlspecialchars($t('rooms.boardgames_title'), ENT_QUOTES, 'UTF-8') ?></h3>
                <p class="room-desc"><?= htmlspecialchars($t('rooms.boardgames_desc'), ENT_QUOTES, 'UTF-8') ?></p>
                <div class="room-footer">
                    <span class="room-price"><?= htmlspecialchars($t('rooms.boardgames_price'), ENT_QUOTES, 'UTF-8') ?></span>
                    <a href="/reservations?category=boardgames" class="btn-reserve-room"><?= htmlspecialchars($t('rooms.btn_reserve'), ENT_QUOTES, 'UTF-8') ?></a>
                </div>
            </div>
        </article>

        <article class="room-card">
            <div class="room-header-visual room-bg-cinema">
                <span class="room-availability-tag tag-coral"><?= htmlspecialchars($t('rooms.cinema_tag'), ENT_QUOTES, 'UTF-8') ?></span>
                <span class="room-dorms-tag">DS-1 &amp; DS-2</span>
            </div>
            <div class="room-body">
                <h3 class="room-title"><?= htmlspecialchars($t('rooms.cinema_title'), ENT_QUOTES, 'UTF-8') ?></h3>
                <p class="room-desc"><?= htmlspecialchars($t('rooms.cinema_desc'), ENT_QUOTES, 'UTF-8') ?></p>
                <div class="room-footer">
                    <span class="room-price-free"><?= htmlspecialchars($t('rooms.cinema_price'), ENT_QUOTES, 'UTF-8') ?></span>
                    <a href="/reservations?category=cinema" class="btn-reserve-room"><?= htmlspecialchars($t('rooms.btn_schedule'), ENT_QUOTES, 'UTF-8') ?></a>
                </div>
            </div>
        </article>

        <article class="room-card">
            <div class="room-header-visual room-bg-tabletennis">
                <span class="room-availability-tag tag-green"><span class="pill-dot" aria-hidden="true"></span><?= htmlspecialchars($t('rooms.tabletennis_tag'), ENT_QUOTES, 'UTF-8') ?></span>
                <span class="room-dorms-tag"><?= htmlspecialchars($ds4Label, ENT_QUOTES, 'UTF-8') ?></span>
            </div>
            <div class="room-body">
                <h3 class="room-title"><?= htmlspecialchars($t('rooms.tabletennis_title'), ENT_QUOTES, 'UTF-8') ?></h3>
                <p class="room-desc"><?= htmlspecialchars($t('rooms.tabletennis_desc'), ENT_QUOTES, 'UTF-8') ?></p>
                <div class="room-footer">
                    <span class="room-price"><?= htmlspecialchars($t('rooms.tabletennis_price'), ENT_QUOTES, 'UTF-8') ?></span>
                    <a href="/reservations?category=tabletennis" class="btn-reserve-room"><?= htmlspecialchars($t('rooms.btn_book'), ENT_QUOTES, 'UTF-8') ?></a>
                </div>
            </div>
        </article>

        <article class="room-card">
            <div class="room-header-visual room-bg-coworking">
                <span class="room-availability-tag tag-green"><span class="pill-dot" aria-hidden="true"></span><?= htmlspecialchars($t('rooms.coworking_tag'), ENT_QUOTES, 'UTF-8') ?></span>
                <span class="room-dorms-tag"><?= htmlspecialchars($ds3Label, ENT_QUOTES, 'UTF-8') ?></span>
            </div>
            <div class="room-body">
                <h3 class="room-title"><?= htmlspecialchars($t('rooms.coworking_title'), ENT_QUOTES, 'UTF-8') ?></h3>
                <p class="room-desc"><?= htmlspecialchars($t('rooms.coworking_desc'), ENT_QUOTES, 'UTF-8') ?></p>
                <div class="room-footer">
                    <span class="room-price"><?= htmlspecialchars($t('rooms.coworking_price'), ENT_QUOTES, 'UTF-8') ?></span>
                    <a href="/reservations?category=study" class="btn-reserve-room"><?= htmlspecialchars($t('rooms.btn_check_occupancy'), ENT_QUOTES, 'UTF-8') ?></a>
                </div>
            </div>
        </article>
    </div>
</section>
