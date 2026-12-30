/**
 * Profile settings client interactions (/profile-settings).
 * - Loaded with `defer` via layout.html.php ($scripts)
 * - Wires password visibility toggles across Security & Danger Zone forms
 * - Highlights active sidebar anchor link
 * - Validates password policy (min 8 Unicode chars, max 128 UTF-8 bytes, letter + digit, match)
 *   and delete-account confirmation checkbox without hardcoded UI strings
 * - Prevents double submission during Argon2id verification (`disabled` + `aria-busy`)
 * - Moves focus to the first server-flagged invalid control or error alert on reload
 */
(function () {
    'use strict';

    const utf8Encoder = typeof TextEncoder === 'function' ? new TextEncoder() : null;

    function utf8ByteLength(value) {
        if (utf8Encoder) {
            return utf8Encoder.encode(value).length;
        }

        let bytes = 0;
        for (const char of value) {
            const codePoint = char.codePointAt(0);
            if (codePoint <= 0x7f) {
                bytes += 1;
            } else if (codePoint <= 0x7ff) {
                bytes += 2;
            } else if (codePoint <= 0xffff) {
                bytes += 3;
            } else {
                bytes += 4;
            }
        }
        return bytes;
    }

    function setFeedback(el, message, variant) {
        if (!el) {
            return;
        }

        if (!message) {
            el.hidden = true;
            el.textContent = '';
            el.classList.remove('profile-feedback--error', 'profile-feedback--info');
            el.setAttribute('role', 'status');
            el.setAttribute('aria-live', 'polite');
            return;
        }

        const isInfo = variant === 'info';
        el.classList.remove('profile-feedback--error', 'profile-feedback--info');
        el.classList.add(isInfo ? 'profile-feedback--info' : 'profile-feedback--error');

        if (isInfo) {
            el.setAttribute('role', 'status');
            el.setAttribute('aria-live', 'polite');
        } else {
            el.setAttribute('role', 'alert');
            el.removeAttribute('aria-live');
        }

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

    function lockFormSubmission(form) {
        form.dataset.submitting = 'true';
        form.setAttribute('aria-busy', 'true');

        const submitButton = form.querySelector('button[type="submit"]');
        if (submitButton) {
            submitButton.disabled = true;
            submitButton.setAttribute('aria-busy', 'true');
        }
    }

    function resetFormSubmission(form) {
        if (!form) {
            return;
        }

        delete form.dataset.submitting;
        form.removeAttribute('aria-busy');

        const submitButton = form.querySelector('button[type="submit"]');
        if (submitButton) {
            submitButton.disabled = false;
            submitButton.removeAttribute('aria-busy');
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
            return function () {};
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

        return setActiveById;
    }

    function meetsPasswordPolicy(value) {
        const charCount = Array.from(value).length;
        if (charCount < 8 || utf8ByteLength(value) > 128) {
            return false;
        }

        return /\p{L}/u.test(value) && /[0-9]/.test(value);
    }

    function initPasswordForm() {
        const form = document.getElementById('profile-password-form');
        if (!form) {
            return null;
        }

        const currentInput = document.getElementById('current_password');
        const newInput = document.getElementById('new_password');
        const confirmInput = document.getElementById('new_password_confirm');
        const feedback = document.getElementById('profile-password-feedback');
        const liveHint = document.getElementById('profile-password-live-hint');

        const msgMissing = form.dataset.msgMissing || '';
        const msgPolicy = form.dataset.msgPolicy || '';
        const msgMismatch = form.dataset.msgMismatch || '';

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
            if (form.dataset.submitting === 'true') {
                event.preventDefault();
                return;
            }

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

            lockFormSubmission(form);
        });

        return form;
    }

    function initDeleteForm() {
        const form = document.getElementById('profile-delete-form');
        if (!form) {
            return null;
        }

        const passwordInput = document.getElementById('delete_current_password');
        const confirmCheckbox = document.getElementById('confirm_delete');
        const feedback = document.getElementById('profile-delete-feedback');

        const msgPassword = form.dataset.msgPassword || '';
        const msgConfirm = form.dataset.msgConfirm || '';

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
            if (form.dataset.submitting === 'true') {
                event.preventDefault();
                return;
            }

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

            lockFormSubmission(form);
        });

        return form;
    }

    function initServerErrorFocus(setActiveSection) {
        const targets = [
            {
                sectionId: 'security',
                form: document.getElementById('profile-password-form'),
                feedback: document.getElementById('profile-password-feedback'),
            },
            {
                sectionId: 'danger-zone',
                form: document.getElementById('profile-delete-form'),
                feedback: document.getElementById('profile-delete-feedback'),
            },
        ];

        for (const target of targets) {
            if (!target.form || !target.feedback || target.feedback.hidden) {
                continue;
            }

            if (typeof setActiveSection === 'function') {
                setActiveSection(target.sectionId);
            }

            const firstInvalid = target.form.querySelector('[aria-invalid="true"]');
            if (firstInvalid && typeof firstInvalid.focus === 'function') {
                firstInvalid.focus();
            } else if (typeof target.feedback.focus === 'function') {
                target.feedback.focus();
            }

            break;
        }
    }

    function init() {
        initPasswordToggles();
        const setActiveSection = initSidebarActiveState();
        const passwordForm = initPasswordForm();
        const deleteForm = initDeleteForm();
        initServerErrorFocus(setActiveSection);

        window.addEventListener('pageshow', function () {
            resetFormSubmission(passwordForm);
            resetFormSubmission(deleteForm);
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
