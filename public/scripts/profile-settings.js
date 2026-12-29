/**
 * Profile settings client interactions (/profile-settings).
 * - Loaded with `defer` via layout.html.php ($scripts)
 * - Wires password visibility toggles across Security & Danger Zone forms
 * - Highlights active sidebar anchor link
 * - Validates password policy (8-128 chars, letter + digit, confirmation match)
 *   and delete-account confirmation checkbox without hardcoded UI strings
 */
(function () {
    'use strict';

    function setFeedback(el, message, variant) {
        if (!el) {
            return;
        }

        if (!message) {
            el.hidden = true;
            el.textContent = '';
            el.classList.remove('profile-feedback--error', 'profile-feedback--info');
            return;
        }

        el.classList.remove('profile-feedback--error', 'profile-feedback--info');
        el.classList.add(variant === 'info' ? 'profile-feedback--info' : 'profile-feedback--error');
        el.setAttribute('role', variant === 'info' ? 'status' : 'alert');
        el.textContent = message;
        el.hidden = false;
    }

    function setInputInvalid(input, isInvalid, describedById) {
        if (!input) {
            return;
        }

        input.classList.toggle('is-invalid', isInvalid);

        const existingTokens = (input.getAttribute('aria-describedby') || '')
            .split(/\s+/)
            .filter(Boolean);

        if (isInvalid) {
            input.setAttribute('aria-invalid', 'true');
            if (describedById && !existingTokens.includes(describedById)) {
                existingTokens.push(describedById);
                input.setAttribute('aria-describedby', existingTokens.join(' '));
            }
        } else {
            input.removeAttribute('aria-invalid');
            if (describedById) {
                const remainingTokens = existingTokens.filter(function (token) {
                    return token !== describedById;
                });
                if (remainingTokens.length > 0) {
                    input.setAttribute('aria-describedby', remainingTokens.join(' '));
                } else {
                    input.removeAttribute('aria-describedby');
                }
            }
        }
    }

    function initPasswordToggles() {
        const toggleButtons = document.querySelectorAll('[data-password-toggle]');
        toggleButtons.forEach(function (button) {
            const targetId = button.dataset.passwordToggle;
            const input = targetId ? document.getElementById(targetId) : null;
            if (!input) {
                return;
            }

            button.addEventListener('click', function () {
                const shouldReveal = input.type === 'password';
                input.type = shouldReveal ? 'text' : 'password';
                button.setAttribute('aria-pressed', String(shouldReveal));

                const nextLabel = shouldReveal ? button.dataset.labelHide : button.dataset.labelShow;
                if (nextLabel) {
                    button.setAttribute('aria-label', nextLabel);
                }
            });
        });
    }

    function initSidebarActiveState() {
        const links = Array.from(document.querySelectorAll('.profile-side-link[data-profile-nav]'));
        if (links.length === 0) {
            return;
        }

        function setActiveById(targetId) {
            links.forEach(function (link) {
                const isMatch = link.dataset.profileNav === targetId;
                link.classList.toggle('is-active', isMatch);
                if (isMatch) {
                    link.setAttribute('aria-current', 'location');
                } else {
                    link.removeAttribute('aria-current');
                }
            });
        }

        const initialHash = window.location.hash.replace(/^#/, '');
        if (initialHash) {
            const matchingLink = links.find(function (link) {
                return link.dataset.profileNav === initialHash;
            });
            if (matchingLink) {
                setActiveById(initialHash);
            }
        }

        links.forEach(function (link) {
            link.addEventListener('click', function () {
                if (link.dataset.profileNav) {
                    setActiveById(link.dataset.profileNav);
                }
            });
        });
    }

    function meetsPasswordPolicy(value) {
        if (value.length < 8 || value.length > 128) {
            return false;
        }

        return /[A-Za-z\p{L}]/u.test(value) && /\d/.test(value);
    }

    function initPasswordForm() {
        const form = document.getElementById('profile-password-form');
        if (!form) {
            return;
        }

        const currentInput = document.getElementById('current_password');
        const newInput = document.getElementById('new_password');
        const confirmInput = document.getElementById('new_password_confirm');
        const feedback = document.getElementById('profile-password-feedback');
        const liveHint = document.getElementById('profile-password-live-hint');

        const msgMissing = form.dataset.msgMissing || '';
        const msgPolicy = form.dataset.msgPolicy || '';
        const msgMismatch = form.dataset.msgMismatch || '';
        const msgPreview = form.dataset.msgPreview || '';

        function updateLiveHint() {
            if (!liveHint || !newInput || !confirmInput) {
                return;
            }

            const nextVal = newInput.value;
            const confirmVal = confirmInput.value;

            if (nextVal.length > 0 && !meetsPasswordPolicy(nextVal)) {
                liveHint.textContent = msgPolicy;
                liveHint.hidden = false;
                return;
            }

            if (confirmVal.length > 0 && nextVal !== confirmVal) {
                liveHint.textContent = msgMismatch;
                liveHint.hidden = false;
                return;
            }

            liveHint.textContent = '';
            liveHint.hidden = true;
        }

        [currentInput, newInput, confirmInput].forEach(function (input) {
            if (!input) {
                return;
            }
            input.addEventListener('input', function () {
                setInputInvalid(input, false, 'profile-password-feedback');
                setFeedback(feedback, '', 'error');
                updateLiveHint();
            });
        });

        form.addEventListener('submit', function (event) {
            const currentVal = currentInput ? currentInput.value : '';
            const nextVal = newInput ? newInput.value : '';
            const confirmVal = confirmInput ? confirmInput.value : '';

            let errorMsg = '';
            let firstInvalid = null;

            const currentMissing = currentVal === '';
            const nextMissing = nextVal === '';
            const confirmMissing = confirmVal === '';

            if (currentMissing || nextMissing || confirmMissing) {
                errorMsg = msgMissing;
                setInputInvalid(currentInput, currentMissing, 'profile-password-feedback');
                setInputInvalid(newInput, nextMissing, 'profile-password-feedback');
                setInputInvalid(confirmInput, confirmMissing, 'profile-password-feedback');
                firstInvalid = currentMissing ? currentInput : (nextMissing ? newInput : confirmInput);
            } else if (!meetsPasswordPolicy(nextVal)) {
                errorMsg = msgPolicy;
                setInputInvalid(currentInput, false, 'profile-password-feedback');
                setInputInvalid(newInput, true, 'profile-password-feedback');
                setInputInvalid(confirmInput, false, 'profile-password-feedback');
                firstInvalid = newInput;
            } else if (nextVal !== confirmVal) {
                errorMsg = msgMismatch;
                setInputInvalid(currentInput, false, 'profile-password-feedback');
                setInputInvalid(newInput, false, 'profile-password-feedback');
                setInputInvalid(confirmInput, true, 'profile-password-feedback');
                firstInvalid = confirmInput;
            } else {
                setInputInvalid(currentInput, false, 'profile-password-feedback');
                setInputInvalid(newInput, false, 'profile-password-feedback');
                setInputInvalid(confirmInput, false, 'profile-password-feedback');
            }

            if (errorMsg !== '') {
                event.preventDefault();
                setFeedback(feedback, errorMsg, 'error');
                if (firstInvalid) {
                    firstInvalid.focus();
                }
                return;
            }

            if (form.dataset.previewOnly === '1') {
                event.preventDefault();
                setFeedback(feedback, msgPreview, 'info');
            }
        });
    }

    function initDeleteForm() {
        const form = document.getElementById('profile-delete-form');
        if (!form) {
            return;
        }

        const passwordInput = document.getElementById('delete_current_password');
        const confirmCheckbox = document.getElementById('confirm_delete');
        const feedback = document.getElementById('profile-delete-feedback');

        const msgPassword = form.dataset.msgPassword || '';
        const msgConfirm = form.dataset.msgConfirm || '';
        const msgPreview = form.dataset.msgPreview || '';

        if (passwordInput) {
            passwordInput.addEventListener('input', function () {
                setInputInvalid(passwordInput, false, 'profile-delete-feedback');
                setFeedback(feedback, '', 'error');
            });
        }

        if (confirmCheckbox) {
            confirmCheckbox.addEventListener('change', function () {
                setInputInvalid(confirmCheckbox, false, 'profile-delete-feedback');
                setFeedback(feedback, '', 'error');
            });
        }

        form.addEventListener('submit', function (event) {
            const hasPassword = Boolean(passwordInput && passwordInput.value !== '');
            const isConfirmed = Boolean(confirmCheckbox && confirmCheckbox.checked);

            setInputInvalid(passwordInput, !hasPassword, 'profile-delete-feedback');
            setInputInvalid(confirmCheckbox, !isConfirmed, 'profile-delete-feedback');

            if (!hasPassword) {
                event.preventDefault();
                setFeedback(feedback, msgPassword, 'error');
                if (passwordInput) {
                    passwordInput.focus();
                }
                return;
            }

            if (!isConfirmed) {
                event.preventDefault();
                setFeedback(feedback, msgConfirm, 'error');
                if (confirmCheckbox) {
                    confirmCheckbox.focus();
                }
                return;
            }

            if (form.dataset.previewOnly === '1') {
                event.preventDefault();
                setFeedback(feedback, msgPreview, 'info');
            }
        });
    }

    function init() {
        initPasswordToggles();
        initSidebarActiveState();
        initPasswordForm();
        initDeleteForm();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
