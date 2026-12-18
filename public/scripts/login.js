/**
 * Login page client interactions.
 * - Loaded with `defer` via layout.html.php ($scripts)
 * - Wires password visibility toggle using localized data-* attributes (no hardcoded strings)
 */
(function () {
    'use strict';

    function initPasswordToggle() {
        const toggleBtn = document.getElementById('toggle-password');
        const passwordInput = document.getElementById('password');
        if (!toggleBtn || !passwordInput) {
            return;
        }

        toggleBtn.addEventListener('click', function () {
            const shouldReveal = passwordInput.type === 'password';
            passwordInput.type = shouldReveal ? 'text' : 'password';
            toggleBtn.setAttribute('aria-pressed', String(shouldReveal));

            const nextAriaLabel = shouldReveal
                ? toggleBtn.dataset.labelHide
                : toggleBtn.dataset.labelShow;
            if (nextAriaLabel) {
                toggleBtn.setAttribute('aria-label', nextAriaLabel);
            }
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initPasswordToggle);
    } else {
        initPasswordToggle();
    }
})();
