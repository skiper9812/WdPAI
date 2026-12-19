/**
 * Progressive enhancement for the authenticated profile dropdown (<details id="profile-menu">).
 * - Native <details>/<summary> handles click and Enter/Space toggling without JS
 * - This module adds outside-click, focus-out, and Escape key closing with focus restoration
 */
(function () {
    'use strict';

    function initProfileMenu() {
        const menu = document.getElementById('profile-menu');
        if (!menu || menu.tagName !== 'DETAILS') {
            return;
        }

        const trigger = menu.querySelector('summary');

        document.addEventListener('click', function (event) {
            if (!menu.open) {
                return;
            }

            if (event.target instanceof Node && !menu.contains(event.target)) {
                menu.open = false;
            }
        });

        document.addEventListener('focusin', function (event) {
            if (!menu.open) {
                return;
            }

            if (event.target instanceof Node && !menu.contains(event.target)) {
                menu.open = false;
            }
        });

        document.addEventListener('keydown', function (event) {
            if (event.key !== 'Escape' || !menu.open) {
                return;
            }

            event.preventDefault();
            menu.open = false;
            if (trigger && typeof trigger.focus === 'function') {
                trigger.focus();
            }
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initProfileMenu);
    } else {
        initProfileMenu();
    }
})();
