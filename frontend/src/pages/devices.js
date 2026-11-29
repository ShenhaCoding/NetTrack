// Devices page: live search, filters, sorting, pages, Delete selected, and the View / Delete popups.
// The search is kept in the address bar (?q=&status=&type=&page=&sort=&dir=&per_page=), so links
// to a filtered list work and Back goes to the previous list.

import { startPage } from '../components/layout.js';
import { statCards } from '../components/stat-cards.js';
import { pagination } from '../components/pagination.js';
import { statusHistory, uptimeClass } from '../components/status-history.js';
import { startNetworkScan } from './devices-scan.js';
import { startDeviceImport } from './devices-import.js';
import { closeMenu } from '../components/menu.js';
import { setBusy } from '../components/form.js';
import { showToast } from '../components/toast.js';
import { icon } from '../components/icons.js';
import { useLiveStatus } from '../hooks/live-status.js';
import { api, apiUrl } from '../services/api.js';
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
const sortHeaders = document.querySelector('[data-sort-headers]');
const selectAll = document.querySelector('[data-select-all]');
const bulkBar = document.querySelector('[data-bulk-bar]');
const bulkModal = document.getElementById('bulk-delete-modal');
const bulkForm = bulkModal.querySelector('[data-bulk-delete-form]');
const exportLink = document.querySelector('[data-export]');
const cards = statCards(document.querySelector('[data-stat-cards]'));
// Not called "history": that name is taken by the browser (pushState)
const historyPanel = statusHistory(viewModal.querySelector('[data-status-history]'));

filters.status.append(...Object.entries(DEVICE_STATUSES).map(([value, label]) => new Option(label, value)));
filters.type.append(...DEVICE_TYPES.map((type) => new Option(type, type)));

const DEFAULTS = { sort: 'name', dir: 'asc', per_page: 10 };
// The same choices as DEVICE_SORTS and PER_PAGE_CHOICES in backend/src/devices.php
const SORTS = ['name', 'type', 'ip', 'location', 'status', 'checked'];
const PER_PAGE = [10, 25, 50, 100];

let query = readQuery();
let devices = new Map(); // id -> device on this page
let loads = 0;
let views = 0;
let deleting = null;
let selected = new Set(); // ids of the ticked devices (Delete selected)

function readQuery() {
    const params = new URLSearchParams(window.location.search);
    const sort = params.get('sort');
    const perPage = Number(params.get('per_page'));
    return {
        q: params.get('q') ?? '',
        status: params.get('status') ?? '',
        type: params.get('type') ?? '',
        page: Number(params.get('page')) || 1,
        sort: SORTS.includes(sort) ? sort : DEFAULTS.sort,
        dir: params.get('dir') === 'desc' ? 'desc' : 'asc',
        per_page: PER_PAGE.includes(perPage) ? perPage : DEFAULTS.per_page,
    };
}

const isFiltered = () => query.q !== '' || query.status !== '' || query.type !== '';

// The address bar leaves out the defaults, so a plain list is just devices.html
const pageLink = (page) => link(routes.devices, {
    ...query,
    page: page > 1 ? page : '',
    sort: query.sort === DEFAULTS.sort ? '' : query.sort,
    dir: query.dir === DEFAULTS.dir ? '' : query.dir,
    per_page: query.per_page === DEFAULTS.per_page ? '' : query.per_page,
});

function showQueryInControls() {
    searchForm.q.value = query.q;
    filters.status.value = query.status;
    filters.type.value = query.type;
    filters.per_page.value = String(query.per_page);
    showSort();
}

