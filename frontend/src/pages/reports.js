// Reports: online devices over the last 7 days, and how many devices of each type.

import { startPage } from '../components/layout.js';
import { lineChart } from '../components/line-chart.js';
import { api } from '../services/api.js';
import { html, render } from '../utils/html.js';

const TYPE_LABELS = {
    'Router': 'Routers',
    'Switch': 'Switches',
    'Access Point': 'Access Points',
    'Server': 'Servers',
    'PC': 'PCs',
    'Laptop': 'Laptops',
    'Phone': 'Phones',
    'Printer': 'Printers',
    'Other': 'Other',
};

// Bar colors
const TYPE_COLORS = {
    'Router': '#2c4a6e',
    'Switch': '#98d89a',
    'Access Point': '#dcd597',
    'Server': '#9cc3da',
    'PC': '#d99a9a',
    'Laptop': '#e3b98f',
    'Phone': '#b9a6d9',
    'Printer': '#a9c4d3',
    'Other': '#c3c8cd',
};

async function load() {
    const data = await api.get('reports.php');
    render(document.querySelector('[data-chart]'), lineChart(data.weekly));

    document.querySelector('[data-total]').textContent = `${data.total} devices in total`;
    const largest = Math.max(...data.types.map((row) => row.count)) || 1;
    render(document.querySelector('[data-bars]'), data.types.map(({ type, count }) => html`
        <div class="bar-row">
            <span class="bar-label">${TYPE_LABELS[type] ?? type}</span>
            <span class="bar-track">
                <span class="bar-fill" style="width: ${Math.round(count / largest * 1000) / 10}%; background: ${TYPE_COLORS[type] ?? 'var(--border)'}"></span>
            </span>
            <strong class="bar-count">${count}</strong>
        </div>
    `));
}

document.querySelector('[data-print]').addEventListener('click', () => window.print());

await startPage('reports', load);
