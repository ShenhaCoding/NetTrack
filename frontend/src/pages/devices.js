// Devices page: live search, filters, pages, and the View / Delete popups.
// The search is kept in the address bar (?q=&status=&type=&page=), so links
// to a filtered list work and Back goes to the previous list.

import { startPage } from '../components/layout.js';
import { statCards } from '../components/stat-cards.js';
import { pagination } from '../components/pagination.js';
import { statusHistory, uptimeClass } from '../components/status-history.js';
import { startNetworkScan } from './devices-scan.js';
import { closeMenu } from '../components/menu.js';
import { setBusy } from '../components/form.js';
import { showToast } from '../components/toast.js';
import { icon } from '../components/icons.js';
import { useLiveStatus } from '../hooks/live-status.js';
import { api } from '../services/api.js';
import { DEVICE_STATUSES, DEVICE_TYPES } from '../validation/device.js';
import { html, render } from '../utils/html.js';
import { routes, link } from '../routes/index.js';

const SEARCH_DELAY_MS = 400;

const searchForm = document.querySelector('[data-search-form]');
const filters = document.querySelector('[data-filters]');
const rows = document.querySelector('[data-rows]');
const results = document.querySelector('[data-results]');
const pager = document.querySelector('[data-pagination]');
const count = document.querySelector('[data-count]');
const clearLink = filters.querySelector('[data-clear-filters]');
const emptyFiltered = document.querySelector('[data-empty="filtered"]');
const emptyNone = document.querySelector('[data-empty="none"]');
const viewModal = document.getElementById('view-modal');
const deleteModal = document.getElementById('delete-modal');
const deleteForm = deleteModal.querySelector('[data-delete-form]');
const cards = statCards(document.querySelector('[data-stat-cards]'));
// Not called "history": that name is taken by the browser (pushState)
const historyPanel = statusHistory(viewModal.querySelector('[data-status-history]'));

filters.status.append(...Object.entries(DEVICE_STATUSES).map(([value, label]) => new Option(label, value)));
filters.type.append(...DEVICE_TYPES.map((type) => new Option(type, type)));

let query = readQuery();
let devices = new Map(); // id -> device on this page
let loads = 0;
let views = 0;
let deleting = null;

function readQuery() {
    const params = new URLSearchParams(window.location.search);
    return {
        q: params.get('q') ?? '',
        status: params.get('status') ?? '',
        type: params.get('type') ?? '',
        page: Number(params.get('page')) || 1,
    };
}

const isFiltered = () => query.q !== '' || query.status !== '' || query.type !== '';
const pageLink = (page) => link(routes.devices, { ...query, page: page > 1 ? page : '' });

function showQueryInControls() {
    searchForm.q.value = query.q;
    filters.status.value = query.status;
    filters.type.value = query.type;
}

// ---- Loading and drawing the list ----

async function loadDevices() {
    const ticket = ++loads;
    const data = await api.get('devices.php', query);
    if (ticket !== loads) return; // a newer search started; its answer wins

    if (data.page !== query.page) {
        // e.g. the last device on the last page was deleted
        query.page = data.page;
        history.replaceState(null, '', pageLink(query.page));
    }
    devices = new Map(data.devices.map((device) => [device.id, device]));
    cards.update(data.counts);
    showList(data);
}

function showList(data) {
    closeMenu();
    render(rows, data.devices.map(deviceRow));
    render(pager, pagination(data, pageLink));

    results.hidden = data.devices.length === 0;
    pager.hidden = data.pages <= 1;
    emptyFiltered.hidden = data.devices.length > 0 || !isFiltered();
    emptyNone.hidden = data.devices.length > 0 || isFiltered();
    clearLink.hidden = !isFiltered();
    count.textContent = data.total
        ? `Showing ${data.from}–${data.to} of ${data.total} device${data.total === 1 ? '' : 's'}`
        : '';
}

function statusBadge(status) {
    return html`<span class="badge badge-${status}" data-status-badge>${DEVICE_STATUSES[status] ?? status}</span>`;
}

// "2 mins ago" and, when it answered, how fast: "· 12 ms"
function lastChecked(device) {
    return html`${device.last_checked}${device.response && html` <span class="response">· ${device.response}</span>`}`;
}

// The 7-day uptime, coloured like in the View popup
function uptimeCell(uptime) {
    return uptime === null || uptime === undefined
        ? html`<span class="muted">—</span>`
        : html`<strong class="${uptimeClass(uptime)}">${uptime}%</strong>`;
}

function deviceRow(device) {
    return html`
        <tr data-device-id="${device.id}">
            <td><strong>${device.name}</strong></td>
            <td>${device.type}</td>
            <td class="mono">${device.ip_address}</td>
            <td>${device.location}</td>
            <td>${statusBadge(device.status)}</td>
            <td>${uptimeCell(device.uptime)}</td>
            <td class="muted" data-last-checked>${lastChecked(device)}</td>
            <td class="col-actions">
                <button class="icon-btn" type="button" data-menu-toggle aria-haspopup="menu" aria-expanded="false" aria-label="Actions for ${device.name}">${icon('more')}</button>
                <div class="menu" role="menu" hidden>
                    <button type="button" role="menuitem" data-view-device>${icon('eye')}View</button>
                    <a role="menuitem" href="${link(routes.deviceForm, { id: device.id })}" data-admin-only>${icon('edit')}Edit</a>
                    <button type="button" role="menuitem" class="danger" data-delete-device data-admin-only>${icon('trash')}Delete</button>
                </div>
            </td>
        </tr>
    `;
}

