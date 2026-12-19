<?php
/**
 * Shared header for standalone status/auth-card pages (403, 404, password reset, magic link).
 *
 * Expected variable:
 * - string $localeRedirectTo Safe internal path for POST /locale redirect_to
 */
$activeLocale = (string) ($locale ?? 'pl');
$escapedCsrf = htmlspecialchars((string) ($csrfToken ?? ''), ENT_QUOTES, 'UTF-8');
$isAuthenticated = !empty($currentUser);
$homeHref = $isAuthenticated ? '/' : '/login';
$safeRedirect = is_string($localeRedirectTo ?? null)
    && str_starts_with($localeRedirectTo, '/')
    && !str_starts_with($localeRedirectTo, '//')
    ? $localeRedirectTo
    : '/';
?>
<div class="status-page">
  <header class="status-page-header">
    <a href="<?= htmlspecialchars($homeHref, ENT_QUOTES, 'UTF-8') ?>" class="status-page-brand" aria-label="<?= htmlspecialchars($t('nav.brand_home_aria'), ENT_QUOTES, 'UTF-8') ?>">
      <span class="symbol-uczelni" aria-hidden="true">
        <span class="ikona-mask ikona-dorm"></span>
      </span>
      <span class="nazwa-uczelni">
        <span class="uczelnia"><?= htmlspecialchars($t('app.institution'), ENT_QUOTES, 'UTF-8') ?></span>
        <span class="portal"><?= htmlspecialchars($t('app.campus_brand'), ENT_QUOTES, 'UTF-8') ?></span>
      </span>
    </a>

    <div class="status-page-controls">
      <button
        id="theme-toggle"
        class="przelacznik-motywu"
        type="button"
        aria-pressed="false"
        aria-label="<?= htmlspecialchars($t('theme.toggle_aria'), ENT_QUOTES, 'UTF-8') ?>"
        data-label-light="<?= htmlspecialchars($t('theme.light'), ENT_QUOTES, 'UTF-8') ?>"
        data-label-dark="<?= htmlspecialchars($t('theme.dark'), ENT_QUOTES, 'UTF-8') ?>"
        data-aria-to-light="<?= htmlspecialchars($t('theme.switch_to_light'), ENT_QUOTES, 'UTF-8') ?>"
        data-aria-to-dark="<?= htmlspecialchars($t('theme.switch_to_dark'), ENT_QUOTES, 'UTF-8') ?>"
      >
        <span class="ikona-motyw ikona-mask ikona-slonce" aria-hidden="true"></span>
        <span class="ikona-motyw ikona-mask ikona-ksiezyc" aria-hidden="true"></span>
        <span class="etykieta-motywu"><?= htmlspecialchars($t('theme.dark'), ENT_QUOTES, 'UTF-8') ?></span>
      </button>

      <form method="post" action="/locale" class="status-page-locale-form">
        <input type="hidden" name="csrf_token" value="<?= $escapedCsrf ?>" />
        <input type="hidden" name="redirect_to" value="<?= htmlspecialchars($safeRedirect, ENT_QUOTES, 'UTF-8') ?>" />
        <div class="status-page-locale-switcher" role="group" aria-label="<?= htmlspecialchars($t('locale.switcher_label'), ENT_QUOTES, 'UTF-8') ?>">
          <button
            type="submit"
            name="locale"
            value="pl"
            class="status-page-locale-btn<?= $activeLocale === 'pl' ? ' is-active' : '' ?>"
            aria-pressed="<?= $activeLocale === 'pl' ? 'true' : 'false' ?>"
            aria-label="<?= htmlspecialchars('PL — ' . $t('locale.switch_to_pl'), ENT_QUOTES, 'UTF-8') ?>"
            title="<?= htmlspecialchars($t('locale.switch_to_pl'), ENT_QUOTES, 'UTF-8') ?>"
          >PL</button>
          <button
            type="submit"
            name="locale"
            value="en"
            class="status-page-locale-btn<?= $activeLocale === 'en' ? ' is-active' : '' ?>"
            aria-pressed="<?= $activeLocale === 'en' ? 'true' : 'false' ?>"
            aria-label="<?= htmlspecialchars('EN — ' . $t('locale.switch_to_en'), ENT_QUOTES, 'UTF-8') ?>"
            title="<?= htmlspecialchars($t('locale.switch_to_en'), ENT_QUOTES, 'UTF-8') ?>"
          >EN</button>
        </div>
      </form>
    </div>
  </header>
