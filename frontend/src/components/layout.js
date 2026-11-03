// What every signed-in page shares: the sidebar, the alerts bell and account chip in the page
// header, and the account popup. Each page's script starts with:
//
//   const user = await startPage('devices', loadDevices);
//
// startPage() draws the layout and shows the page straight away, with the name remembered from
// the last page, so going to another page doesn't blank the screen. Then it checks that someone
// is signed in (or goes to the login page) while the page loads its own data.

import { html, render } from '../utils/html.js';
import { icon, logo, renderIcons } from './icons.js';
import { startModals } from './modal.js';
import { startMenus } from './menu.js';
import { startPasswordToggles } from './form.js';
import { renderAlerts } from './alerts.js';
import { flash, showFlash, showToast } from './toast.js';
import { requireUser, signOut } from '../auth/session.js';
import { onUserChange, rememberedUser } from '../context/user.js';
import { routes, link, goTo } from '../routes/index.js';

const NAV = [
    ['dashboard', 'Dashboard', routes.dashboard],
    ['devices', 'Devices', routes.devices],
    ['reports', 'Reports', routes.reports],
    ['settings', 'Settings', routes.settings],
];

export async function startPage(activeNav, load = async () => {}) {
    renderIcons(document.body);
    startModals();
    startMenus();
    startPasswordToggles();

    renderSidebar(activeNav);
    renderAccount();
    recheckWhenRestored();
    const alerts = renderAlerts();
    const remembered = rememberedUser();
    if (remembered) showUser(remembered);
    else document.body.classList.add('is-checking'); // e.g. just logged out: show nothing until the server answers

    let loadError = null;
    let user;
    try {
        [user] = await Promise.all([
            requireUser(),
            load().catch((error) => { loadError = error; }),
        ]);
    } catch (error) {
        // e.g. the database is down: say so instead of an empty page
        document.body.classList.remove('is-checking');
        showStartError(error);
        return new Promise(() => {}); // the rest of the page can't work without a user
    }

    document.body.classList.remove('is-checking');
    showUser(user);
    onUserChange((changed) => changed && showUser(changed));
    showFlash();
    alerts.start();
    if (loadError) showToast(loadError.message, 'error');
    return user;
}

function showStartError(error) {
    const main = document.querySelector('.main');
    render(main, html`<div class="alert" role="alert">${icon('alert')}${error.message}</div>`);
}

// The browser's Back and Forward buttons can show a page straight from memory (the back-forward
// cache) without running it again, for example the dashboard after logging out. So the page is
// hidden when it's left, and when it comes back that way it's only shown again once the server
// says someone is still signed in. Otherwise api.js goes to the login page.
function recheckWhenRestored() {
    window.addEventListener('pagehide', () => document.body.classList.add('is-checking'));
    window.addEventListener('pageshow', async (event) => {
        if (!event.persisted) {
            document.body.classList.remove('is-checking');
            return;
        }
        document.body.classList.add('is-checking');
        try {
            await requireUser();
        } catch {
            // the server can't be reached: show the page as it was
        }
        document.body.classList.remove('is-checking');
    });
}

function renderSidebar(activeNav) {
    const sidebar = document.createElement('aside');
    sidebar.className = 'sidebar';
    sidebar.id = 'sidebar';
    render(sidebar, html`
        <div class="sidebar-top">
            <a class="brand" href="${routes.dashboard}">
                <span class="brand-logo">${logo()}</span>
                <span class="brand-text"><strong>NetTrack</strong><small>Network Control</small></span>
            </a>
            <button class="icon-btn nav-toggle" type="button" aria-controls="main-nav" aria-expanded="false" aria-label="Menu">${icon('menu')}</button>
        </div>
        <nav class="nav" id="main-nav" aria-label="Main">
            ${NAV.map(([key, label, href]) => html`
                <a class="nav-link${key === activeNav ? ' is-active' : ''}" href="${href}"${key === activeNav ? html` aria-current="page"` : ''}>
                    ${icon(key)}<span>${label}</span>
                </a>
            `)}
        </nav>
    `);
    document.querySelector('.app').prepend(sidebar);

    // Mobile menu
    const toggle = sidebar.querySelector('.nav-toggle');
    toggle.addEventListener('click', () => {
        const open = sidebar.classList.toggle('is-open');
        toggle.setAttribute('aria-expanded', String(open));
    });
}

function renderAccount() {
    const chip = document.createElement('button');
    chip.className = 'user-chip';
    chip.type = 'button';
    chip.dataset.openModal = 'profile-modal';
    chip.setAttribute('aria-label', 'Account');
    render(chip, html`
        <span class="avatar" data-user="initial"></span>
        <span class="user-chip-text"><strong data-user="name"></strong><small data-user="role"></small></span>
    `);
    document.querySelector('.topbar-actions').append(chip);

    const popup = document.createElement('dialog');
    popup.className = 'modal';
    popup.id = 'profile-modal';
    popup.setAttribute('aria-labelledby', 'profile-title');
    render(popup, html`
        <button class="icon-btn modal-close" type="button" data-close-modal aria-label="Close">${icon('x')}</button>
        <div class="profile-head">
            <span class="avatar avatar-lg" data-user="initial"></span>
            <div>
                <h2 id="profile-title" data-user="name"></h2>
                <p data-user="role"></p>
            </div>
        </div>
        <dl class="details">
            <dt>Username</dt><dd data-user="username"></dd>
            <dt>Email</dt><dd data-user="email"></dd>
        </dl>
        <div class="modal-actions">
            <a class="btn btn-secondary" href="${link(routes.settings, { tab: 'accounts' })}">${icon('user')}Account settings</a>
            <button class="btn btn-primary" type="button" data-logout>${icon('logout')}Log out</button>
        </div>
    `);
    document.body.append(popup);

    const logoutButton = popup.querySelector('[data-logout]');
    logoutButton.addEventListener('click', async () => {
        logoutButton.disabled = true;
        try {
            flash(await signOut(), 'info');
            goTo(routes.login);
        } catch (error) {
            logoutButton.disabled = false;
            showToast(error.message, 'error');
        }
    });
}

// Every [data-user="name"] (or username, email, role, initial) on the page shows that detail.
// A Viewer doesn't see the buttons marked data-admin-only (Add, Edit, Delete): see style.css.
function showUser(user) {
    document.body.classList.toggle('is-viewer', user.is_admin === false);
    document.querySelectorAll('[data-user]').forEach((element) => {
        const value = user[element.dataset.user] ?? '';
        if (element instanceof HTMLInputElement) element.value = value;
        else element.textContent = value;
    });
}
