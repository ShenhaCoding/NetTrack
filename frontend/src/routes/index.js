// Links to every NetTrack page: short addresses like /devices. The root .htaccess shows the page
// file for each one (/devices -> frontend/public/devices.html); a new page needs a line there too.

export const routes = {
    login: '/login',
    dashboard: '/dashboard',
    devices: '/devices',
    deviceForm: '/device-form',
    reports: '/reports',
    activity: '/activity',
    settings: '/settings',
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
