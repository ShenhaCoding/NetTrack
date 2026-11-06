// Settings page with four tabs: About, Accounts, Users and Credits (settings.html?tab=accounts).
// Accounts = your own profile and password (backend/api/account.php).
// Users (administrators only) is in settings-users.js.

import { startPage } from '../components/layout.js';
import { formValues, fillForm, showFieldErrors, clearFieldErrors, setBusy } from '../components/form.js';
import { showToast } from '../components/toast.js';
import { api } from '../services/api.js';
import { setUser } from '../context/user.js';
import { validateProfile, validatePassword } from '../validation/account.js';
import { routes, link } from '../routes/index.js';
import { startUsersTab } from './settings-users.js';

const TABS = ['about', 'accounts', 'users', 'credits'];

const profileForm = document.querySelector('[data-profile-form]');
const passwordForm = document.querySelector('[data-password-form]');
const emailSwitch = document.querySelector('[data-email-alerts]');
const testEmailButton = document.querySelector('[data-test-email]');
const tabLinks = document.querySelectorAll('.settings-link');

// ---- Tabs ----

function tabFromAddress() {
    const tab = new URLSearchParams(window.location.search).get('tab');
    return TABS.includes(tab) ? tab : 'about';
}

function showTab(tab) {
    document.querySelectorAll('[data-tab-panel]').forEach((panel) => {
        panel.hidden = panel.dataset.tabPanel !== tab;
    });
    tabLinks.forEach((tabLink) => {
        const active = tabLink.dataset.tab === tab;
        tabLink.classList.toggle('is-active', active);
        if (active) tabLink.setAttribute('aria-current', 'page');
        else tabLink.removeAttribute('aria-current');
    });
}

tabLinks.forEach((tabLink) => {
    tabLink.addEventListener('click', (event) => {
        event.preventDefault();
        history.pushState(null, '', link(routes.settings, { tab: tabLink.dataset.tab }));
        showTab(tabLink.dataset.tab);
    });
});
window.addEventListener('popstate', () => showTab(tabFromAddress()));

// "Find a setting..." hides the tabs that don't match
document.querySelector('[data-filter-settings]').addEventListener('input', (event) => {
    const query = event.target.value.trim().toLowerCase();
    tabLinks.forEach((tabLink) => {
        const text = `${tabLink.textContent} ${tabLink.dataset.keywords}`.toLowerCase();
        tabLink.hidden = query !== '' && !text.includes(query);
    });
});

// ---- Accounts ----

// Send a form to account.php: check it here first, then show the answer.
async function sendAccountForm(form, action, validate, onSaved) {
    const values = formValues(form);
    const errors = validate(values);
    if (Object.keys(errors).length) {
        showFieldErrors(form, errors);
        return;
    }
    clearFieldErrors(form);

    setBusy(form, true);
    try {
        const data = await api.post('account.php', values, { action });
        onSaved(data);
        showToast(data.message);
    } catch (error) {
        showFieldErrors(form, error.errors);
        if (!Object.keys(error.errors ?? {}).length) showToast(error.message, 'error');
    } finally {
        setBusy(form, false);
    }
}

profileForm.addEventListener('submit', (event) => {
    event.preventDefault();
    sendAccountForm(profileForm, 'profile', validateProfile, ({ user }) => {
        setUser(user); // the header and this page show the new name
        fillForm(profileForm, { username: user.username, email: user.email });
    });
});

passwordForm.addEventListener('submit', (event) => {
    event.preventDefault();
    sendAccountForm(passwordForm, 'password', validatePassword, () => passwordForm.reset());
});

// ---- Email alerts (your own on/off switch) ----

async function loadEmailAlerts() {
    const data = await api.get('account.php');
    emailSwitch.checked = data.email_alerts;
    emailSwitch.disabled = false;
    document.querySelector('[data-email-every]').textContent = data.every_minutes;
}

emailSwitch.addEventListener('change', async () => {
    const enabled = emailSwitch.checked;
    emailSwitch.disabled = true;
    try {
        const { message } = await api.post('account.php', { enabled }, { action: 'email_alerts' });
        showToast(message);
    } catch (error) {
        emailSwitch.checked = !enabled; // didn't save: put the switch back
        showToast(error.message, 'error');
    } finally {
        emailSwitch.disabled = false;
    }
});

testEmailButton.addEventListener('click', async () => {
    testEmailButton.disabled = true;
    try {
        const { message } = await api.post('account.php', {}, { action: 'test_email' });
        showToast(message);
    } catch (error) {
        showToast(error.message, 'error'); // e.g. the email server refused the password
    } finally {
        testEmailButton.disabled = false;
    }
});

// ---- Start ----

showTab(tabFromAddress());
const user = await startPage('settings');
fillForm(profileForm, { username: user.username, email: user.email });
loadEmailAlerts().catch((error) => showToast(error.message, 'error'));

if (user.is_admin) {
    startUsersTab();
} else if (tabFromAddress() === 'users') {
    // Viewers don't have the Users tab
    history.replaceState(null, '', link(routes.settings, { tab: 'accounts' }));
    showTab('accounts');
}
