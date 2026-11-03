// Keeps the numbers, chart and status badges up to date without reloading the page.
// Every 30 seconds it calls backend/api/status.php for the statuses the monitor container saved.
//
//   useLiveStatus({
//       deviceIds: () => [1, 2, 3],    // devices on screen whose status should be refreshed
//       onUpdate: (data) => { ... },   // data = { counts, activity, devices }
//   });

import { api } from '../services/api.js';

const REFRESH_EVERY_MS = 30000;

export function useLiveStatus({ deviceIds = () => [], onUpdate }) {
    let busy = false;

    async function refresh() {
        if (document.hidden || busy) return; // nobody is looking while the tab is in the background
        busy = true;
        try {
            const ids = deviceIds();
            onUpdate(await api.refresh('status.php', { ids: ids.join(',') }));
        } catch {
            // offline or server stopped: try again next time
        } finally {
            busy = false;
        }
    }

    refresh();
    setInterval(refresh, REFRESH_EVERY_MS);
    document.addEventListener('visibilitychange', () => {
        if (!document.hidden) refresh();
    });

    return { refresh };
}
