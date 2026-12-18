/**
 * Pre-CSS anti-FOUC theme bootstrap.
 * Executes synchronously in <head> before stylesheets load so <html data-theme>
 * matches the saved preference or OS color scheme prior to first paint.
 */
(function () {
    'use strict';

    const STORAGE_KEY = 'theme';
    let theme = null;

    try {
        const stored = window.localStorage.getItem(STORAGE_KEY);
        if (stored === 'light' || stored === 'dark') {
            theme = stored;
        }
    } catch (_err) {
        // Ignore storage errors (e.g. private browsing restrictions)
    }

    if (!theme) {
        const prefersLight = typeof window.matchMedia === 'function'
            && window.matchMedia('(prefers-color-scheme: light)').matches;
        theme = prefersLight ? 'light' : 'dark';
    }

    document.documentElement.setAttribute('data-theme', theme);
})();
