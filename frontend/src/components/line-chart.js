// "Online devices over the last 7 days" line chart, drawn as SVG.
// weekly = [{ date: '2026-10-30', label: 'Today', online: 80 }, ...] from backend/api/reports.php.
// Days with online = null (no history yet) get no point.

import { html } from '../utils/html.js';

const WIDTH = 800;
const HEIGHT = 280;
const LEFT = 48;
const RIGHT = 24;
const TOP = 28;
const BOTTOM = 40;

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

export function lineChart(weekly) {
    const known = weekly.map((day) => day.online).filter((value) => value !== null);
    const step = Math.max(5, Math.ceil(Math.max(0, ...known) * 1.1 / 4 / 5) * 5); // y-axis step, a multiple of 5
    const yMax = step * 4;

    const xAt = (i) => LEFT + i * (WIDTH - LEFT - RIGHT) / (weekly.length - 1);
    const yAt = (value) => TOP + (HEIGHT - TOP - BOTTOM) * (1 - value / yMax);

    const points = weekly
        .map((day, i) => [xAt(i), day.online === null ? null : yAt(day.online), day])
        .filter(([, y]) => y !== null);
    const line = curve(points);
    const baseline = yAt(0);
    const ticks = [0, 1, 2, 3, 4].map((i) => step * i);

    return html`
        <svg class="chart" viewBox="0 0 ${WIDTH} ${HEIGHT}" role="img" aria-label="Online devices over the last 7 days">
            <defs>
                <linearGradient id="chart-fill" x1="0" y1="0" x2="0" y2="1">
                    <stop offset="0" stop-color="#4a7fef" stop-opacity=".18"/>
                    <stop offset="1" stop-color="#4a7fef" stop-opacity="0"/>
                </linearGradient>
            </defs>

            ${ticks.map((value, i) => html`
                <line class="${i === 0 ? 'axis' : 'grid'}" x1="${LEFT}" x2="${WIDTH - RIGHT}" y1="${yAt(value)}" y2="${yAt(value)}"/>
                <text class="tick" x="${LEFT - 12}" y="${yAt(value) + 4}" text-anchor="end">${value}</text>
            `)}

            ${points.length > 0 && html`
                <path class="area" d="${line} L${round(points.at(-1)[0])} ${baseline} L${round(points[0][0])} ${baseline} Z"/>
                <path class="line" d="${line}"/>
            `}

            ${points.map(([x, y, day]) => html`
                <circle class="point" cx="${x}" cy="${y}" r="5">
                    <title>${dayName(day.date)}: ${day.online} online</title>
                </circle>
                <text class="value" x="${x}" y="${y - 12}" text-anchor="middle">${day.online}</text>
            `)}

            ${weekly.map((day, i) => html`
                <text class="day" x="${xAt(i)}" y="${HEIGHT - 12}" text-anchor="middle">${day.label}</text>
            `)}
        </svg>
    `;
}
