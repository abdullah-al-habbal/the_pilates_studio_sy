// public/js/operations/modules/password-toggle.js

/** "Show" buttons on password inputs. Hidden in the markup: without JavaScript they would do nothing. */
export function initPasswordToggles() {
    document.querySelectorAll('[data-password-toggle]').forEach((button) => {
        const input = document.getElementById(button.dataset.passwordToggle);
        const show = (visible) => {
            input.type = visible ? 'text' : 'password';
            button.setAttribute('aria-pressed', String(visible));
        };

        button.hidden = false;
        button.addEventListener('click', () => show(input.type === 'password'));
        // Sent as a password field, so that the browser offers to save it and never keeps it as plain text.
        input.form.addEventListener('submit', () => show(false));
    });

    document.querySelector('[aria-invalid="true"]')?.focus();
}
