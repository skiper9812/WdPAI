<?php

declare(strict_types=1);

namespace App\Controller;

use App\Http\HttpException;
use App\Routing;
use App\Service\Translator;

final class LocaleController extends AppController
{
    private const MAX_LOCALE_LENGTH = 16;
    private const MAX_REDIRECT_LENGTH = 2048;

    public function switch(): void
    {
        $csrfToken = $_POST['csrf_token'] ?? '';
        if (!is_string($csrfToken) || !$this->isCsrfTokenValid($csrfToken)) {
            throw HttpException::forbidden('csrf_invalid', messageKey: 'error.csrf_invalid');
        }

        $rawLocale = $_POST['locale'] ?? '';
        if (
            !is_string($rawLocale)
            || str_contains($rawLocale, "\0")
            || strlen($rawLocale) > self::MAX_LOCALE_LENGTH
        ) {
            throw HttpException::badRequest('invalid_locale', messageKey: 'error.invalid_locale');
        }

        $normalizedLocale = Translator::normalizeLocale($rawLocale);
        if ($normalizedLocale === null) {
            throw HttpException::badRequest('invalid_locale', messageKey: 'error.invalid_locale');
        }

        $this->translator()->setLocale($normalizedLocale);
        $this->setNoStoreHeader(true);

        $this->redirect($this->resolveSafeRedirectTarget(), 303);
    }

    private function resolveSafeRedirectTarget(): string
    {
        $postedTarget = $_POST['redirect_to'] ?? null;
        if (is_string($postedTarget) && trim($postedTarget) !== '') {
            $safePosted = $this->sanitizeInternalRedirect($postedTarget);
            if ($safePosted !== null) {
                return $safePosted;
            }
        }

        $referer = $_SERVER['HTTP_REFERER'] ?? null;
        if (is_string($referer) && trim($referer) !== '') {
            $safeReferer = $this->extractSameOriginRefererPath($referer);
            if ($safeReferer !== null) {
                return $safeReferer;
            }
        }

        return '/';
    }

    private function extractSameOriginRefererPath(string $referer): ?string
    {
        if (
            strlen($referer) > self::MAX_REDIRECT_LENGTH
            || preg_match('/[\x00-\x1F\x7F]/', $referer) === 1
            || str_contains($referer, '\\')
        ) {
            return null;
        }

        $parsedReferer = parse_url($referer);
        if (!is_array($parsedReferer)) {
            return null;
        }

        if (isset($parsedReferer['user']) || isset($parsedReferer['pass'])) {
            return null;
        }

        $scheme = strtolower((string) ($parsedReferer['scheme'] ?? ''));
        $host = strtolower((string) ($parsedReferer['host'] ?? ''));
        if (($scheme !== 'http' && $scheme !== 'https') || $host === '') {
            return null;
        }

        $expectedOrigin = $this->parseExpectedHostHeader();
        if ($expectedOrigin === null || $host !== $expectedOrigin['host']) {
            return null;
        }

        $refererPort = $parsedReferer['port'] ?? ($scheme === 'https' ? 443 : 80);
        $expectedPort = $expectedOrigin['port'] ?? ($this->isHttpsRequest() ? 443 : 80);
        if ((int) $refererPort !== (int) $expectedPort) {
            return null;
        }

        $path = $parsedReferer['path'] ?? '/';
        $query = isset($parsedReferer['query']) && $parsedReferer['query'] !== ''
            ? '?' . $parsedReferer['query']
            : '';

        return $this->sanitizeInternalRedirect($path . $query);
    }

    /**
     * @return array{host: string, port: ?int}|null
     */
    private function parseExpectedHostHeader(): ?array
    {
        $rawHost = trim((string) ($_SERVER['HTTP_HOST'] ?? ''));
        if (
            $rawHost === ''
            || preg_match('/[\x00-\x1F\x7F]/', $rawHost) === 1
            || str_contains($rawHost, '/')
            || str_contains($rawHost, '\\')
        ) {
            return null;
        }

        $parsed = parse_url('http://' . $rawHost);
        if (
            !is_array($parsed)
            || empty($parsed['host'])
            || isset($parsed['user'])
            || isset($parsed['pass'])
            || isset($parsed['path'])
            || isset($parsed['query'])
            || isset($parsed['fragment'])
        ) {
            return null;
        }

        return [
            'host' => strtolower((string) $parsed['host']),
            'port' => isset($parsed['port']) ? (int) $parsed['port'] : null,
        ];
    }

    private function isHttpsRequest(): bool
    {
        return isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== '' && $_SERVER['HTTPS'] !== 'off';
    }

    private function sanitizeInternalRedirect(string $candidate): ?string
    {
        $trimmed = trim($candidate);
        if (
            $trimmed === ''
            || strlen($trimmed) > self::MAX_REDIRECT_LENGTH
            || preg_match('/[\x00-\x1F\x7F]/', $trimmed) === 1
            || str_contains($trimmed, '\\')
            || !str_starts_with($trimmed, '/')
            || str_starts_with($trimmed, '//')
        ) {
            return null;
        }

        $parsed = parse_url($trimmed);
        if (
            !is_array($parsed)
            || isset($parsed['scheme'])
            || isset($parsed['host'])
            || isset($parsed['user'])
            || isset($parsed['pass'])
            || isset($parsed['port'])
        ) {
            return null;
        }

        $path = $parsed['path'] ?? '';
        if ($path === '' || !str_starts_with($path, '/') || str_starts_with($path, '//')) {
            return null;
        }

        $normalizedPath = rtrim($path, '/');
        if ($normalizedPath === '') {
            $normalizedPath = '/';
        }

        if (
            $normalizedPath === '/locale'
            || $normalizedPath === '/logout'
            || Routing::isApiPath($normalizedPath)
        ) {
            return null;
        }

        $query = isset($parsed['query']) && $parsed['query'] !== ''
            ? '?' . $parsed['query']
            : '';

        return $path . $query;
    }
}
