// "Recent Activity" on the dashboard: a colored dot, what happened, when and by whom.
//
//   const list = activityList(document.querySelector('[data-activity]'));
//   list.update([{ action: 'added', message: 'Router added', time: 'Just now', by: 'Admin' }]);

import { html, render } from '../utils/html.js';

export function activityList(list) {
    return {
        update(items) {
            if (!items.length) {
                render(list, html`<li class="empty-small">No activity yet. Add a device to get started.</li>`);
                return;
            }
            render(list, items.map((item) => html`
                <li>
                    <span class="dot dot-${item.action}"></span>
                    <div>
                        <p class="activity-msg">${item.message}</p>
                        <p class="activity-meta">${item.time} · ${item.by}</p>
                    </div>
                </li>
            `));
        },
    };
}
