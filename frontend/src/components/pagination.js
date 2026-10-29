// Page links under a table: ‹ 1 … 4 5 6 … 10 ›
//
//   render(nav, pagination({ page: 5, pages: 10 }, (n) => `?page=${n}`));
//
// Each link has data-page="n", so a page can catch the click and load that page without reloading.

import { html } from '../utils/html.js';
import { icon } from './icons.js';

// Page numbers to show, with null where "…" goes.
export function pageNumbers(page, pages) {
    const wanted = [...new Set([1, page - 1, page, page + 1, pages])]
        .filter((n) => n >= 1 && n <= pages)
        .sort((a, b) => a - b);

    const numbers = [];
    let previous = 0;
    for (const n of wanted) {
        if (n - previous > 1) numbers.push(null);
        numbers.push(n);
        previous = n;
    }
    return numbers;
}

export function pagination({ page, pages }, hrefFor) {
    if (pages <= 1) return '';

    const arrow = (target, name, label) => (target >= 1 && target <= pages
        ? html`<a class="page-link" href="${hrefFor(target)}" data-page="${target}" aria-label="${label}">${icon(name)}</a>`
        : html`<span class="page-link is-disabled">${icon(name)}</span>`);

    return html`
        ${arrow(page - 1, 'chevron-left', 'Previous page')}
        ${pageNumbers(page, pages).map((n) => {
            if (n === null) return html`<span class="page-gap">…</span>`;
            if (n === page) return html`<span class="page-link is-current" aria-current="page">${n}</span>`;
            return html`<a class="page-link" href="${hrefFor(n)}" data-page="${n}">${n}</a>`;
        })}
        ${arrow(page + 1, 'chevron-right', 'Next page')}
    `;
}
