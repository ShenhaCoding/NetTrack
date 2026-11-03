// Asks backend/api/alerts.php for new alerts every 30 seconds, on every signed-in page.
// It keeps asking while the tab is in the background, so the tab title count stays right.
//
//   useAlerts((data) => { ... });   // data = { alerts, unread }

import { api } from '../services/api.js';

const REFRESH_EVERY_MS = 30000;

export function useAlerts(onUpdate) {
    let busy = false;

    async function refresh() {
        if (busy) return;
        busy = true;
        try {
            onUpdate(await api.refresh('alerts.php'));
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
