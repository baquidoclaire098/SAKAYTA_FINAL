document.addEventListener('DOMContentLoaded', function () {

    'use strict';

    // ==========================================
    // PASSWORD VISIBILITY TOGGLE
    // ==========================================

    const passwordToggles = document.querySelectorAll(
        '.toggle-password'
    );

    passwordToggles.forEach(button => {

        button.addEventListener('click', event => {

            event.preventDefault();

            const passwordInput = document.getElementById(
                button.dataset.target
            );

            const icon = button.querySelector('i');

            if (!passwordInput) return;

            const isPassword =
                passwordInput.type === 'password';

            passwordInput.type =
                isPassword ? 'text' : 'password';

            if (icon) {
                icon.classList.toggle('bi-eye', !isPassword);
                icon.classList.toggle('bi-eye-slash', isPassword);
            }

            const label = isPassword
                ? 'Hide password'
                : 'Show password';

            button.setAttribute('aria-label', label);
            button.setAttribute('title', label);

        });

    });


    // ==========================================
    // REGISTRATION FORM VALIDATION
    // ==========================================

    const password = document.getElementById('password');

    const confirmPassword = document.getElementById(
        'confirm_password'
    );

    const registerForm = confirmPassword?.closest('form');

    if (!registerForm || !password) return;


    // ==========================================
    // INLINE ERROR MESSAGE
    // ==========================================

    const errorMessage = document.createElement('small');

    errorMessage.id = 'passwordMatchError';
    errorMessage.style.color = '#dc2626';
    errorMessage.style.display = 'block';
    errorMessage.style.marginTop = '6px';

    errorMessage.setAttribute('aria-live', 'polite');

    const inputWrapper = confirmPassword.closest(
        '.input-wrapper'
    );

    (inputWrapper || confirmPassword).after(errorMessage);

    confirmPassword.setAttribute(
        'aria-describedby',
        'passwordMatchError'
    );


    // ==========================================
    // PASSWORD CONFIRMATION
    // ==========================================

    const validatePasswords = () => {

        const mismatch =
            confirmPassword.value !== '' &&
            password.value !== confirmPassword.value;

        const message = mismatch
            ? 'Passwords do not match.'
            : '';

        errorMessage.textContent = message;

        confirmPassword.setCustomValidity(message);

        return !mismatch;

    };

    password.addEventListener('input', validatePasswords);

    confirmPassword.addEventListener(
        'input',
        validatePasswords
    );


    // ==========================================
    // FORM SUBMISSION VALIDATION
    // ==========================================

    registerForm.addEventListener('submit', event => {

        if (
            !validatePasswords() ||
            !registerForm.checkValidity()
        ) {

            event.preventDefault();

            registerForm.reportValidity();

        }

    });

});
