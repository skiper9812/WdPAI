<?php
$statusCode = 403;
$statusVariant = 'danger';
$statusIconClass = 'ikona-lock';
$statusHeading = $t('error.heading_403');
$statusMessage = is_string($errorMessage ?? null) && trim($errorMessage) !== ''
    ? trim($errorMessage)
    : $t('error.forbidden');
$statusHint = $t('error.forbidden_hint');
$localeRedirectTo = !empty($currentUser) ? '/' : '/login';

require __DIR__ . '/partials/status-page.php';
