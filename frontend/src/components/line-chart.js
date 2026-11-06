// Line chart of devices per day, drawn as SVG: one line each for Online, Offline and Maintenance.
// days = [{ date, label, online, offline, maintenance }, ...] from backend/api/reports.php.
// Days with no history yet (null) get no point.

import { html } from '../utils/html.js';

const WIDTH = 800;
const HEIGHT = 280;
const LEFT = 48;
const RIGHT = 24;
const TOP = 28;
const BOTTOM = 40;

// The lines, in the colours of the status badges (style.css: .line-online, ...)
const SERIES = [
    { key: 'online', label: 'Online' },
    { key: 'offline', label: 'Offline' },
    { key: 'maintenance', label: 'Maintenance' },
];

const round = (n) => Math.round(n * 10) / 10;

function dayName(date) {
    return new Date(`${date}T00:00:00`).toLocaleDateString('en-US', { weekday: 'long', month: 'short', day: 'numeric' });
}

// Smooth curve through the points (Catmull-Rom spline as Bezier curves)
function curve(points) {
    return points.map(([x, y], i) => {
        if (i === 0) return `M${round(x)} ${round(y)}`;
        const [x0, y0] = points[Math.max(i - 2, 0)];
        const [x1, y1] = points[i - 1];
        const [x3, y3] = points[Math.min(i + 1, points.length - 1)];
        return ` C${round(x1 + (x - x0) / 6)} ${round(y1 + (y - y0) / 6)} ${round(x - (x3 - x1) / 6)} ${round(y - (y3 - y1) / 6)} ${round(x)} ${round(y)}`;
    }).join('');
}

// Every few days a date under the chart, and always "Today" at the end (not too close to the one before)
function showLabel(i, count, every) {
    const last = count - 1;
    return i === last || (i % every === 0 && last - i >= every / 2);
}

// The colour key above the chart
export function chartLegend() {
    return html`
        <ul class="chart-legend">
            ${SERIES.map((series) => html`<li><span class="swatch swatch-${series.key}"></span>${series.label}</li>`)}
        </ul>
    `;
}

export function lineChart(days) {
    const known = days.flatMap((day) => SERIES.map((series) => day[series.key])).filter((value) => value !== null);
    const step = Math.max(5, Math.ceil(Math.max(0, ...known) * 1.1 / 4 / 5) * 5); // y-axis step, a multiple of 5
    const yMax = step * 4;

    const xAt = (i) => LEFT + i * (WIDTH - LEFT - RIGHT) / Math.max(1, days.length - 1);
    const yAt = (value) => TOP + (HEIGHT - TOP - BOTTOM) * (1 - value / yMax);
    const ticks = [0, 1, 2, 3, 4].map((i) => step * i);

    // Fewer labels and smaller dots when there are many days
    const labelEvery = Math.ceil(days.length / 8);
    const radius = days.length <= 7 ? 5 : days.length <= 30 ? 3 : 2;
    const showValues = days.length <= 7;

    const lines = SERIES.map((series) => {
        const points = days
            .map((day, i) => [xAt(i), day[series.key] === null ? null : yAt(day[series.key]), day])
            .filter(([, y]) => y !== null);
        return { ...series, points, path: curve(points) };
    });

    return html`
        <svg class="chart" viewBox="0 0 ${WIDTH} ${HEIGHT}" role="img"
             aria-label="Online, offline and maintenance devices per day, last ${days.length} days">
            ${ticks.map((value, i) => html`
                <line class="${i === 0 ? 'axis' : 'grid'}" x1="${LEFT}" x2="${WIDTH - RIGHT}" y1="${yAt(value)}" y2="${yAt(value)}"/>
                <text class="tick" x="${LEFT - 12}" y="${yAt(value) + 4}" text-anchor="end">${value}</text>
            `)}

            ${lines.map((line) => line.points.length > 0 && html`
                <path class="line line-${line.key}" d="${line.path}"/>
                ${line.points.map(([x, y, day]) => html`
                    <circle class="point point-${line.key}" cx="${x}" cy="${y}" r="${radius}">
                        <title>${dayName(day.date)}: ${day[line.key]} ${line.label.toLowerCase()}</title>
                    </circle>
                    ${showValues && html`<text class="value" x="${x}" y="${y - 10}" text-anchor="middle">${day[line.key]}</text>`}
                `)}
            `)}

            ${days.map((day, i) => showLabel(i, days.length, labelEvery) && html`
                <text class="day" x="${xAt(i)}" y="${HEIGHT - 12}" text-anchor="middle">${day.label}</text>
            `)}
        </svg>
    `;
}
