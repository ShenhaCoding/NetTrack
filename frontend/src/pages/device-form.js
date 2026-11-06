// Add Device (device-form.html) and Edit Device (device-form.html?id=5).
// After saving, automatic devices are pinged at once and the Devices page shows the result.

import { startPage } from '../components/layout.js';
import { statCards } from '../components/stat-cards.js';
import { formValues, fillForm, showFieldErrors, clearFieldErrors, showAlert, setBusy } from '../components/form.js';
import { flash } from '../components/toast.js';
import { api } from '../services/api.js';
import { DEVICE_TYPES, STATUS_OPTIONS, validateDevice } from '../validation/device.js';
import { routes, goTo } from '../routes/index.js';

const form = document.querySelector('[data-device-form]');
const alertBox = form.querySelector('[data-alert]');
const subheading = document.querySelector('[data-subheading]');
const cards = statCards(document.querySelector('[data-stat-cards]'));
const id = Number(new URLSearchParams(window.location.search).get('id')) || null;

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
    if (device) {
        fillForm(form, { ...device, status: device.mode });
        subheading.textContent = `Update the details of ${device.name}.`;
    }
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

    setBusy(form, true);
    try {
        // The message says how the ping went, e.g. "Router saved. Ping check: Online."
        const { message } = id
            ? await api.put('devices.php', values, { id })
            : await api.post('devices.php', values);
        flash(message);
        goTo(routes.devices);
    } catch (error) {
        setBusy(form, false);
        if (id && error.status === 404) {
            deviceGone(error);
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
