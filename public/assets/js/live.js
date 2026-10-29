// Keeps the numbers, chart and status badges up to date without reloading the page.
// Every 30 seconds it calls api/status.php, which also pings devices that are due for a check.
(function () {
    const REFRESH_EVERY_MS = 30000;
    const LABELS = { online: 'Online', offline: 'Offline', maintenance: 'Maintenance' };

    async function refresh() {
        if (document.hidden) return; // don't ping while the tab is in the background

        const ids = Array.from(document.querySelectorAll('tr[data-device-id]'), function (row) {
            return row.dataset.deviceId;
        });
        const url = 'api/status.php' + (ids.length ? '?ids=' + ids.join(',') : '');

        let data;
        try {
            const response = await fetch(url, { headers: { Accept: 'application/json' } });
            if (response.status === 401) {
                window.location.href = 'login.php';
                return;
            }
            if (!response.ok) return;
            data = await response.json();
        } catch (e) {
            return; // offline or server stopped: try again next time
        }

        updateCounts(data.counts);
        updateDevices(data.devices);
        updateActivity(data.activity);
    }

    function updateCounts(counts) {
        document.querySelectorAll('[data-stat]').forEach(function (el) {
            el.textContent = counts[el.dataset.stat];
        });
        document.querySelectorAll('[data-percent]').forEach(function (el) {
            const part = counts[el.dataset.percent];
            el.textContent = counts.total ? Math.round(part / counts.total * 100) + '%' : '0%';
        });

        // Same math as donut_gradient() in app/devices.php
        const donut = document.querySelector('[data-donut]');
        if (donut) {
            if (!counts.total) {
                donut.style.background = 'var(--border)';
            } else {
                const online = counts.online / counts.total * 100;
                const offline = online + counts.offline / counts.total * 100;
                donut.style.background = 'conic-gradient(var(--online) 0 ' + online.toFixed(2) + '%, var(--offline) 0 ' +
                    offline.toFixed(2) + '%, var(--maintenance) 0 100%)';
            }
        }
    }

    function updateDevices(devices) {
        Object.entries(devices).forEach(function ([id, device]) {
            const row = document.querySelector('tr[data-device-id="' + id + '"]');
            if (!row) return;

            const badge = row.querySelector('[data-status-badge]');
            badge.className = 'badge badge-' + device.status;
            badge.textContent = LABELS[device.status];
            row.querySelector('[data-last-checked]').textContent = device.last_checked;

            // Keep the View popup's details in sync too
            const details = JSON.parse(row.dataset.device);
            details.status = device.status;
            if (device.last_checked !== 'Manual') details.last_checked = device.last_checked;
            row.dataset.device = JSON.stringify(details);
        });
    }

    function updateActivity(items) {
        const list = document.querySelector('[data-activity]');
        if (!list || !items.length) return;

        list.replaceChildren.apply(list, items.map(function (item) {
            const li = document.createElement('li');
            const dot = document.createElement('span');
            dot.className = 'dot dot-' + item.action;
            const text = document.createElement('div');
            const message = document.createElement('p');
            message.className = 'activity-msg';
            message.textContent = item.message;
            const meta = document.createElement('p');
            meta.className = 'activity-meta';
            meta.textContent = item.time + ' · ' + item.by;
            text.append(message, meta);
            li.append(dot, text);
            return li;
        }));
    }

    refresh();
    setInterval(refresh, REFRESH_EVERY_MS);
    document.addEventListener('visibilitychange', function () {
        if (!document.hidden) refresh();
    });
})();
