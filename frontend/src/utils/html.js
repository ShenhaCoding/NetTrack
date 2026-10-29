// Build HTML from a template string:
//
//   render(row, html`<td>${device.name}</td>`);
//
// Every ${value} is escaped, so text from the database can't add tags or scripts (XSS).
// Lists are joined, and null, undefined and false print nothing.
// HTML we made ourselves (icons, other html`` results) is marked safe and goes in as it is.

class SafeHtml {
    constructor(html) {
        this.html = html;
    }

    toString() {
        return this.html;
    }
}

const ESCAPES = { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' };

export function escapeHtml(value) {
    return String(value).replace(/[&<>"']/g, (char) => ESCAPES[char]);
}

// Trust a piece of HTML. Only use this for HTML written in our own code, never for user input.
export function raw(html) {
    return new SafeHtml(String(html));
}

function toHtml(value) {
    if (value instanceof SafeHtml) return value.html;
    if (Array.isArray(value)) return value.map(toHtml).join('');
    if (value === null || value === undefined || value === false) return '';
    return escapeHtml(value);
}

export function html(strings, ...values) {
    let out = strings[0];
    values.forEach((value, i) => {
        out += toHtml(value) + strings[i + 1];
    });
    return new SafeHtml(out);
}

// Replace what's inside an element with html`` content.
export function render(element, content) {
    element.innerHTML = toHtml(content);
}
