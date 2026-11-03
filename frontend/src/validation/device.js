// Device lists and the Add/Edit form checks. They match backend/src/devices.php, so most mistakes
// show up before anything is sent. The server checks everything again (and also that the IP is free).

// The device types, with their name on Reports and their bar colour. The backend reads the same
// file (device_types() in backend/src/devices.php), so a new type only needs adding there.
import TYPES from './device-types.json' with { type: 'json' };

export const DEVICE_TYPES = TYPES.map((type) => type.name);
export const TYPE_DETAILS = Object.fromEntries(TYPES.map((type) => [type.name, type])); // 'Router' -> { plural, color }

export const DEVICE_STATUSES = {
    online: 'Online',
    offline: 'Offline',
    maintenance: 'Maintenance',
};

// Choices for the Status field on the Add/Edit form.
export const STATUS_OPTIONS = {
    auto: 'Automatic (ping)',
    ...DEVICE_STATUSES,
};

const IPV4 = /^((25[0-5]|2[0-4]\d|1\d\d|[1-9]?\d)\.){3}(25[0-5]|2[0-4]\d|1\d\d|[1-9]?\d)$/;
const MAC = /^([0-9A-F]{2}[:-]){5}[0-9A-F]{2}$|^[0-9A-F]{4}\.[0-9A-F]{4}\.[0-9A-F]{4}$/i;

export function isIpAddress(value) {
    if (IPV4.test(value)) return true;
    if (!value.includes(':')) return false;
    try {
        new URL(`http://[${value}]/`); // the browser knows how to read IPv6 addresses
        return true;
    } catch {
        return false;
    }
}

// values: what the form holds. Returns { field: 'message' }; empty when everything is fine.
export function validateDevice(values) {
    const name = (values.name ?? '').trim();
    const ip = (values.ip_address ?? '').trim();
    const mac = (values.mac_address ?? '').trim();
    const location = (values.location ?? '').trim();
    const errors = {};

    if (name === '') errors.name = 'Enter a device name.';
    else if (name.length > 100) errors.name = 'Keep the name under 100 characters.';

    if (!DEVICE_TYPES.includes(values.type)) errors.type = 'Choose a device type.';

    if (ip === '') errors.ip_address = 'Enter an IP address.';
    else if (!isIpAddress(ip)) errors.ip_address = 'Enter a valid IP address, like 192.168.1.10.';

    if (mac !== '' && !MAC.test(mac)) errors.mac_address = 'Enter a valid MAC address, like 00:1A:2B:3C:4D:5E.';

    if (location === '') errors.location = 'Enter where the device is.';
    else if (location.length > 100) errors.location = 'Keep the location under 100 characters.';

    if ((values.manufacturer ?? '').trim().length > 80) errors.manufacturer = 'Keep the manufacturer under 80 characters.';
    if ((values.notes ?? '').trim().length > 1000) errors.notes = 'Keep notes under 1000 characters.';

    if (!Object.hasOwn(STATUS_OPTIONS, values.status ?? '')) errors.status = 'Choose a status.';

    return errors;
}
