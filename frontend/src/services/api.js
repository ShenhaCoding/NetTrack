// Talks to the PHP files in backend/api/. Every answer is JSON.
//
//   const data = await api.get('devices.php', { q: 'router', page: 2 });
//   await api.post('devices.php', { name: 'Core Router' });
//
// A failed request throws an ApiError with the server's message and, for forms,
// a message per field (error.errors); error.data is the whole answer. Signed out (401) -> go to
// the login page.
//
// api.refresh() is for the 30-second refreshes: they only count as activity
// if the user clicked or typed since the last request.

import { routes, isCurrentPage } from '../routes/index.js';
import { setUser } from '../context/user.js';
import { flash } from '../components/toast.js';

const BASE = new URL('../../../backend/api/', import.meta.url);

export class ApiError extends Error {
    constructor(message, status, errors = {}, data = {}) {
        super(message);
        this.name = 'ApiError';
        this.status = status;
        this.errors = errors;
        this.data = data;
    }
}

// Did the user click, type or scroll since the last request?
let userActive = false;
for (const type of ['pointerdown', 'pointermove', 'keydown', 'wheel', 'touchstart']) {
    window.addEventListener(type, () => { userActive = true; }, { capture: true, passive: true });
}

// The full address of a backend file, e.g. for a download link: apiUrl('devices.php', { export: 'csv' })
export function apiUrl(path, query = {}) {
    const url = new URL(path, BASE);
    for (const [key, value] of Object.entries(query)) {
        if (value !== '' && value !== null && value !== undefined) url.searchParams.set(key, value);
    }
    return url.href;
}

async function request(method, path, { query = {}, body, background = false } = {}) {
    const url = apiUrl(path, query);

    const options = { method, headers: { Accept: 'application/json' }, credentials: 'same-origin' };
    if (background && !userActive) options.headers['X-NetTrack-Background'] = '1';
    userActive = false; // this request tells the server about it
    if (method !== 'GET') {
        // Changes must be sent as JSON (the backend's CSRF protection).
        options.headers['Content-Type'] = 'application/json';
        options.body = JSON.stringify(body ?? {});
    }

    let response;
    try {
        response = await fetch(url, options);
    } catch {
        throw new ApiError('Cannot reach the NetTrack server. Check that it is running and try again.', 0);
    }

    const data = await response.json().catch(() => ({}));

    if (response.status === 401 && !isCurrentPage(routes.login)) {
        setUser(null);
        if (data.error) flash(data.error, 'info'); // e.g. "You were signed out after 30 minutes..."
        window.location.replace(routes.login);
        return new Promise(() => {}); // the page is going away: stop without an error
    }
    if (!response.ok) {
        throw new ApiError(data.error || `The server answered with an error (${response.status}).`, response.status, data.errors || {}, data);
    }
    return data;
}

export const api = {
    get: (path, query) => request('GET', path, { query }),
    refresh: (path, query) => request('GET', path, { query, background: true }),
    post: (path, body, query) => request('POST', path, { body, query }),
    put: (path, body, query) => request('PUT', path, { body, query }),
    delete: (path, query) => request('DELETE', path, { query }),
};
