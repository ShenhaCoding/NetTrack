// Messages (toasts) in the top right corner that disappear after 5 seconds.
//
//   showToast('Profile saved.');
//   flash('Router saved.');  -> shown by the next page, after going to another page

import { html, render } from '../utils/html.js';
import { icon } from './icons.js';

const FLASH_KEY = 'nettrack-flash';
const HIDE_AFTER_MS = 5000;

export function showToast(message, type = 'success') {
    document.querySelector('[data-toast]')?.remove();

    const toast = document.createElement('div');
    toast.className = `toast toast-${type}`;
    toast.setAttribute('role', 'status');
    toast.dataset.toast = '';
    render(toast, html`
        ${icon(type === 'error' ? 'alert' : 'check')}
        <span>${message}</span>
        <button class="icon-btn" type="button" aria-label="Close">${icon('x')}</button>
    `);
    document.body.append(toast);

    const hide = () => {
        toast.classList.add('is-hiding');
        setTimeout(() => toast.remove(), 300);
    };
    const timer = setTimeout(hide, HIDE_AFTER_MS);
    toast.querySelector('button').addEventListener('click', () => {
        clearTimeout(timer);
        hide();
    });
}

// Keep a message for the next page (sessionStorage only lives in this browser tab).
export function flash(message, type = 'success') {
    try {
        sessionStorage.setItem(FLASH_KEY, JSON.stringify({ message, type }));
    } catch {
        // storage can be blocked (private windows); the message is just skipped
    }
}

// The message the previous page left, if any. It's only given out once.
export function takeFlash() {
    try {
        const saved = sessionStorage.getItem(FLASH_KEY);
        sessionStorage.removeItem(FLASH_KEY);
        return saved ? JSON.parse(saved) : null;
    } catch {
        return null;
    }
}

export function showFlash() {
    const saved = takeFlash();
    if (saved) showToast(saved.message, saved.type);
}
