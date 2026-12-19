<?php require __DIR__ . '/partials/navigation.php'; ?>

<main id="main-content" class="main-dashboard-wrapper">
    <?php require __DIR__ . '/partials/greeting.php'; ?>

    <div class="columns-container">
        <div class="left-column">
            <?php require __DIR__ . '/partials/schedule.php'; ?>
            <?php require __DIR__ . '/partials/rooms.php'; ?>
        </div>

        <?php require __DIR__ . '/partials/sidebar.php'; ?>
    </div>
</main>

<?php require __DIR__ . '/partials/footer.php'; ?>

<?php require __DIR__ . '/partials/mobile-nav.php'; ?>
