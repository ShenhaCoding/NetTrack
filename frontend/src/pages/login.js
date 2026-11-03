// Sign in page.

import { renderIcons } from '../components/icons.js';
import { formValues, showFieldErrors, clearFieldErrors, showAlert, setBusy, startPasswordToggles } from '../components/form.js';
import { takeFlash } from '../components/toast.js';
import { findSignedInUser, signIn } from '../auth/session.js';
import { validateLogin } from '../validation/account.js';
import { routes, goTo } from '../routes/index.js';

const form = document.querySelector('[data-login-form]');
const alertBox = document.querySelector('[data-alert]');

renderIcons();
startPasswordToggles();

form.addEventListener('submit', async (event) => {
    event.preventDefault();
    const values = formValues(form);
    showAlert(alertBox, '');

    const errors = validateLogin(values);
    if (Object.keys(errors).length) {
        showFieldErrors(form, errors);
        return;
    }
    clearFieldErrors(form);

    setBusy(form, true);
    try {
        await signIn(values.login.trim(), values.password);
        goTo(routes.dashboard);
    } catch (error) {
        setBusy(form, false);
        showAlert(alertBox, error.message);
        showFieldErrors(form, error.errors);
        if (!Object.keys(error.errors ?? {}).length) {
            form.password.value = '';
            form.password.focus();
        }
    }
});

// Already signed in? Go straight to the dashboard.
if (await findSignedInUser()) {
    goTo(routes.dashboard);
} else {
    const saved = takeFlash(); // e.g. "You have been logged out." or "You were signed out after 30 minutes..."
    if (saved) showAlert(alertBox, saved.message, saved.type === 'error' ? 'error' : 'info');
}
