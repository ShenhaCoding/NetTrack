// Every page of NetTrack. The links are worked out from where this file is, so they work
// whether NetTrack runs at http://localhost:8080/ (Docker) or http://localhost/NetTrack/ (XAMPP).

const page = (file) => new URL(`../../public/${file}`, import.meta.url).pathname;

export const routes = {
    login: page('login.html'),
    dashboard: page('dashboard.html'),
    devices: page('devices.html'),
    deviceForm: page('device-form.html'),
    reports: page('reports.html'),
    settings: page('settings.html'),
};

// A link with a query string, skipping empty values: link(routes.devices, { status: 'online' }).
export function link(route, query = {}) {
    const params = new URLSearchParams();
    for (const [key, value] of Object.entries(query)) {
        if (value !== '' && value !== null && value !== undefined) params.set(key, value);
    }
    const search = params.toString();
    return search ? `${route}?${search}` : route;
}

export function goTo(route, query = {}) {
    window.location.href = link(route, query);
}

export function isCurrentPage(route) {
    return window.location.pathname === route;
}
