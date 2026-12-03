// Add Device (device-form.html) and Edit Device (device-form.html?id=5).
// After saving, automatic devices are pinged at once and the Devices page shows the result.
// Saved by someone else while this form was open? Then the server refuses (409) and the form shows
// who changed what, with "Use their version" and "Save mine anyway".

import { startPage } from '../components/layout.js';
import { statCards } from '../components/stat-cards.js';
import { formValues, fillForm, showFieldErrors, clearFieldErrors, showAlert, setBusy } from '../components/form.js';
import { flash } from '../components/toast.js';
import { api } from '../services/api.js';
import { html, render } from '../utils/html.js';
import { icon } from '../components/icons.js';
import { DEVICE_TYPES, STATUS_OPTIONS, validateDevice } from '../validation/device.js';
import { routes, goTo } from '../routes/index.js';

const form = document.querySelector('[data-device-form]');
const alertBox = form.querySelector('[data-alert]');
const subheading = document.querySelector('[data-subheading]');
const cards = statCards(document.querySelector('[data-stat-cards]'));
const id = Number(new URLSearchParams(window.location.search).get('id')) || null;

// The device as this form opened it: its version goes back with Save, to notice someone else's change
let opened = null;

// What the "they changed" list compares (mode = the Status field: Automatic, Online, ...)
const FIELD_LABELS = {
    name: 'Name', type: 'Type', ip_address: 'IP address', mac_address: 'MAC address',
    location: 'Location', mode: 'Status', manufacturer: 'Manufacturer', notes: 'Notes',
};

form.type.append(...DEVICE_TYPES.map((type) => new Option(type, type)));
form.status.append(...Object.entries(STATUS_OPTIONS).map(([value, label]) => new Option(label, value)));
form.status.value = 'auto';

// "Add" from Scan network opens device-form.html?ip=192.168.1.25
const scannedIp = new URLSearchParams(window.location.search).get('ip');
if (!id && scannedIp) form.ip_address.value = scannedIp;

if (id) {
    document.title = 'Edit Device · NetTrack';
    document.querySelectorAll('[data-heading]').forEach((heading) => { heading.textContent = 'Edit Device'; });
    subheading.textContent = 'Update the details of this device.';
} else {
    document.title = 'Add Device · NetTrack';
}

// Device deleted (maybe in another tab): go back to the list and say so.
function deviceGone(error) {
    if (error.status !== 404) throw error;
    flash(error.message, 'error');
    goTo(routes.devices);
    return new Promise(() => {}); // the page is going away
}

async function load() {
    const [status, device] = await Promise.all([
        api.get('status.php'),
        id ? api.get('devices.php', { id }).then((data) => data.device, deviceGone) : null,
    ]);
    cards.update(status.counts);
    if (device) showDevice(device);
}

function showDevice(device) {
    opened = device;
    fillForm(form, { ...device, status: device.mode });
    subheading.textContent = `Update the details of ${device.name}.`;
}

// "Name: Office Router → Main Router" (long notes just say "Notes")
function changeLabel(field, before, after) {
    const shown = (value) => (field === 'mode' ? STATUS_OPTIONS[value] : value) || '(empty)';
    if (field === 'notes') return FIELD_LABELS.notes;
    return `${FIELD_LABELS[field]}: ${shown(before[field])} → ${shown(after[field])}`;
}

function markChanged(fields) {
    form.querySelectorAll('.field.is-changed').forEach((field) => field.classList.remove('is-changed'));
    for (const name of fields) {
        form.elements.namedItem(name === 'mode' ? 'status' : name)?.closest('.field')?.classList.add('is-changed');
    }
}

// The device was saved by someone else after this form opened (409): show who and what, then let
// the user keep their version or save over it.
function showConflict(message, theirs) {
    const changed = Object.keys(FIELD_LABELS).filter((field) => (opened[field] ?? '') !== (theirs[field] ?? ''));
    markChanged(changed);

    alertBox.hidden = false;
    alertBox.className = 'alert alert-warning alert-conflict';
    alertBox.setAttribute('role', 'alert');
    render(alertBox, html`
        ${icon('alert')}
        <div>
            <p><strong>${message}</strong> Nothing of yours is saved yet.</p>
            ${changed.length
                ? html`<p>What changed (marked below):</p><ul>${changed.map((field) => html`<li>${changeLabel(field, opened, theirs)}</li>`)}</ul>`
                : html`<p>The details look the same as when you opened it.</p>`}
            <div class="alert-actions">
                <button class="btn btn-secondary" type="button" data-use-theirs>Use their version</button>
                <button class="btn btn-primary" type="button" data-save-mine>Save mine anyway</button>
            </div>
        </div>`);

    alertBox.querySelector('[data-use-theirs]').addEventListener('click', () => {
        showDevice(theirs);
        showAlert(alertBox, 'The form now shows the saved version. Make your changes again if you still need them.', 'info');
    });
    alertBox.querySelector('[data-save-mine]').addEventListener('click', () => {
        opened = theirs; // save over their version (what's in the form now wins)
        form.requestSubmit();
    });
    alertBox.scrollIntoView({ behavior: 'smooth', block: 'center' });
}

form.addEventListener('submit', async (event) => {
    event.preventDefault();
    const values = formValues(form);

    const errors = validateDevice(values);
    if (Object.keys(errors).length) {
        showAlert(alertBox, 'Please fix the highlighted fields.');
        showFieldErrors(form, errors);
        return;
    }
    showAlert(alertBox, '');
    clearFieldErrors(form);
    markChanged([]);

    setBusy(form, true);
    try {
        // The message says how the ping went, e.g. "Router saved. Ping check: Online."
        const { message } = id
            ? await api.put('devices.php', { ...values, version: opened?.version }, { id })
            : await api.post('devices.php', values);
        flash(message);
        goTo(routes.devices);
    } catch (error) {
        setBusy(form, false);
        if (id && error.status === 404) {
            deviceGone(error);
            return;
        }
        if (id && error.status === 409 && error.data.device) {
            showConflict(error.message, error.data.device);
            return;
        }
        showAlert(alertBox, error.message);
        showFieldErrors(form, error.errors);
    }
});

const user = await startPage('devices', load);
if (!user.is_admin) {
    // Viewers can only look (the server refuses their changes too)
    flash('Only administrators can add or edit devices.', 'error');
    goTo(routes.devices);
}
