// The "Device Status" donut chart on the dashboard, with its legend.
//
//   const chart = donut(document.querySelector('[data-donut-chart]'));
//   chart.update(counts);

import { html, render } from '../utils/html.js';
import { DEVICE_STATUSES } from '../validation/device.js';

function percent(part, total) {
    return total ? `${Math.round(part / total * 100)}%` : '0%';
}

// Online, then offline, then maintenance, going around the circle.
function gradient(counts) {
    if (!counts.total) return 'var(--border)';
    const online = counts.online / counts.total * 100;
    const offline = online + counts.offline / counts.total * 100;
    return `conic-gradient(var(--online) 0 ${online.toFixed(2)}%, var(--offline) 0 ${offline.toFixed(2)}%, var(--maintenance) 0 100%)`;
}

export function donut(container) {
    render(container, html`
        <div class="donut" data-donut>
            <div class="donut-hole">
                <strong data-stat="total">–</strong>
                <span>Devices</span>
            </div>
        </div>
        <ul class="legend">
            ${Object.entries(DEVICE_STATUSES).map(([key, label]) => html`
                <li>
                    <span class="dot dot-${key}"></span>
                    <span>${label}</span>
                    <strong data-stat="${key}">–</strong>
                    <span class="legend-pct" data-percent="${key}"></span>
                </li>
            `)}
        </ul>
    `);

    const ring = container.querySelector('[data-donut]');

    return {
        update(counts) {
            ring.style.background = gradient(counts);
            container.querySelectorAll('[data-stat]').forEach((value) => {
                value.textContent = counts[value.dataset.stat];
            });
            container.querySelectorAll('[data-percent]').forEach((value) => {
                value.textContent = percent(counts[value.dataset.percent], counts.total);
            });
        },
    };
}
