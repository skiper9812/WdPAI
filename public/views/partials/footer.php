<?php
$user = is_array($currentUser ?? null) ? $currentUser : [];
$dormCode = trim((string) ($user['dormitory_code'] ?? ''));
$dormName = trim((string) ($user['dormitory_name'] ?? ''));
$dormLabel = trim((string) ($user['dormitory_label'] ?? trim($dormCode . ' ' . $dormName)));
$dormShort = $dormCode !== '' ? $dormCode : 'DS';
$dormDisplay = $dormLabel !== '' ? $dormLabel : $dormShort;
?>
<footer class="administracja-footer">
    <div class="footer-columns">
        <div class="footer-col">
            <h2 class="footer-col-title"><?= htmlspecialchars($t('footer.admin_heading'), ENT_QUOTES, 'UTF-8') ?></h2>
            <div class="footer-col-content">
                <p><?= htmlspecialchars($t('footer.admin_porter', ['dorm' => $dormDisplay]), ENT_QUOTES, 'UTF-8') ?></p>
                <p><?= htmlspecialchars($t('footer.admin_office'), ENT_QUOTES, 'UTF-8') ?></p>
                <p><?= htmlspecialchars($t('footer.admin_hours'), ENT_QUOTES, 'UTF-8') ?></p>
                <p><?= htmlspecialchars($t('footer.admin_coordinator'), ENT_QUOTES, 'UTF-8') ?></p>
            </div>
        </div>

        <div class="footer-col">
            <h2 class="footer-col-title"><?= htmlspecialchars($t('footer.docs_heading'), ENT_QUOTES, 'UTF-8') ?></h2>
            <div class="footer-col-content">
                <p><a href="#"><?= htmlspecialchars($t('footer.doc_regulations'), ENT_QUOTES, 'UTF-8') ?></a></p>
                <p><a href="#"><?= htmlspecialchars($t('footer.doc_quiet_hours'), ENT_QUOTES, 'UTF-8') ?></a></p>
                <p><a href="#"><?= htmlspecialchars($t('footer.doc_fees'), ENT_QUOTES, 'UTF-8') ?></a></p>
                <p><a href="#"><?= htmlspecialchars($t('footer.doc_safety'), ENT_QUOTES, 'UTF-8') ?></a></p>
            </div>
        </div>

        <div class="footer-col">
            <h2 class="footer-col-title"><?= htmlspecialchars($t('footer.help_heading'), ENT_QUOTES, 'UTF-8') ?></h2>
            <div class="footer-emergency-box">
                <div class="emergency-title"><?= htmlspecialchars($t('footer.emergency_title'), ENT_QUOTES, 'UTF-8') ?></div>
                <p class="emergency-text"><?= htmlspecialchars($t('footer.emergency_text'), ENT_QUOTES, 'UTF-8') ?></p>
                <div class="emergency-phone">
                    <span class="ikona-mask ikona-telephone-ring" aria-hidden="true"></span>
                    <span>12 628 35 00</span>
                </div>
            </div>
        </div>
    </div>

    <div class="footer-bottom">
        <p class="legal-copy"><?= htmlspecialchars($t('footer.copyright'), ENT_QUOTES, 'UTF-8') ?></p>
        <div class="legal-links">
            <a href="#"><?= htmlspecialchars($t('footer.privacy'), ENT_QUOTES, 'UTF-8') ?></a>
            <a href="#"><?= htmlspecialchars($t('footer.accessibility'), ENT_QUOTES, 'UTF-8') ?></a>
            <a href="#"><?= htmlspecialchars($t('footer.council', ['dorm' => $dormShort]), ENT_QUOTES, 'UTF-8') ?></a>
        </div>
    </div>
</footer>