// Change the search, filters or page, update the address bar and load the list.
function changeQuery(changes, { replace = false } = {}) {
    query = { ...query, ...changes };
    history[replace ? 'replaceState' : 'pushState'](null, '', pageLink(query.page));
    loadDevices().catch((error) => showToast(error.message, 'error'));
}

// ---- Search, filters and pages ----

let searchTimer;
searchForm.q.addEventListener('input', () => {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => changeQuery({ q: searchForm.q.value.trim(), page: 1 }, { replace: true }), SEARCH_DELAY_MS);
});

searchForm.addEventListener('submit', (event) => {
    event.preventDefault();
    clearTimeout(searchTimer);
    changeQuery({ q: searchForm.q.value.trim(), page: 1 });
});

filters.addEventListener('change', (event) => {
    changeQuery({ [event.target.name]: event.target.value, page: 1 });
});
filters.addEventListener('submit', (event) => event.preventDefault());

document.querySelectorAll('[data-clear-filters]').forEach((clear) => {
    clear.addEventListener('click', (event) => {
        event.preventDefault();
        clearTimeout(searchTimer);
        changeQuery({ q: '', status: '', type: '', page: 1 });
        showQueryInControls();
    });
});

// The summary cards link to devices.html?status=...; here they just change the list.
document.querySelector('[data-stat-cards]').addEventListener('click', (event) => {
    const card = event.target.closest('a[href]');
    if (!card || event.ctrlKey || event.metaKey || event.shiftKey) return; // Ctrl+click still opens a new tab
    event.preventDefault();
    clearTimeout(searchTimer);
    changeQuery({ q: '', status: new URL(card.href).searchParams.get('status') ?? '', type: '', page: 1 });
    showQueryInControls();
});

pager.addEventListener('click', (event) => {
    const pageLinkElement = event.target.closest('[data-page]');
    if (!pageLinkElement) return;
    event.preventDefault();
    changeQuery({ page: Number(pageLinkElement.dataset.page) });
});

window.addEventListener('popstate', () => {
    query = readQuery();
    showQueryInControls();
    loadDevices().catch((error) => showToast(error.message, 'error'));
});

// ---- View and Delete popups ----

rows.addEventListener('click', (event) => {
    const row = event.target.closest('tr[data-device-id]');
    const device = row && devices.get(Number(row.dataset.deviceId));
    if (!device) return;

    if (event.target.closest('[data-delete-device]')) {
        deleting = device;
        fillDetails(deleteModal, device);
        deleteModal.showModal();
    } else if (event.target.closest('[data-view-device]') || !event.target.closest('.col-actions')) {
        // "View" in the menu, or a click anywhere on the row
        fillDetails(viewModal, device);
        viewModal.showModal();
        showHistory(device.id);
    }
});

// Load the history when the popup opens, and refresh the details too
// (the status may have changed since the list loaded).
async function showHistory(id) {
    const ticket = ++views;
    historyPanel.loading();
    try {
        const data = await api.get('devices.php', { id });
        if (ticket !== views) return; // another device was opened meanwhile
        fillDetails(viewModal, data.device);
        historyPanel.show(data.history);
    } catch (error) {
        if (ticket === views) historyPanel.error(error.message);
    }
}

// Fill each [data-field="..."] in the popup with the device's details.
function fillDetails(modal, device) {
    modal.querySelectorAll('[data-field]').forEach((element) => {
        const field = element.dataset.field;
        if (field === 'edit_url') {
            element.href = link(routes.deviceForm, { id: device.id });
        } else if (field === 'status') {
            element.className = `badge badge-${device.status}`;
            element.textContent = DEVICE_STATUSES[device.status];
        } else if (field === 'last_checked') {
            element.textContent = device.auto_check ? device.last_checked : '—';
        } else {
            element.textContent = device[field] === '' || device[field] === null ? '—' : device[field];
        }
    });
}

deleteForm.addEventListener('submit', async (event) => {
    event.preventDefault();
    setBusy(deleteForm, true);
    try {
        const { message } = await api.delete('devices.php', { id: deleting.id });
        showToast(message);
    } catch (error) {
        showToast(error.message, 'error');
    } finally {
        setBusy(deleteForm, false);
        deleteModal.close();
    }
    loadDevices().catch((error) => showToast(error.message, 'error'));
});

// ---- Start ----

showQueryInControls();
const user = await startPage('devices', loadDevices);
if (user.is_admin) startNetworkScan();

useLiveStatus({
    deviceIds: () => [...devices.keys()],
    onUpdate(data) {
        cards.update(data.counts);
        for (const device of data.devices) {
            const row = devices.has(device.id) && rows.querySelector(`tr[data-device-id="${device.id}"]`);
            if (!row) continue;
            devices.set(device.id, device);
            row.querySelector('[data-status-badge]').outerHTML = String(statusBadge(device.status));
            render(row.querySelector('[data-last-checked]'), lastChecked(device));
        }
    },
});
