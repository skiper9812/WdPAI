<?php

declare(strict_types=1);

namespace App\Service;

use InvalidArgumentException;
use RuntimeException;

final class Translator
{
    public const DEFAULT_LOCALE = 'pl';
    public const SESSION_KEY = 'locale';

    /** @var list<string> */
    public const SUPPORTED_LOCALES = ['pl', 'en'];

    private readonly string $langDir;

    private ?string $localeOverride = null;

    /** @var array<string, array<string, string>> */
    private array $catalogs = [];

    public function __construct(?string $langDir = null, ?string $localeOverride = null)
    {
        $resolvedDir = rtrim($langDir ?? (dirname(__DIR__, 2) . '/lang'), '/\\');
        if ($resolvedDir === '' || !is_dir($resolvedDir)) {
            throw new InvalidArgumentException('Translation directory does not exist.');
        }

        $this->langDir = $resolvedDir;

        if ($localeOverride !== null) {
            $normalized = self::normalizeLocale($localeOverride);
            if ($normalized === null) {
                throw new InvalidArgumentException('Unsupported locale: ' . $localeOverride);
            }

            $this->localeOverride = $normalized;
        }
    }

    public static function isSupported(string $locale): bool
    {
        return self::normalizeLocale($locale) !== null;
    }

    public static function normalizeLocale(?string $locale): ?string
    {
        if ($locale === null) {
            return null;
        }

        $normalized = strtolower(trim($locale));
        if ($normalized === '' || !in_array($normalized, self::SUPPORTED_LOCALES, true)) {
            return null;
        }

        return $normalized;
    }

    /**
     * @return list<string>
     */
    public function supportedLocales(): array
    {
        return self::SUPPORTED_LOCALES;
    }

    /**
     * Resolve the active locale from an explicit override, session state, or default ('pl').
     */
    public function locale(): string
    {
        if ($this->localeOverride !== null) {
            return $this->localeOverride;
        }

        if (isset($_SESSION[self::SESSION_KEY]) && is_string($_SESSION[self::SESSION_KEY])) {
            $sessionLocale = self::normalizeLocale($_SESSION[self::SESSION_KEY]);
            if ($sessionLocale !== null) {
                return $sessionLocale;
            }
        }

        return self::DEFAULT_LOCALE;
    }

    /**
     * Switch the active locale, persisting it into the active PHP session by default.
     */
    public function setLocale(string $locale, bool $persistToSession = true): string
    {
        $normalized = self::normalizeLocale($locale);
        if ($normalized === null) {
            throw new InvalidArgumentException('Unsupported locale: ' . $locale);
        }

        if ($persistToSession && session_status() === PHP_SESSION_ACTIVE) {
            $_SESSION[self::SESSION_KEY] = $normalized;
            $this->localeOverride = null;

            return $normalized;
        }

        $this->localeOverride = $normalized;

        return $normalized;
    }

    /**
     * Translate a catalog key with single-pass `:placeholder` interpolation.
     *
     * @param array<string, string|int|float> $params
     */
    public function trans(string $key, array $params = [], ?string $locale = null): string
    {
        $targetLocale = $this->resolveTargetLocale($locale);
        $catalog = $this->loadCatalog($targetLocale);

        $message = $catalog[$key] ?? null;
        if ($message === null && $targetLocale !== self::DEFAULT_LOCALE) {
            $fallbackCatalog = $this->loadCatalog(self::DEFAULT_LOCALE);
            $message = $fallbackCatalog[$key] ?? null;
        }

        if ($message === null) {
            $message = $key;
        }

        if ($params === []) {
            return $message;
        }

        $replacements = [];
        foreach ($params as $name => $value) {
            $cleanName = ltrim((string) $name, ':');
            if ($cleanName === '') {
                continue;
            }

            $replacements[':' . $cleanName] = (string) $value;
        }

        if ($replacements === []) {
            return $message;
        }

        return strtr($message, $replacements);
    }

    public function has(string $key, ?string $locale = null): bool
    {
        $targetLocale = $this->resolveTargetLocale($locale);
        $catalog = $this->loadCatalog($targetLocale);

        return array_key_exists($key, $catalog);
    }

    /**
     * Return all key-value translations for the specified (or active) locale.
     *
     * @return array<string, string>
     */
    public function catalog(?string $locale = null): array
    {
        return $this->loadCatalog($this->resolveTargetLocale($locale));
    }

    private function resolveTargetLocale(?string $locale): string
    {
        if ($locale === null) {
            return $this->locale();
        }

        $normalized = self::normalizeLocale($locale);
        if ($normalized === null) {
            throw new InvalidArgumentException('Unsupported locale: ' . $locale);
        }

        return $normalized;
    }

    /**
     * @return array<string, string>
     */
    private function loadCatalog(string $locale): array
    {
        if (isset($this->catalogs[$locale])) {
            return $this->catalogs[$locale];
        }

        // Strict allowlist check guarantees safe file inclusion.
        if (!in_array($locale, self::SUPPORTED_LOCALES, true)) {
            throw new InvalidArgumentException('Unsupported locale: ' . $locale);
        }

        $filePath = $this->langDir . '/' . $locale . '.php';
        if (!is_file($filePath)) {
            throw new RuntimeException('Translation catalog file not found for locale: ' . $locale);
        }

        $loaded = require $filePath;
        if (!is_array($loaded)) {
            throw new RuntimeException('Translation catalog must return an array for locale: ' . $locale);
        }

        $validated = [];
        foreach ($loaded as $key => $value) {
            if (!is_string($key) || !is_string($value)) {
                throw new RuntimeException('Translation catalog entries must map string keys to string values.');
            }

            $validated[$key] = $value;
        }

        $this->catalogs[$locale] = $validated;

        return $validated;
    }
}
