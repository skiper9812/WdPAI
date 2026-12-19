<?php
$statusCode = 404;
$statusVariant = 'info';
$statusIconClass = 'ikona-search';
$statusHeading = $t('error.heading_404');
$statusMessage = $t('error.not_found_page');
$statusHint = $t('error.not_found_hint');
$localeRedirectTo = is_string($currentPath ?? null)
    && str_starts_with($currentPath, '/')
    && !str_starts_with($currentPath, '//')
    ? $currentPath
    : '/';

require __DIR__ . '/partials/status-page.php';
