// Line chart of devices per day, drawn as SVG: one line each for Online, Offline and Maintenance.
// days = [{ date, label, online, offline, maintenance }, ...] from backend/api/reports.php.
// Days with no history yet (null) are shaded grey with "No history yet".
// Today's numbers are written at the end of the lines; point at any day to see its numbers.

import { html } from '../utils/html.js';

const WIDTH = 800;
const HEIGHT = 280;
const LEFT = 44;
const RIGHT = 48; // room for today's numbers after the lines
const TOP = 20;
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

// The smallest round step (1, 2, 5, 10, 20, 25, 50, 100, ...) that is at least `size`
function roundStep(size) {
    for (let power = 1; ; power *= 10) {
        for (const multiple of power >= 10 ? [1, 2, 2.5, 5] : [1, 2, 5]) {
            if (multiple * power >= size) return multiple * power;
        }
    }
}

// The numbers on the left: 0 to a little above the biggest value, in round steps (at most 5 of them).
// 4 devices -> 0 to 5, 96 devices -> 0 to 125.
function yTicks(biggest) {
    const top = Math.max(biggest * 1.15, 1);
    const step = roundStep(top / 5);
    const count = Math.max(2, Math.ceil(top / step));
    return Array.from({ length: count + 1 }, (_, i) => i * step);
}

// A smooth line through the points that never swings past them (no dip below 0 between two zeros).
// Monotone cubic curve (Fritsch-Carlson), drawn as Bezier curves.
function curve(points) {
    if (points.length < 2) return '';
    const n = points.length;
    const slopes = points.slice(1).map(([x, y], i) => (y - points[i][1]) / (x - points[i][0]));
    const tangents = points.map((_, i) => {
        if (i === 0) return slopes[0];
        if (i === n - 1) return slopes[n - 2];
        return slopes[i - 1] * slopes[i] <= 0 ? 0 : (slopes[i - 1] + slopes[i]) / 2;
    });
    slopes.forEach((slope, i) => {
        if (slope === 0) {
            tangents[i] = tangents[i + 1] = 0; // flat stays flat
            return;
        }
        const a = tangents[i] / slope;
        const b = tangents[i + 1] / slope;
        if (a * a + b * b > 9) {
            const t = 3 / Math.sqrt(a * a + b * b);
            tangents[i] = t * a * slope;
            tangents[i + 1] = t * b * slope;
        }
    });

    return points.map(([x, y], i) => {
        if (i === 0) return `M${round(x)} ${round(y)}`;
        const [x0, y0] = points[i - 1];
        const third = (x - x0) / 3;
        return ` C${round(x0 + third)} ${round(y0 + tangents[i - 1] * third)} ${round(x - third)} ${round(y - tangents[i] * third)} ${round(x)} ${round(y)}`;
    }).join('');
}

// Every few days a date under the chart, and always "Today" at the end (not too close to the one before)
function showLabel(i, count, every) {
    const last = count - 1;
    return i === last || (i % every === 0 && last - i >= every / 2);
}

// Today's numbers after the lines, moved apart when they'd overlap (14px apart at least),
// and never below the bottom line
function endLabels(lines, bottom) {
    const labels = lines
        .filter((line) => line.points.length > 0)
        .map((line) => {
            const [x, y, day] = line.points[line.points.length - 1];
            return { key: line.key, x, y, value: day[line.key] };
        })
        .sort((a, b) => a.y - b.y);
    labels.forEach((label, i) => {
        if (i > 0) label.y = Math.max(label.y, labels[i - 1].y + 14);
    });
    for (let i = labels.length - 1; i >= 0; i--) {
        const limit = i === labels.length - 1 ? bottom : labels[i + 1].y - 14;
        labels[i].y = Math.min(labels[i].y, limit);
    }
    return labels;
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
    const ticks = yTicks(Math.max(0, ...known));
    const yMax = ticks[ticks.length - 1];

    const plotRight = WIDTH - RIGHT;
    const bottom = HEIGHT - BOTTOM;
    const gap = (plotRight - LEFT) / Math.max(1, days.length - 1); // space between two days
    const xAt = (i) => (days.length === 1 ? (LEFT + plotRight) / 2 : LEFT + i * gap);
    const yAt = (value) => TOP + (bottom - TOP) * (1 - value / yMax);

    // Days before the first saved numbers
    const firstKnown = days.findIndex((day) => day.online !== null);
    const noHistoryUntil = firstKnown === -1 ? plotRight : firstKnown === 0 ? null : xAt(firstKnown) - gap / 2;

    const labelEvery = Math.ceil(days.length / 8); // fewer dates when there are many days
    const radius = days.length <= 7 ? 4.5 : days.length <= 30 ? 3 : 0; // no dots for 90 days

    const lines = SERIES.map((series) => {
        const points = days
            .map((day, i) => [xAt(i), day[series.key] === null ? null : yAt(day[series.key]), day])
            .filter(([, y]) => y !== null);
        return { ...series, points, path: curve(points) };
    });
    const online = lines[0].points;

    return html`
        <svg class="chart" viewBox="0 0 ${WIDTH} ${HEIGHT}" role="img"
             aria-label="Online, offline and maintenance devices per day, last ${days.length} days">
            ${noHistoryUntil !== null && html`
                <rect class="no-history" x="${LEFT}" y="${TOP}" width="${round(noHistoryUntil - LEFT)}" height="${bottom - TOP}"/>
                <text class="no-history-text" x="${round((LEFT + noHistoryUntil) / 2)}" y="${(TOP + bottom) / 2}" text-anchor="middle">No history yet</text>
            `}

            ${ticks.map((value, i) => html`
                <line class="${i === 0 ? 'axis' : 'grid'}" x1="${LEFT}" x2="${plotRight}" y1="${yAt(value)}" y2="${yAt(value)}"/>
                <text class="tick" x="${LEFT - 10}" y="${yAt(value) + 4}" text-anchor="end">${value}</text>
            `)}

            ${days.map((day, i) => {
                // Point at a day to see its numbers
                const from = Math.max(LEFT, xAt(i) - gap / 2);
                const to = Math.min(plotRight, xAt(i) + gap / 2);
                const tip = day.online === null
                    ? `${dayName(day.date)}\nNo history yet`
                    : [dayName(day.date), ...SERIES.map((series) => `${series.label}: ${day[series.key]}`)].join('\n');
                return html`<rect class="day-hover" x="${round(from)}" y="${TOP}" width="${round(to - from)}" height="${bottom - TOP}"><title>${tip}</title></rect>`;
            })}

            ${online.length > 1 && html`
                <path class="area-online" d="${curve(online)} L${round(online[online.length - 1][0])} ${bottom} L${round(online[0][0])} ${bottom} Z"/>
            `}

            ${lines.map((line) => {
                const dot = line.points.length === 1 ? Math.max(radius, 3) : radius; // one day of history: always a dot
                return html`
                    ${line.path && html`<path class="line line-${line.key}" d="${line.path}"/>`}
                    ${dot > 0 && line.points.map(([x, y]) => html`
                        <circle class="point point-${line.key}" cx="${round(x)}" cy="${round(y)}" r="${dot}"/>
                    `)}
                `;
            })}

            ${endLabels(lines, bottom).map((label) => html`
                <text class="end-value end-${label.key}" x="${round(label.x + 10)}" y="${round(label.y + 4)}">${label.value}</text>
            `)}

            ${days.map((day, i) => showLabel(i, days.length, labelEvery) && html`
                <text class="day" x="${round(xAt(i))}" y="${HEIGHT - 12}" text-anchor="middle">${day.label}</text>
            `)}
        </svg>
    `;
}
