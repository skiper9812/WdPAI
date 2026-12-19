/**
 * Registration page client interactions (UI mock-up).
 * - Loaded with `defer` via layout.html.php ($scripts)
 * - Wires password visibility toggles, dormitory card quick-select, and interactive client validation feedback
 * - Reads localized copy from data-* attributes (zero hardcoded UI strings)
 */
(function () {
    'use strict';

    function bindPasswordToggle(buttonId, inputId) {
        const toggleBtn = document.getElementById(buttonId);
        const input = document.getElementById(inputId);
        if (!toggleBtn || !input) {
            return;
        }

        toggleBtn.addEventListener('click', function () {
            const shouldReveal = input.type === 'password';
            input.type = shouldReveal ? 'text' : 'password';
            toggleBtn.setAttribute('aria-pressed', String(shouldReveal));

            const nextAriaLabel = shouldReveal
                ? toggleBtn.dataset.labelHide
                : toggleBtn.dataset.labelShow;
            if (nextAriaLabel) {
                toggleBtn.setAttribute('aria-label', nextAriaLabel);
            }
        });
    }

    function initDormitoryCardQuickSelect() {
        const dormSelect = document.getElementById('dormitory_id');
        if (!dormSelect) {
            return;
        }

        const cards = document.querySelectorAll('.register-page .dom-studencki[data-dormitory-id]');
        cards.forEach(function (card) {
            card.addEventListener('click', function () {
                const dormId = card.dataset.dormitoryId;
                if (!dormId) {
                    return;
                }
                dormSelect.value = dormId;
                dormSelect.dispatchEvent(new Event('change', { bubbles: true }));
                dormSelect.focus();
            });
        });
    }

    function setFieldInvalid(input, isInvalid, describedById) {
        if (!input) {
            return;
        }

        const wrapper = input.closest('.pole-danych') || input.closest('.register-consent');
        if (wrapper) {
            wrapper.classList.toggle('field-invalid', isInvalid);
        }

        if (isInvalid) {
            input.setAttribute('aria-invalid', 'true');
            if (describedById) {
                input.setAttribute('aria-describedby', describedById);
            }
        } else {
            input.removeAttribute('aria-invalid');
            input.removeAttribute('aria-describedby');
        }
    }

    function initInteractiveValidation() {
        const form = document.getElementById('register-form');
        const feedback = document.getElementById('register-client-feedback');
        const matchHint = document.getElementById('password-match-hint');
        const passwordInput = document.getElementById('password');
        const confirmInput = document.getElementById('password_confirm');

        if (!form || !passwordInput || !confirmInput) {
            return;
        }

        const msgSummary = form.dataset.msgSummary || '';
        const msgShort = form.dataset.msgShort || '';
        const msgMismatch = form.dataset.msgMismatch || '';

        function updatePasswordMatchHint() {
            if (!matchHint) {
                return;
            }

            const pwd = passwordInput.value;
            const confirm = confirmInput.value;

            if (pwd.length > 0 && pwd.length < 8) {
                matchHint.textContent = msgShort;
                matchHint.hidden = false;
                return;
            }

            if (confirm.length > 0 && pwd !== confirm) {
                matchHint.textContent = msgMismatch;
                matchHint.hidden = false;
                return;
            }

            matchHint.textContent = '';
            matchHint.hidden = true;
        }

        passwordInput.addEventListener('input', updatePasswordMatchHint);
        confirmInput.addEventListener('input', updatePasswordMatchHint);

        const controls = form.querySelectorAll('input, select');
        controls.forEach(function (control) {
            const eventName = control.tagName === 'SELECT' || control.type === 'checkbox' ? 'change' : 'input';
            control.addEventListener(eventName, function () {
                setFieldInvalid(control, false, '');
                if (feedback && !feedback.hidden) {
                    feedback.hidden = true;
                    feedback.textContent = '';
                }
            });
        });

        form.addEventListener('submit', function (event) {
            const fullName = document.getElementById('full_name');
            const email = document.getElementById('email');
            const identifier = document.getElementById('identifier');
            const dormSelect = document.getElementById('dormitory_id');
            const consent = document.getElementById('privacy_consent');

            let firstInvalid = null;

            const checks = [
                { el: fullName, valid: Boolean(fullName && fullName.value.trim() !== '') },
                { el: email, valid: Boolean(email && email.value.trim() !== '' && email.checkValidity()) },
                { el: identifier, valid: Boolean(identifier && identifier.value.trim() !== '') },
                { el: dormSelect, valid: Boolean(dormSelect && dormSelect.value !== '') },
                { el: passwordInput, valid: passwordInput.value.length >= 8 },
                { el: confirmInput, valid: confirmInput.value.length >= 8 && confirmInput.value === passwordInput.value },
                { el: consent, valid: Boolean(consent && consent.checked) }
            ];

            checks.forEach(function (item) {
                if (!item.el) {
                    return;
                }
                setFieldInvalid(item.el, !item.valid, 'register-client-feedback');
                if (!item.valid && !firstInvalid) {
                    firstInvalid = item.el;
                }
            });

            if (firstInvalid) {
                event.preventDefault();
                updatePasswordMatchHint();
                if (feedback && msgSummary) {
                    feedback.textContent = msgSummary;
                    feedback.hidden = false;
                }
                firstInvalid.focus();
            }
        });
    }

    function init() {
        bindPasswordToggle('toggle-password', 'password');
        bindPasswordToggle('toggle-password-confirm', 'password_confirm');
        initDormitoryCardQuickSelect();
        initInteractiveValidation();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
