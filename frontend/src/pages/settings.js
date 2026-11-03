// Settings with four tabs: About, Accounts, Users and Credits (settings.html?tab=accounts).
// Accounts saves your own profile and password through backend/api/account.php.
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

// Send a form to account.php: check it here first, then show the server's answer.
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
        setUser(user); // the header, the account popup and this page show the new name
        fillForm(profileForm, { username: user.username, email: user.email });
    });
});

passwordForm.addEventListener('submit', (event) => {
    event.preventDefault();
    sendAccountForm(passwordForm, 'password', validatePassword, () => passwordForm.reset());
});

// ---- Start ----

showTab(tabFromAddress());
const user = await startPage('settings');
fillForm(profileForm, { username: user.username, email: user.email });

if (user.is_admin) {
    startUsersTab();
} else if (tabFromAddress() === 'users') {
    // Viewers don't have the Users tab
    history.replaceState(null, '', link(routes.settings, { tab: 'accounts' }));
    showTab('accounts');
}
