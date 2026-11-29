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
    document.querySelector('[data-report-excel]').href = apiUrl('reports.php', { days: data.days, export: 'xlsx' });
    document.querySelector('[data-range-text]').textContent =
        `Online, offline and maintenance devices per day, last ${data.days} days`;
    document.querySelector('[data-reliability-text]').textContent =
        `Devices that went offline in the last ${data.days} days, lowest uptime first`;

    render(document.querySelector('[data-legend]'), chartLegend());
    const chart = document.querySelector('[data-chart]');
    render(chart, lineChart(data.history));
    chart.scrollLeft = chart.scrollWidth; // on a phone the chart scrolls: start at today, the newest day

    document.querySelector('[data-total]').textContent = `${data.total} device${data.total === 1 ? '' : 's'} in total`;
    render(document.querySelector('[data-bars]'), typeBars(data.types, data.total));

    render(document.querySelector('[data-reliability]'), reliabilityTable(data.least_reliable, data.days));
}

// Devices by type: one bar per type you have, most first. A bar's length is its share of all
// devices (3 of 4 = 75%), so a full bar means every device is that type. Types with no devices
// are listed underneath. Click a type to see those devices.
function typeBars(types, total) {
    if (!total) return html`<p class="muted">No devices yet. Add them on the Devices page.</p>`;
    const used = types.filter((row) => row.count > 0).sort((a, b) => b.count - a.count);
    const unused = types.filter((row) => row.count === 0).map((row) => TYPE_DETAILS[row.type]?.plural ?? row.type);
    return html`
        ${used.map(({ type, count }) => {
            const share = count / total * 100;
            return html`
                <div class="bar-row">
                    <a class="bar-label" href="${link(routes.devices, { type })}">${TYPE_DETAILS[type]?.plural ?? type}</a>
                    <span class="bar-track" title="${count} of ${total} devices">
                        <span class="bar-fill" style="width: ${Math.round(share * 10) / 10}%; background: ${TYPE_DETAILS[type]?.color ?? 'var(--border)'}"></span>
                    </span>
                    <span class="bar-count"><strong>${count}</strong><span class="bar-share">${Math.round(share)}%</span></span>
                </div>
            `;
        })}
        ${unused.length > 0 && html`<p class="bar-none">None yet: ${unused.join(', ')}</p>`}
    `;
}

// Devices that went offline in the chosen days: how often, for how long, and their uptime
function reliabilityTable(devices, days) {
    if (!devices.length) return html`<p class="muted">No device went offline in the last ${days} days.</p>`;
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
