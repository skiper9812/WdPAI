<?php
$assetUrl = static function (string $path): string {
    $fullPath = dirname(__DIR__) . $path;
    $version = is_file($fullPath) ? (string) filemtime($fullPath) : '1';

    return htmlspecialchars($path . '?v=' . $version, ENT_QUOTES, 'UTF-8');
};
?>
<!DOCTYPE html>
<html lang="<?= htmlspecialchars($locale ?? 'pl', ENT_QUOTES, 'UTF-8') ?>">

<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <title><?= htmlspecialchars($pageTitle ?? (isset($t) ? $t('app.name') : 'Portal Mieszkańca PK'), ENT_QUOTES, 'UTF-8') ?></title>
    <?php if (!empty($metaDescription)): ?>
        <meta name="description" content="<?= htmlspecialchars($metaDescription, ENT_QUOTES, 'UTF-8') ?>" />
    <?php endif; ?>
    <link rel="stylesheet" href="<?= $assetUrl('/css/tokens.css') ?>">
    <link rel="stylesheet" href="<?= $assetUrl('/css/globals.css') ?>">
    <?php foreach ($stylesheets ?? [] as $stylesheet): ?>
        <link rel="stylesheet" href="<?= $assetUrl($stylesheet) ?>">
    <?php endforeach; ?>
    <script src="<?= $assetUrl('/scripts/theme.js') ?>"></script>
</head>

<body>
    <?= $content ?>
</body>

</html>
