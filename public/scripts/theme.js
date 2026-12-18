/**
 * Interactive theme toggle controller (Dark / Light mode).
 * - Relies on pre-CSS theme-init.js to set <html data-theme> before first paint
 * - Loaded with `defer`; wires #theme-toggle click, aria-pressed, and localized labels
 * - Reads UI copy from data-* attributes rendered by PHP Translator (no hardcoded strings)
 * - Syncs with OS prefers-color-scheme changes when no manual override is saved
 */
(function () {
    'use strict';

    const STORAGE_KEY = 'theme';
    const rootElement = document.documentElement;
    const colorSchemeQuery = typeof window.matchMedia === 'function'
        ? window.matchMedia('(prefers-color-scheme: light)')
        : null;

    function getSystemTheme() {
        return colorSchemeQuery && colorSchemeQuery.matches ? 'light' : 'dark';
    }

    function getSavedTheme() {
        try {
            const stored = window.localStorage.getItem(STORAGE_KEY);
            return stored === 'light' || stored === 'dark' ? stored : null;
        } catch (_err) {
            return null;
        }
    }

    function saveTheme(theme) {
        try {
            window.localStorage.setItem(STORAGE_KEY, theme);
        } catch (_err) {
            // Ignore storage errors (e.g. private browsing restrictions)
        }
    }

    function updateToggleUI(theme) {
        const toggleBtn = document.getElementById('theme-toggle');
        if (!toggleBtn) {
            return;
        }

        const isLight = theme === 'light';
        const label = toggleBtn.querySelector('.etykieta-motywu');
        const nextLabel = isLight ? toggleBtn.dataset.labelLight : toggleBtn.dataset.labelDark;
        const nextAriaLabel = isLight ? toggleBtn.dataset.ariaToDark : toggleBtn.dataset.ariaToLight;

        if (label && nextLabel) {
            label.textContent = nextLabel;
        }

        toggleBtn.setAttribute('aria-pressed', String(isLight));

        if (nextAriaLabel) {
            toggleBtn.setAttribute('aria-label', nextAriaLabel);
        }
    }

    function applyTheme(theme) {
        const normalizedTheme = theme === 'light' ? 'light' : 'dark';
        rootElement.setAttribute('data-theme', normalizedTheme);

        if (document.body) {
            document.body.classList.toggle('light-mode', normalizedTheme === 'light');
        }

        updateToggleUI(normalizedTheme);
    }

    function initThemeControls() {
        const currentTheme = getSavedTheme() || getSystemTheme();
        applyTheme(currentTheme);

        const toggleBtn = document.getElementById('theme-toggle');
        if (toggleBtn) {
            toggleBtn.addEventListener('click', function () {
                const activeTheme = rootElement.getAttribute('data-theme') === 'light' ? 'light' : 'dark';
                const nextTheme = activeTheme === 'light' ? 'dark' : 'light';
                applyTheme(nextTheme);
                saveTheme(nextTheme);
            });
        }

        if (colorSchemeQuery) {
            const handleSystemChange = function (event) {
                if (!getSavedTheme()) {
                    applyTheme(event.matches ? 'light' : 'dark');
                }
            };

            if (typeof colorSchemeQuery.addEventListener === 'function') {
                colorSchemeQuery.addEventListener('change', handleSystemChange);
            } else if (typeof colorSchemeQuery.addListener === 'function') {
                colorSchemeQuery.addListener(handleSystemChange);
            }
        }

        window.addEventListener('storage', function (event) {
            if (event.key !== STORAGE_KEY) {
                return;
            }

            if (event.newValue === 'light' || event.newValue === 'dark') {
                applyTheme(event.newValue);
            } else {
                applyTheme(getSystemTheme());
            }
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initThemeControls);
    } else {
        initThemeControls();
    }
})();
