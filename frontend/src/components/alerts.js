// The bell in the page header. An alert is a device NetTrack found offline or back online.
//   - a red count of alerts this user hasn't seen yet
//   - a popup with the latest alerts (opening it marks them as seen)
//   - a message in the corner when a new alert comes in while a page is open
//   - the count in the tab title: "(2) Dashboard · NetTrack"
//
//   const alerts = renderAlerts();   // draws the bell (layout.js does this on every page)
//   alerts.start();                  // once someone is signed in: starts asking for alerts

import { html, render } from '../utils/html.js';
import { icon } from './icons.js';
import { showToast } from './toast.js';
import { useAlerts } from '../hooks/alerts.js';
import { api } from '../services/api.js';
import { routes, link } from '../routes/index.js';

// The newest alert this browser tab has already shown as a message, so going to another
// page doesn't show it again. sessionStorage only lives in this tab.
const SHOWN_KEY = 'nettrack-alert-shown';

export function renderAlerts() {
    const bell = document.createElement('button');
    bell.className = 'icon-btn bell';
    bell.type = 'button';
    bell.dataset.openModal = 'alerts-modal';
    bell.setAttribute('aria-label', 'Alerts');
    render(bell, html`${icon('bell')}<span class="bell-count" data-alert-count hidden></span>`);
    const actions = document.querySelector('.topbar-actions');
    actions.insertBefore(bell, actions.querySelector('.user-chip'));

    const popup = document.createElement('dialog');
    popup.className = 'modal';
    popup.id = 'alerts-modal';
    popup.setAttribute('aria-labelledby', 'alerts-title');
    render(popup, html`
        <button class="icon-btn modal-close" type="button" data-close-modal aria-label="Close">${icon('x')}</button>
        <div class="modal-icon modal-icon-alert">${icon('bell')}</div>
        <h2 id="alerts-title">Alerts</h2>
        <p class="modal-sub">Automatic devices that went offline or came back online.</p>
        <ul class="activity alerts" data-alert-list>
            <li class="empty-small">Loading alerts…</li>
        </ul>
        <div class="modal-actions">
            <button class="btn btn-secondary" type="button" data-close-modal>Close</button>
        </div>
    `);
    document.body.append(popup);

    const count = bell.querySelector('[data-alert-count]');
    const list = popup.querySelector('[data-alert-list]');
    let alerts = [];

    function showCount(unread) {
        count.hidden = unread === 0;
        count.textContent = unread > 9 ? '9+' : String(unread);
        bell.setAttribute('aria-label', unread ? `Alerts, ${unread} new` : 'Alerts');
        const title = document.title.replace(/^\(\d+\+?\) /, '');
        document.title = unread ? `(${count.textContent}) ${title}` : title;
    }

    function update(data) {
        alerts = data.alerts;
        showCount(data.unread);
        render(list, alerts.length
            ? alerts.map((alert, i) => alertItem(alert, i < data.unread))
            : html`<li class="empty-small">No alerts yet. When an automatic device goes offline, it shows up here.</li>`);
        announce(alerts);
        if (popup.open && data.unread) markSeen(); // a new one came in while the popup is open
    }

    // The newest alert shown in the popup counts as seen, and so do all before it.
    async function markSeen() {
        if (!alerts.length) return;
        try {
            const { unread } = await api.post('alerts.php', { seen_id: alerts[0].id }, { action: 'seen' });
            showCount(unread);
        } catch {
            // the count just stays until next time
        }
    }

    bell.addEventListener('click', markSeen); // modal.js opens the popup (data-open-modal)

    return {
        start: () => useAlerts(update),
    };
}

function alertItem(alert, isNew) {
    const content = html`
        <span class="dot dot-${alert.status}"></span>
        <div>
            <p class="activity-msg">${alert.message}</p>
            <p class="activity-meta">${alert.time}${isNew ? ' · New' : ''}</p>
        </div>
    `;
    // A link to the device on the Devices page, unless it has been deleted since
    return html`
        <li class="${isNew ? 'is-new' : ''}">
            ${alert.device
                ? html`<a class="alert-row" href="${link(routes.devices, { q: alert.device })}">${content}</a>`
                : html`<div class="alert-row">${content}</div>`}
        </li>
    `;
}

let shownId = readShown(); // null on the first page of a new tab

// A message in the corner for alerts that came in since this tab last looked.
// The first page of a new tab only remembers where things are: old alerts are in the popup.
function announce(alerts) {
    const newest = alerts[0]?.id ?? 0;
    if (shownId !== null) {
        const fresh = alerts.filter((alert) => alert.id > shownId);
        if (fresh.length) {
            const more = fresh.length - 1;
            const message = more ? `${fresh[0].message}, and ${more} more alert${more > 1 ? 's' : ''}` : fresh[0].message;
            showToast(message, fresh[0].status === 'offline' ? 'error' : 'success');
        }
    }
    if (shownId === null || newest > shownId) {
        shownId = newest;
        saveShown(newest);
    }
}

function readShown() {
    try {
        const saved = sessionStorage.getItem(SHOWN_KEY);
        return saved === null ? null : Number(saved);
    } catch {
        return null;
    }
}

function saveShown(id) {
    try {
        sessionStorage.setItem(SHOWN_KEY, String(id));
    } catch {
        // storage can be blocked (private windows); then only this page remembers (shownId)
    }
}
