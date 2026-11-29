// Scan network popup on the Devices page (administrators only). Finds the devices that answer
// on a network and links new ones to Add Device. Loaded by devices.js.

import { html, render } from '../utils/html.js';
import { icon } from '../components/icons.js';
import { formValues, showFieldErrors, clearFieldErrors, setBusy } from '../components/form.js';
import { api } from '../services/api.js';
import { routes, link } from '../routes/index.js';

const modal = document.getElementById('scan-modal');
const form = modal.querySelector('[data-scan-form]');
const results = modal.querySelector('[data-scan-results]');

export function startNetworkScan() {
    // Suggest a network the first time the popup opens (modal.js opens it)
    document.querySelector('[data-start-scan]').addEventListener('click', async () => {
        if (form.network.value) return;
        try {
            form.network.value = (await api.get('scan.php')).network;
        } catch {
            // no suggestion: type one in
        }
    });

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        const { network } = formValues(form);
        clearFieldErrors(form);
        setBusy(form, true);

        // The scan takes about 30 seconds: count the seconds so it doesn't look stuck
        const started = Date.now();
        const showWaiting = () => render(results, html`
            <p class="muted">Checking every address on ${network}… ${Math.floor((Date.now() - started) / 1000)} s</p>
        `);
        showWaiting();
        const timer = setInterval(showWaiting, 1000);

        try {
            const scan = await api.post('scan.php', { network }).finally(() => clearInterval(timer));
            render(results, scanResults(scan));
        } catch (error) {
            render(results, Object.keys(error.errors ?? {}).length ? '' : html`<p class="muted">${error.message}</p>`);
            showFieldErrors(form, error.errors);
        } finally {
            setBusy(form, false);
        }
    });
}

// How fast it answered: "12 ms", "3.4 ms" or "<1 ms" (the same as the Devices list)
function msLabel(ms) {
    if (ms < 1) return '<1 ms';
    return ms < 10 ? `${Math.round(ms * 10) / 10} ms` : `${Math.round(ms)} ms`;
}

function scanResults({ found, checked, seconds }) {
    const summary = html`
        <p class="scan-summary">
            <strong>${found.length} device${found.length === 1 ? '' : 's'} found</strong>
            <span class="muted">· ${checked} addresses checked in ${seconds < 1 ? 'under a second' : `${seconds} s`}</span>
        </p>
    `;
    if (!found.length) {
        return html`${summary}<p class="muted">Nothing answered. Check the network, and that NetTrack can reach it.</p>`;
    }
    return html`
        ${summary}
        <div class="table-wrap">
            <table class="table">
                <thead>
                <tr><th>IP address</th><th>Answered</th><th>In NetTrack</th><th class="col-actions"></th></tr>
                </thead>
                <tbody>
                ${found.map((result) => html`
                    <tr>
                        <td class="mono">${result.ip}</td>
                        <td>${result.by === 'ping' ? 'Ping' : 'A port (ping blocked)'} <span class="muted">· ${msLabel(result.ms)}</span></td>
                        <td>${result.device
                            ? html`<a class="table-link" href="${link(routes.devices, { q: result.device.name })}"><strong>${result.device.name}</strong></a>`
                            : html`<span class="muted">Not yet</span>`}</td>
                        <td class="col-actions">${!result.device && html`
                            <a class="btn btn-secondary btn-small" href="${link(routes.deviceForm, { ip: result.ip })}">${icon('plus')}Add</a>
                        `}</td>
                    </tr>
                `)}
                </tbody>
            </table>
        </div>
    `;
}
