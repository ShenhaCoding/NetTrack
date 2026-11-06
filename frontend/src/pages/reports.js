// Reports: online devices over the last 7 days, devices per type, and the least reliable devices.

import { startPage } from '../components/layout.js';
import { lineChart } from '../components/line-chart.js';
import { api } from '../services/api.js';
import { html, render } from '../utils/html.js';
import { TYPE_DETAILS } from '../validation/device.js'; // bar names and colours
import { uptimeClass } from '../components/status-history.js';
import { routes, link } from '../routes/index.js';

async function load() {
    const data = await api.get('reports.php');
    render(document.querySelector('[data-chart]'), lineChart(data.weekly));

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

await startPage('reports', load);
