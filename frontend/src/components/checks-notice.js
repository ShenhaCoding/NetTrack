// The "Checks paused" notice under the header of every signed-in page. It shows when NetTrack
// can't check devices right now: it can't reach your network (on a server, see DEPLOY.md),
// or the automatic checks stopped. Devices then keep their last status.
// The bell's 30-second refresh brings the news (backend/api/alerts.php -> checks).
//
//   showChecksNotice(checks);   // {paused: false} hides it

import { html, render } from '../utils/html.js';
import { icon } from './icons.js';

let notice = null;

export function showChecksNotice(checks) {
    if (!checks?.paused) {
        notice?.remove();
        notice = null;
        return;
    }
    if (!notice) {
        notice = document.createElement('div');
        notice.className = 'alert alert-warning checks-notice';
        notice.setAttribute('role', 'status');
        document.querySelector('.topbar').after(notice);
    }
    const since = checks.since.replace(/^(Today|Yesterday)/, (day) => day.toLowerCase()); // "since today, 3:42 PM"
    render(notice, html`
        ${icon('alert')}
        <p><strong>Checks paused</strong> <span class="checks-since">since ${since}</span><br>${checks.message}</p>
    `);
}
