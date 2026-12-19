/**
 * Reset password page client interactions.
 * - Loaded with `defer` via layout.html.php ($scripts)
 * - Wires password visibility toggles using localized data-* attributes
 */
(function () {
    'use strict';

    function initPasswordToggles() {
        const buttons = document.querySelectorAll('[data-password-toggle]');
        buttons.forEach(function (button) {
            const targetId = button.dataset.target;
            const input = targetId ? document.getElementById(targetId) : null;
            if (!input) {
                return;
            }

            button.addEventListener('click', function () {
                const shouldReveal = input.type === 'password';
                input.type = shouldReveal ? 'text' : 'password';
                button.setAttribute('aria-pressed', String(shouldReveal));

                const nextAriaLabel = shouldReveal
                    ? button.dataset.labelHide
                    : button.dataset.labelShow;
                if (nextAriaLabel) {
                    button.setAttribute('aria-label', nextAriaLabel);
                }
            });
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initPasswordToggles);
    } else {
        initPasswordToggles();
    }
})();
