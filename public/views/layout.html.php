<?php
$assetUrl = static function (string $path): string {
    $fullPath = dirname(__DIR__) . $path;
    $version = is_file($fullPath) ? (string) filemtime($fullPath) : '1';

    return htmlspecialchars($path . '?v=' . $version, ENT_QUOTES, 'UTF-8');
};
?>
<!DOCTYPE html>
<html lang="<?= htmlspecialchars((string) ($locale ?? 'pl'), ENT_QUOTES, 'UTF-8') ?>">

<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <meta name="csrf-token" content="<?= htmlspecialchars((string) ($csrfToken ?? ''), ENT_QUOTES, 'UTF-8') ?>" />
    <title><?= htmlspecialchars((string) ($pageTitle ?? (isset($t) ? $t('app.name') : 'Portal Mieszkańca PK')), ENT_QUOTES, 'UTF-8') ?></title>
    <?php if (!empty($metaDescription)): ?>
        <meta name="description" content="<?= htmlspecialchars((string) $metaDescription, ENT_QUOTES, 'UTF-8') ?>" />
    <?php endif; ?>
    <script src="<?= $assetUrl('/scripts/theme-init.js') ?>"></script>
    <link rel="stylesheet" href="<?= $assetUrl('/css/tokens.css') ?>">
    <link rel="stylesheet" href="<?= $assetUrl('/css/globals.css') ?>">
    <?php foreach ($stylesheets ?? [] as $stylesheet): ?>
        <link rel="stylesheet" href="<?= $assetUrl($stylesheet) ?>">
    <?php endforeach; ?>
    <script src="<?= $assetUrl('/scripts/theme.js') ?>" defer></script>
    <?php if (!empty($currentUser)): ?>
        <script src="<?= $assetUrl('/scripts/nav-menu.js') ?>" defer></script>
        <script src="<?= $assetUrl('/scripts/api-client.js') ?>" defer></script>
    <?php endif; ?>
    <?php
    $loadedScripts = [
        '/scripts/theme-init.js' => true,
        '/scripts/theme.js' => true,
    ];
    if (!empty($currentUser)) {
        $loadedScripts['/scripts/nav-menu.js'] = true;
        $loadedScripts['/scripts/api-client.js'] = true;
    }
    foreach ($scripts ?? [] as $script):
        if (isset($loadedScripts[$script])) {
            continue;
        }
        $loadedScripts[$script] = true;
    ?>
        <script src="<?= $assetUrl($script) ?>" defer></script>
    <?php endforeach; ?>
</head>

<body>
    <?= $content ?>
</body>

</html>
