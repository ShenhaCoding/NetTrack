// The four summary cards (Total / Online / Offline / Maintenance).
// Each card links to the device list filtered by that status.
//
//   const cards = statCards(document.querySelector('[data-stat-cards]'));
//   cards.update({ total: 96, online: 80, offline: 10, maintenance: 6 });

import { html, render } from '../utils/html.js';
import { routes, link } from '../routes/index.js';

const CARDS = [
    ['total', 'Total Devices', ''],
    ['online', 'Online', 'online'],
    ['offline', 'Offline', 'offline'],
    ['maintenance', 'Maintenance', 'maintenance'],
];

export function statCards(container) {
    render(container, CARDS.map(([key, label, status]) => html`
        <a class="stat stat-${key}" href="${link(routes.devices, { status })}">
            <span class="stat-label">${label}</span>
            <span class="stat-value" data-stat="${key}">–</span>
            <span class="stat-bar"></span>
        </a>
    `));

    return {
        update(counts) {
            container.querySelectorAll('[data-stat]').forEach((value) => {
                value.textContent = counts[value.dataset.stat];
            });
        },
    };
}
