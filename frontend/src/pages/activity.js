// Activity page: every change, with live search, filters and pages.
// The search is kept in the address bar (?q=&action=&by=&days=&page=), so Back works.
// "When" shows the last 24 hours unless another time is chosen (days is then in the address bar).

import { startPage } from '../components/layout.js';
import { pagination } from '../components/pagination.js';
import { showToast } from '../components/toast.js';
import { api } from '../services/api.js';
import { html, render } from '../utils/html.js';
import { routes, link } from '../routes/index.js';

const SEARCH_DELAY_MS = 400;
const DEFAULT_DAYS = '1'; // same as ACTIVITY_DEFAULT_DAYS in backend/src/activity.php

const searchForm = document.querySelector('[data-search-form]');
const filters = document.querySelector('[data-filters]');
const rows = document.querySelector('[data-rows]');
const results = document.querySelector('[data-results]');
const pager = document.querySelector('[data-pagination]');
const count = document.querySelector('[data-count]');
const clearLink = filters.querySelector('[data-clear-filters]');
const empty = document.querySelector('[data-empty]');

let query = readQuery();
let loads = 0;

function readQuery() {
    const params = new URLSearchParams(window.location.search);
    return {
        q: params.get('q') ?? '',
        action: params.get('action') ?? '',
        by: params.get('by') ?? '',
        days: params.get('days') ?? '', // '' = the last 24 hours
        page: Number(params.get('page')) || 1,
    };
}

const isFiltered = () => query.q !== '' || query.action !== '' || query.by !== '' || query.days !== '';
const pageLink = (page) => link(routes.activity, { ...query, page: page > 1 ? page : '' });

function showQueryInControls() {
    searchForm.q.value = query.q;
    filters.action.value = query.action;
    filters.by.value = query.by;
    filters.days.value = query.days || DEFAULT_DAYS;
}

async function loadActivity() {
    const ticket = ++loads;
    const data = await api.get('activity.php', query);
    if (ticket !== loads) return; // a newer search started; its answer wins

    if (data.page !== query.page) {
        query.page = data.page;
        window.history.replaceState(null, '', pageLink(query.page));
    }
    render(rows, data.items.map(activityRow));
    render(pager, pagination(data, pageLink));

    results.hidden = data.items.length === 0;
    pager.hidden = data.pages <= 1;
    empty.hidden = data.items.length > 0;
    clearLink.hidden = !isFiltered();
    count.textContent = data.total ? `Showing ${data.from}–${data.to} of ${data.total}` : '';
}

// The date and time, with "2 hrs ago" when you point at it
function activityRow(item) {
    return html`
        <tr>
            <td><span class="activity-what"><span class="dot dot-${item.action}"></span>${item.message}</span></td>
            <td>${item.by}</td>
            <td class="muted" title="${item.time}">${item.when}</td>
        </tr>
    `;
}

// Change the search, filters or page, update the address bar and load the list.
function changeQuery(changes, { replace = false } = {}) {
    query = { ...query, ...changes };
    window.history[replace ? 'replaceState' : 'pushState'](null, '', pageLink(query.page));
    loadActivity().catch((error) => showToast(error.message, 'error'));
}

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
    // The default time isn't put in the address bar
    changeQuery({ [name]: name === 'days' && value === DEFAULT_DAYS ? '' : value, page: 1 });
});
filters.addEventListener('submit', (event) => event.preventDefault());

clearLink.addEventListener('click', (event) => {
    event.preventDefault();
    clearTimeout(searchTimer);
    changeQuery({ q: '', action: '', by: '', days: '', page: 1 });
    showQueryInControls();
});

pager.addEventListener('click', (event) => {
    const target = event.target.closest('[data-page]');
    if (!target) return;
    event.preventDefault();
    changeQuery({ page: Number(target.dataset.page) });
});

window.addEventListener('popstate', () => {
    query = readQuery();
    showQueryInControls();
    loadActivity().catch((error) => showToast(error.message, 'error'));
});

showQueryInControls();
await startPage('activity', loadActivity);
