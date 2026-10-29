// Dashboard: summary cards, the device status donut and recent activity.

import { startPage } from '../components/layout.js';
import { statCards } from '../components/stat-cards.js';
import { donut } from '../components/donut.js';
import { activityList } from '../components/activity-list.js';
import { useLiveStatus } from '../hooks/live-status.js';
import { api } from '../services/api.js';

const cards = statCards(document.querySelector('[data-stat-cards]'));
const chart = donut(document.querySelector('[data-donut-chart]'));
const activity = activityList(document.querySelector('[data-activity]'));

function show(data) {
    cards.update(data.counts);
    chart.update(data.counts);
    activity.update(data.activity);
}

// The first numbers come without pinging (fast); the live updates then ping the devices that are due.
await startPage('dashboard', async () => show(await api.get('status.php', { ping: 0 })));
useLiveStatus({ onUpdate: show });
