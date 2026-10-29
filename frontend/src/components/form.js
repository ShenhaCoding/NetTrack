// Form helpers: read the values, show a message under each wrong field, the red alert box
// at the top of a form, the busy Save button and the show/hide password button.

import { html, render } from '../utils/html.js';
import { icon } from './icons.js';

export function formValues(form) {
    return Object.fromEntries(new FormData(form));
}

// Put values into the fields with the same names: fillForm(form, { name: 'Router' }).
export function fillForm(form, values) {
    for (const [name, value] of Object.entries(values)) {
        const field = form.elements.namedItem(name);
        if (field && 'value' in field) field.value = value ?? '';
    }
}

// errors = { name: 'Enter a device name.' } -> red field with the message under it.
export function showFieldErrors(form, errors = {}) {
    clearFieldErrors(form);
    let first = null;

    for (const [name, message] of Object.entries(errors)) {
        const input = form.elements.namedItem(name);
        const field = input?.closest?.('.field');
        if (!field) continue;

        const error = document.createElement('p');
        error.className = 'field-error';
        error.id = `${name}-error`;
        error.textContent = message;
        field.classList.add('has-error');
        field.append(error);

        input.dataset.describedBy = input.getAttribute('aria-describedby') ?? '';
        input.setAttribute('aria-describedby', `${input.dataset.describedBy} ${error.id}`.trim());
        input.setAttribute('aria-invalid', 'true');
        first ??= input;
    }

    first?.focus();
}

export function clearFieldErrors(form) {
    form.querySelectorAll('.field-error').forEach((error) => error.remove());
    form.querySelectorAll('.has-error').forEach((field) => field.classList.remove('has-error'));
    form.querySelectorAll('[aria-invalid]').forEach((input) => {
        input.removeAttribute('aria-invalid');
        if (input.dataset.describedBy) input.setAttribute('aria-describedby', input.dataset.describedBy);
        else input.removeAttribute('aria-describedby');
        delete input.dataset.describedBy;
    });
}

// The alert box (<div class="alert" hidden>). type 'error' is red, 'info' is green. No message hides it.
export function showAlert(box, message, type = 'error') {
    box.hidden = !message;
    if (!message) return;
    box.className = type === 'info' ? 'alert alert-info' : 'alert';
    box.setAttribute('role', type === 'info' ? 'status' : 'alert');
    render(box, html`${icon(type === 'info' ? 'check' : 'alert')}${message}`);
}

// Disable the submit buttons while the server is working, so a form can't be sent twice.
// A button with data-busy-label="Saving…" shows that text meanwhile.
export function setBusy(form, busy) {
    form.querySelectorAll('[type="submit"]').forEach((button) => {
        button.disabled = busy;
        if (!button.dataset.busyLabel) return;
        if (busy) {
            button.dataset.idleHtml = button.innerHTML;
            button.textContent = button.dataset.busyLabel;
        } else if (button.dataset.idleHtml) {
            button.innerHTML = button.dataset.idleHtml;
            delete button.dataset.idleHtml;
        }
    });
    form.setAttribute('aria-busy', String(busy));
}

// <button data-toggle-password> next to a password input shows or hides what's typed.
export function startPasswordToggles(root = document) {
    root.querySelectorAll('[data-toggle-password]').forEach((button) => {
        button.addEventListener('click', () => {
            const input = button.parentElement.querySelector('input');
            const show = input.type === 'password';
            input.type = show ? 'text' : 'password';
            button.classList.toggle('is-on', show);
            button.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
        });
    });
}
