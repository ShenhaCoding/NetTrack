// Import CSV popup on the Devices page (administrators only). Reads the file in the browser
// and sends its text to backend/api/devices.php?action=import. Loaded by devices.js.

import { html, render } from '../utils/html.js';
import { showFieldErrors, clearFieldErrors, setBusy } from '../components/form.js';
import { showToast } from '../components/toast.js';
import { api, apiUrl } from '../services/api.js';

const MAX_BYTES = 2_000_000;

// The template: the columns, and two example rows to copy
const TEMPLATE = [
    'name,type,ip_address,mac_address,location,manufacturer,notes,status',
    'Example Router,Router,192.168.50.1,00:1A:2B:3C:4D:5E,Server room,Cisco,,auto',
    'Example Printer,Printer,192.168.50.60,,Office,Canon,Ask IT before moving it,online',
].join('\r\n');

const modal = document.getElementById('import-modal');
const form = modal.querySelector('[data-import-form]');
const result = modal.querySelector('[data-import-result]');

// onImported: what to do after a good import (devices.js reloads the list)
export function startDeviceImport(onImported) {
    modal.querySelector('[data-import-template]').addEventListener('click', (event) => {
        event.currentTarget.href = `data:text/csv;charset=utf-8,${encodeURIComponent(TEMPLATE)}`;
        event.currentTarget.download = 'nettrack-devices-template.csv';
    });
    // Every device in the file format Import CSV reads, e.g. to copy them into another NetTrack
    modal.querySelector('[data-export-csv]').href = apiUrl('devices.php', { export: 'csv' });

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        clearFieldErrors(form);
        render(result, '');

        const file = form.file.files[0];
        if (!file) {
            showFieldErrors(form, { file: 'Choose a CSV file.' });
            return;
        }
        if (file.size > MAX_BYTES) {
            showFieldErrors(form, { file: 'The file is too big: 2 MB at most.' });
            return;
        }

        setBusy(form, true);
        try {
            const { message } = await api.post('devices.php', { csv: await file.text() }, { action: 'import' });
            modal.close();
            form.reset();
            showToast(message);
            onImported();
        } catch (error) {
            // e.g. "Nothing was imported..." and the rows to fix
            const rows = error.errors?.rows ?? [];
            render(result, html`
                <p class="import-message"><strong>${error.message}</strong></p>
                ${rows.length > 0 && html`<ul class="import-problems">${rows.map((row) => html`<li>${row}</li>`)}</ul>`}
            `);
        } finally {
            setBusy(form, false);
        }
    });
}
