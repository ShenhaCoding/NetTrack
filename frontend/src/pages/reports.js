// Reports: online devices over the last 7 days, and how many devices of each type.

import { startPage } from '../components/layout.js';
import { lineChart } from '../components/line-chart.js';
import { api } from '../services/api.js';
import { html, render } from '../utils/html.js';
import { TYPE_DETAILS } from '../validation/device.js'; // the bar names and colours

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
}

document.querySelector('[data-print]').addEventListener('click', () => window.print());

await startPage('reports', load);
