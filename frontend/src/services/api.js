// Talks to the PHP files in backend/api/. Every answer is JSON.
//
//   const data = await api.get('devices.php', { q: 'router', page: 2 });
//   await api.post('devices.php', { name: 'Core Router' });
//
// Failed requests throw an ApiError with the server's message and, for forms, a message
// per field (error.errors). When the session has ended (401) the browser goes to the login page.
//
// The 30-second refreshes use api.refresh(): they only count as activity when the user clicked
// or typed since the last request, so an open page alone doesn't keep someone signed in.

import { routes, isCurrentPage } from '../routes/index.js';
import { setUser } from '../context/user.js';
import { flash } from '../components/toast.js';

const BASE = new URL('../../../backend/api/', import.meta.url);

export class ApiError extends Error {
    constructor(message, status, errors = {}) {
        super(message);
        this.name = 'ApiError';
        this.status = status;
        this.errors = errors;
    }
}

// Has the user clicked, typed or scrolled since the last request?
let userActive = false;
for (const type of ['pointerdown', 'pointermove', 'keydown', 'wheel', 'touchstart']) {
    window.addEventListener(type, () => { userActive = true; }, { capture: true, passive: true });
}

async function request(method, path, { query = {}, body, background = false } = {}) {
    const url = new URL(path, BASE);
    for (const [key, value] of Object.entries(query)) {
        if (value !== '' && value !== null && value !== undefined) url.searchParams.set(key, value);
    }

    const options = { method, headers: { Accept: 'application/json' }, credentials: 'same-origin' };
    if (background && !userActive) options.headers['X-NetTrack-Background'] = '1';
    userActive = false; // this request tells the server about it
    if (method !== 'GET') {
        // The backend only accepts changes sent as JSON (that's its CSRF protection).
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
        return new Promise(() => {}); // the page is going away: stop here without showing an error
    }
    if (!response.ok) {
        throw new ApiError(data.error || `The server answered with an error (${response.status}).`, response.status, data.errors || {});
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
