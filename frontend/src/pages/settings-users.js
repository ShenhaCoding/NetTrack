// Settings -> Users (administrators only): every account that can sign in, with its role,
// and Add / Edit / Delete. Loaded by settings.js. The rules are checked again by
// backend/api/users.php, which always keeps at least one Administrator.

import { html, render } from '../utils/html.js';
import { icon } from '../components/icons.js';
import { formValues, fillForm, showFieldErrors, clearFieldErrors, setBusy } from '../components/form.js';
import { showToast, flash } from '../components/toast.js';
import { api } from '../services/api.js';
import { setUser } from '../context/user.js';
import { ROLES, validateUser } from '../validation/account.js';
import { routes, link, goTo } from '../routes/index.js';

const rows = document.querySelector('[data-user-rows]');
const userModal = document.getElementById('user-modal');
const userForm = userModal.querySelector('[data-user-form]');
const roleHint = userModal.querySelector('[data-role-hint]');
const passwordHint = userModal.querySelector('[data-password-hint]');
const deleteModal = document.getElementById('delete-user-modal');
const deleteForm = deleteModal.querySelector('[data-delete-user-form]');

let accounts = new Map(); // id -> account, for the Edit and Delete popups
let editing = null;       // the account in the Edit popup, null when adding one
let deleting = null;

userForm.role.append(...Object.keys(ROLES).map((role) => new Option(role, role)));
const showRoleHint = () => { roleHint.textContent = ROLES[userForm.role.value] ?? ''; };
userForm.role.addEventListener('change', showRoleHint);

export async function startUsersTab() {
    document.querySelector('[data-add-user]').addEventListener('click', () => openForm(null));
    await loadAccounts();
}

async function loadAccounts() {
    try {
        const { users } = await api.get('users.php');
        accounts = new Map(users.map((account) => [account.id, account]));
        const admins = users.filter((account) => account.is_admin).length;
        render(rows, users.map((account) => accountRow(account, account.is_admin && admins === 1)));
    } catch (error) {
        render(rows, html`<tr><td colspan="4" class="muted">${error.message}</td></tr>`);
    }
}

function accountRow(account, onlyAdmin) {
    return html`
        <tr data-user-id="${account.id}">
            <td>
                <div class="user-cell">
                    <span class="avatar avatar-sm">${account.initial}</span>
                    <div>
                        <strong>${account.username}</strong>
                        ${account.is_you && html`<span class="tag">You</span>`}
                        <small>Added ${account.added}</small>
                    </div>
                </div>
            </td>
            <td class="user-email">${emailWithBreak(account.email)}</td>
            <td><span class="badge ${account.is_admin ? 'badge-admin' : 'badge-viewer'}">${account.role}</span></td>
            <td class="col-actions">
                <button class="icon-btn" type="button" data-edit-user aria-label="Edit ${account.username}" title="Edit">${icon('edit')}</button>
                ${onlyAdmin
                    ? html`<button class="icon-btn" type="button" disabled aria-label="The only Administrator can't be deleted" title="The only Administrator can't be deleted">${icon('trash')}</button>`
                    : html`<button class="icon-btn icon-btn-danger" type="button" data-delete-user aria-label="Delete ${account.username}" title="Delete">${icon('trash')}</button>`}
            </td>
        </tr>
    `;
}

// In a narrow table, an email may only break after the @: "admin@" / "nettrack.local"
function emailWithBreak(email) {
    const at = email.indexOf('@');
    return at < 0 ? email : html`${email.slice(0, at + 1)}<wbr>${email.slice(at + 1)}`;
}

rows.addEventListener('click', (event) => {
    const row = event.target.closest('tr[data-user-id]');
    const account = row && accounts.get(Number(row.dataset.userId));
    if (!account) return;

    if (event.target.closest('[data-edit-user]')) {
        openForm(account);
    } else if (event.target.closest('[data-delete-user]')) {
        deleting = account;
        deleteModal.querySelector('[data-delete-user-text]').textContent = account.is_you
            ? 'This is your own account. You will be signed out right away, and this can\'t be undone.'
            : `${account.username} won't be able to sign in any more. This can't be undone.`;
        deleteModal.showModal();
    }
});

// ---- Add and Edit ----

function openForm(account) {
    editing = account;
    userForm.reset();
    clearFieldErrors(userForm);
    userModal.querySelector('[data-user-modal-title]').textContent = account ? `Edit ${account.username}` : 'Add account';
    passwordHint.textContent = account ? 'Leave empty to keep the current password.' : 'At least 8 characters.';
    fillForm(userForm, account ? { username: account.username, email: account.email, role: account.role } : { role: 'Viewer' });
    showRoleHint();
    userModal.showModal();
    userForm.username.focus();
}

userForm.addEventListener('submit', async (event) => {
    event.preventDefault();
    const values = formValues(userForm);
    const errors = validateUser(values, !editing);
    if (Object.keys(errors).length) {
        showFieldErrors(userForm, errors);
        return;
    }
    clearFieldErrors(userForm);

    setBusy(userForm, true);
    try {
        const { user, message } = editing
            ? await api.put('users.php', values, { id: editing.id })
            : await api.post('users.php', values);
        userModal.close();

        if (user.is_you && !user.is_admin) {
            // You made yourself a Viewer: this tab isn't yours any more
            flash(`${message} Your account is now a Viewer.`);
            goTo(link(routes.settings, { tab: 'accounts' }));
            return;
        }
        if (user.is_you) setUser(user); // the header shows the new name
        showToast(message);
        await loadAccounts();
    } catch (error) {
        showFieldErrors(userForm, error.errors);
        if (!Object.keys(error.errors ?? {}).length) showToast(error.message, 'error');
    } finally {
        setBusy(userForm, false);
    }
});

// ---- Delete ----

deleteForm.addEventListener('submit', async (event) => {
    event.preventDefault();
    setBusy(deleteForm, true);
    try {
        const { message, signed_out: signedOut } = await api.delete('users.php', { id: deleting.id });
        if (signedOut) {
            setUser(null);
            flash(`${message} You have been signed out.`, 'info');
            goTo(routes.login);
            return;
        }
        showToast(message);
    } catch (error) {
        showToast(error.message, 'error'); // e.g. the only Administrator
    } finally {
        setBusy(deleteForm, false);
        deleteModal.close();
    }
    await loadAccounts();
});
