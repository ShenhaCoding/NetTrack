// Checks for the login form, Settings -> Accounts and Settings -> Users. They match backend/src/auth.php
// and users.php; the server checks everything again (and also the current password and taken usernames).

// The roles and what they may do. Keep in step with ROLES in backend/src/auth.php.
export const ROLES = {
    Administrator: 'Can add, edit and delete devices and accounts.',
    Viewer: 'Can only look at devices, the dashboard and reports.',
};

const USERNAME = /^[A-Za-z0-9._-]{3,50}$/;
const EMAIL = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

export function validateLogin(values) {
    const errors = {};
    if ((values.login ?? '').trim() === '') errors.login = 'Enter your username or email.';
    if ((values.password ?? '') === '') errors.password = 'Enter your password.';
    return errors;
}

export function validateProfile(values) {
    const errors = {};
    if (!USERNAME.test((values.username ?? '').trim())) {
        errors.username = 'Use 3–50 letters, numbers, dots, dashes or underscores.';
    }
    if (!EMAIL.test((values.email ?? '').trim())) {
        errors.email = 'Enter a valid email address.';
    }
    return errors;
}

export function validatePassword(values) {
    const errors = {};
    const password = values.new_password ?? '';

    if ((values.current_password ?? '') === '') errors.current_password = 'Enter your current password.';
    if (password.length < 8) errors.new_password = 'Use at least 8 characters.';
    else if (password === values.current_password) errors.new_password = 'Choose a password different from your current one.';
    else if (password !== values.confirm_password) errors.confirm_password = 'The new passwords do not match.';

    return errors;
}

// Settings -> Users: add an account ($isNew) or edit one, where an empty password keeps the old one.
export function validateUser(values, isNew) {
    const errors = validateProfile(values);
    const password = values.password ?? '';

    if (!Object.hasOwn(ROLES, values.role ?? '')) errors.role = 'Choose a role.';
    if (isNew || password !== '') {
        if (password.length < 8) errors.password = 'Use at least 8 characters.';
        else if (password !== values.confirm_password) errors.confirm_password = 'The passwords do not match.';
    }
    return errors;
}
