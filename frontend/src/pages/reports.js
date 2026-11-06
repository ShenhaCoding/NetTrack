// Reports: devices per day (7, 30 or 90 days), devices per type, and the least reliable devices.
// The range is kept in the address bar (?days=30). Download CSV gives the numbers per day.

import { startPage } from '../components/layout.js';
import { lineChart, chartLegend } from '../components/line-chart.js';
import { showToast } from '../components/toast.js';
import { api, apiUrl } from '../services/api.js';
import { html, render } from '../utils/html.js';
import { TYPE_DETAILS } from '../validation/device.js'; // bar names and colours
import { uptimeClass } from '../components/status-history.js';
import { routes, link } from '../routes/index.js';

const RANGES = [7, 30, 90]; // the same as REPORT_RANGES in backend/src/monitor.php
const range = document.querySelector('[data-range]');

function daysFromAddress() {
    const days = Number(new URLSearchParams(window.location.search).get('days'));
    return RANGES.includes(days) ? days : 7;
}

let days = daysFromAddress();

async function load() {
    const data = await api.get('reports.php', { days });
    range.value = String(data.days);
    document.querySelector('[data-report-csv]').href = apiUrl('reports.php', { days: data.days, export: 'csv' });
    document.querySelector('[data-range-text]').textContent =
        `Online, offline and maintenance devices per day, last ${data.days} days`;
    document.querySelector('[data-reliability-text]').textContent =
        `Devices that went offline in the last ${data.days} days, lowest uptime first`;

    render(document.querySelector('[data-legend]'), chartLegend());
    render(document.querySelector('[data-chart]'), lineChart(data.history));

    document.querySelector('[data-total]').textContent = `${data.total} devices in total`;
    const largest = Math.max(...data.types.map((row) => row.count)) || 1;
    render(document.querySelector('[data-bars]'), data.types.map(({ type, count }) => html`
        <div class="bar-row">
            <span class="bar-label">${TYPE_DETAILS[type]?.plural ?? type}</span>
            <span class="bar-track">
                <span class="bar-fill" style="width: ${Math.round(count / largest * 1000) / 10}%; background: ${TYPE_DETAILS[type]?.color ?? 'var(--border)'}"></span>
            </span>
            <strong class="bar-count">${count}</strong>
        </div>
    `));

    render(document.querySelector('[data-reliability]'), reliabilityTable(data.least_reliable));
}

// Devices that went offline this week: how often, for how long, and their uptime
function reliabilityTable(devices) {
    if (!devices.length) return html`<p class="muted">No device went offline in the last 7 days.</p>`;
    return html`
        <div class="table-wrap">
            <table class="table">
                <thead>
                <tr><th>Device</th><th>Outages</th><th>Time offline</th><th>Uptime</th></tr>
                </thead>
                <tbody>
                ${devices.map((device) => html`
                    <tr>
                        <td>
                            <a class="table-link" href="${link(routes.devices, { q: device.name })}"><strong>${device.name}</strong></a>
                            <span class="muted">${device.type}</span>
                        </td>
                        <td>${device.outages}</td>
                        <td>${device.downtime}</td>
                        <td><strong class="${uptimeClass(device.uptime)}">${device.uptime === null ? '—' : `${device.uptime}%`}</strong></td>
                    </tr>
                `)}
                </tbody>
            </table>
        </div>
    `;
}

document.querySelector('[data-print]').addEventListener('click', () => window.print());

range.addEventListener('change', () => {
    days = Number(range.value);
    window.history.pushState(null, '', link(routes.reports, { days: days === 7 ? '' : days }));
    load().catch((error) => showToast(error.message, 'error'));
});

window.addEventListener('popstate', () => {
    days = daysFromAddress();
    load().catch((error) => showToast(error.message, 'error'));
});

await startPage('reports', load);
