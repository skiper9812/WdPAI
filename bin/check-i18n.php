#!/usr/bin/env php
<?php

declare(strict_types=1);

use App\Service\Translator;

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit(1);
}

require_once dirname(__DIR__) . '/vendor/autoload.php';

$args = array_slice($argv ?? [], 1);
foreach ($args as $arg) {
    if ($arg === '--help' || $arg === '-h') {
        fwrite(
            STDOUT,
            "Usage: php bin/check-i18n.php [--help]\n"
            . "Verifies 1:1 key parity, non-empty string values, duplicate key absence,\n"
            . "and :placeholder parity across all supported lang/*.php catalogs.\n"
        );
        exit(0);
    }

    fwrite(STDERR, sprintf("Unknown option: %s\nRun with --help for usage.\n", $arg));
    exit(2);
}

$langDir = dirname(__DIR__) . '/lang';
$locales = Translator::SUPPORTED_LOCALES;
$baseLocale = Translator::DEFAULT_LOCALE;
$errors = [];

/**
 * Scan PHP tokens of a flat `return [ 'key' => 'value', ... ];` catalog
 * to catch duplicate array keys that PHP would otherwise overwrite silently.
 *
 * @return list<string>
 */
$findDuplicateKeys = static function (string $filePath): array {
    $source = file_get_contents($filePath);
    if ($source === false) {
        return ['<unreadable file>'];
    }

    $tokens = token_get_all($source);
    $seen = [];
    $duplicates = [];
    $count = count($tokens);

    for ($i = 0; $i < $count; $i++) {
        $token = $tokens[$i];
        if (!is_array($token) || $token[0] !== T_CONSTANT_ENCAPSED_STRING) {
            continue;
        }

        // Look ahead to see if the next non-whitespace/comment token is T_DOUBLE_ARROW (`=>`).
        $nextIndex = $i + 1;
        while ($nextIndex < $count) {
            $next = $tokens[$nextIndex];
            if (is_array($next) && in_array($next[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                $nextIndex++;
                continue;
            }
            break;
        }

        if ($nextIndex < $count && is_array($tokens[$nextIndex]) && $tokens[$nextIndex][0] === T_DOUBLE_ARROW) {
            $rawKey = $token[1];
            $key = stripslashes(substr($rawKey, 1, -1));
            if (isset($seen[$key])) {
                $duplicates[] = $key;
            } else {
                $seen[$key] = true;
            }
        }
    }

    return array_values(array_unique($duplicates));
};

/**
 * Extract unique sorted `:placeholder` tokens supported by Translator::trans().
 *
 * @return list<string>
 */
$extractPlaceholders = static function (string $value): array {
    if (preg_match_all('/(?<![A-Za-z0-9_]):([a-zA-Z_][a-zA-Z0-9_]*)/', $value, $matches) < 1) {
        return [];
    }

    $placeholders = array_values(array_unique($matches[1]));
    sort($placeholders, SORT_STRING);

    return $placeholders;
};

/** @var array<string, array<string, string>> $catalogs */
$catalogs = [];

foreach ($locales as $locale) {
    $path = $langDir . '/' . $locale . '.php';
    if (!is_file($path)) {
        $errors[] = sprintf('[%s] Missing catalog file: %s', $locale, $path);
        continue;
    }

    foreach ($findDuplicateKeys($path) as $dupKey) {
        $errors[] = sprintf('[%s] Duplicate array key: "%s"', $locale, $dupKey);
    }

    $loaded = require $path;
    if (!is_array($loaded)) {
        $errors[] = sprintf('[%s] Catalog must return an array.', $locale);
        continue;
    }

    $validated = [];
    foreach ($loaded as $key => $value) {
        if (!is_string($key) || trim($key) === '') {
            $errors[] = sprintf('[%s] Invalid non-string or blank catalog key.', $locale);
            continue;
        }
        if (!is_string($value) || trim($value) === '') {
            $errors[] = sprintf('[%s] Key "%s" must have a non-empty string value.', $locale, $key);
            continue;
        }
        $validated[$key] = $value;
    }

    $catalogs[$locale] = $validated;
}

if (isset($catalogs[$baseLocale])) {
    $baseCatalog = $catalogs[$baseLocale];

    foreach ($locales as $locale) {
        if ($locale === $baseLocale || !isset($catalogs[$locale])) {
            continue;
        }

        $targetCatalog = $catalogs[$locale];

        foreach (array_keys(array_diff_key($baseCatalog, $targetCatalog)) as $missingKey) {
            $errors[] = sprintf('[%s] Missing key present in [%s]: "%s"', $locale, $baseLocale, $missingKey);
        }

        foreach (array_keys(array_diff_key($targetCatalog, $baseCatalog)) as $extraKey) {
            $errors[] = sprintf('[%s] Extra key not present in [%s]: "%s"', $locale, $baseLocale, $extraKey);
        }

        foreach (array_intersect_key($baseCatalog, $targetCatalog) as $key => $baseValue) {
            $basePlaceholders = $extractPlaceholders($baseValue);
            $targetPlaceholders = $extractPlaceholders($targetCatalog[$key]);

            if ($basePlaceholders !== $targetPlaceholders) {
                $errors[] = sprintf(
                    '[%s] Placeholder mismatch for "%s": %s=[%s] vs %s=[%s]',
                    $locale,
                    $key,
                    $baseLocale,
                    implode(', ', $basePlaceholders),
                    $locale,
                    implode(', ', $targetPlaceholders),
                );
            }
        }
    }
}

if ($errors !== []) {
    fwrite(STDERR, sprintf("[check-i18n] FAILED (%d issue(s)):\n", count($errors)));
    foreach ($errors as $error) {
        fwrite(STDERR, '  - ' . $error . "\n");
    }
    exit(1);
}

$counts = [];
foreach ($locales as $locale) {
    $counts[] = sprintf('%s=%d', $locale, count($catalogs[$locale] ?? []));
}

fwrite(STDOUT, sprintf("[check-i18n] OK (%s; 1:1 keys, non-empty strings, no duplicates, :placeholders synced)\n", implode(', ', $counts)));
exit(0);
