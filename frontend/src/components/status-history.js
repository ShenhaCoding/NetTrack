// Status history in the View popup: time in the current status, 7-day uptime
// with a timeline, and the latest changes.
//
//   const historyPanel = statusHistory(document.querySelector('[data-status-history]'));
//   historyPanel.loading();
//   historyPanel.show(data.history);         // from GET devices.php?id=5
//   historyPanel.error('That device no longer exists.');
//
// (Don't call it "history": that name is taken by the browser.)

import { html, render } from '../utils/html.js';
import { DEVICE_STATUSES } from '../validation/device.js';

export function statusHistory(element) {
    const message = (text) => render(element, html`<p class="muted">${text}</p>`);

    return {
        loading: () => message('Loading history…'),
        error: message,
        show(history) {
            render(element, history.changes.length ? historyView(history) : html`<p class="muted">No history saved yet.</p>`);
        },
    };
}

function historyView(history) {
    const current = history.changes[0];
    const uptimeLabel = history.uptime_from ? `Uptime since ${history.uptime_from}` : `Uptime, last ${history.days} days`;

    return html`
        <p class="history-now">
            ${badge(current.status)}
            <span>for <strong>${history.for}</strong></span>
            <span class="muted">since ${history.since}</span>
        </p>

        <div class="uptime-head">
            <span>${uptimeLabel}</span>
            <strong class="uptime-value ${uptimeClass(history.uptime)}">${history.uptime === null ? '—' : `${history.uptime}%`}</strong>
        </div>
        <div class="timeline" role="img" aria-label="${timelineSummary(history)}">
            ${history.timeline.map((part) => html`
                <span class="timeline-part timeline-${part.status}" style="width: ${part.percent}%" title="${part.label}"></span>
            `)}
        </div>
        <div class="timeline-scale"><span>${history.days} days ago</span><span>Now</span></div>
        ${history.maintenance && html`<p class="field-hint">Time in maintenance isn't counted in the uptime.</p>`}

        <h4 class="history-subtitle">Latest changes</h4>
        <ol class="changes">
            ${history.changes.map((change) => html`
                <li>
                    ${badge(change.status)}
                    <span>${change.when}</span>
                    <span class="muted">${change.current ? `${change.lasted} so far` : change.lasted}</span>
                </li>
            `)}
        </ol>
    `;
}

const badge = (status) => html`<span class="badge badge-${status}">${DEVICE_STATUSES[status]}</span>`;

// Green from 99%, yellow from 95%, red below (also used by the Devices list and Reports)
export function uptimeClass(uptime) {
    if (uptime === null) return '';
    return uptime >= 99 ? 'uptime-good' : uptime >= 95 ? 'uptime-fair' : 'uptime-poor';
}

// Text for screen readers: what the colored bar shows
function timelineSummary(history) {
    return history.timeline.map((part) => part.label).join('; ');
}