// The sorted column's header shows an arrow (style.css reads aria-sort)
function showSort() {
    sortHeaders.querySelectorAll('[data-sort]').forEach((button) => {
        const header = button.closest('th');
        if (button.dataset.sort === query.sort) {
            header.setAttribute('aria-sort', query.dir === 'desc' ? 'descending' : 'ascending');
        } else {
            header.removeAttribute('aria-sort');
        }
    });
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
    selected.clear(); // a new list starts with nothing ticked
    // Export Excel: every device that matches the search and filters, in this order
    exportLink.href = apiUrl('devices.php', { export: 'xlsx', q: query.q, status: query.status, type: query.type, sort: query.sort, dir: query.dir });
    cards.update(data.counts);
    showList(data);
    showSelection();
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
            <td class="col-select" data-admin-only><input type="checkbox" data-select aria-label="Select ${device.name}"></td>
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
    const { name, value } = event.target;
    changeQuery({ [name]: name === 'per_page' ? Number(value) : value, page: 1 });
});

// Click a header to sort by it; click the same one again to reverse
sortHeaders.addEventListener('click', (event) => {
    const button = event.target.closest('[data-sort]');
    if (!button) return;
    const sort = button.dataset.sort;
    const dir = sort === query.sort && query.dir === 'asc' ? 'desc' : 'asc';
    changeQuery({ sort, dir, page: 1 });
    showSort();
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

// ---- Delete selected (administrators only) ----

// The bar with "3 selected", and the "select all" box: ticked, empty or half (some ticked)
function showSelection() {
    bulkBar.hidden = selected.size === 0;
    bulkBar.querySelector('[data-bulk-count]').textContent = selected.size;
    selectAll.checked = selected.size > 0 && selected.size === devices.size;
    selectAll.indeterminate = selected.size > 0 && selected.size < devices.size;
}

rows.addEventListener('change', (event) => {
    const box = event.target.closest('[data-select]');
    if (!box) return;
    const id = Number(box.closest('tr').dataset.deviceId);
    if (box.checked) selected.add(id);
    else selected.delete(id);
    showSelection();
});

selectAll.addEventListener('change', () => {
    rows.querySelectorAll('[data-select]').forEach((box) => {
        box.checked = selectAll.checked;
        const id = Number(box.closest('tr').dataset.deviceId);
        if (selectAll.checked) selected.add(id);
        else selected.delete(id);
    });
    showSelection();
});

bulkBar.querySelector('[data-bulk-clear]').addEventListener('click', () => {
    selected.clear();
    rows.querySelectorAll('[data-select]').forEach((box) => { box.checked = false; });
    showSelection();
});

// Ask first, with the names of the devices (at most 10, then "and 5 more")
bulkBar.querySelector('[data-bulk-delete]').addEventListener('click', () => {
    const names = [...selected].map((id) => devices.get(id)?.name).filter(Boolean);
    bulkModal.querySelector('[data-bulk-delete-text]').textContent =
        `Delete ${names.length === 1 ? 'this device' : `these ${names.length} devices`}? This can't be undone.`;
    render(bulkModal.querySelector('[data-bulk-delete-list]'), html`
        ${names.slice(0, 10).map((name) => html`<li>${name}</li>`)}
        ${names.length > 10 && html`<li class="muted">and ${names.length - 10} more</li>`}
    `);
    bulkModal.showModal();
});

bulkForm.addEventListener('submit', async (event) => {
    event.preventDefault();
    setBusy(bulkForm, true);
    try {
        const { message } = await api.delete('devices.php', { ids: [...selected].join(',') });
        showToast(message);
    } catch (error) {
        showToast(error.message, 'error');
    } finally {
        setBusy(bulkForm, false);
        bulkModal.close();
    }
    loadDevices().catch((error) => showToast(error.message, 'error'));
});

// ---- View and Delete popups ----

rows.addEventListener('click', (event) => {
    const row = event.target.closest('tr[data-device-id]');
    const device = row && devices.get(Number(row.dataset.deviceId));
    if (!device || event.target.closest('.col-select')) return; // ticking a box doesn't open View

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
if (user.is_admin) {
    startNetworkScan();
    startDeviceImport(() => loadDevices().catch((error) => showToast(error.message, 'error')));
}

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
