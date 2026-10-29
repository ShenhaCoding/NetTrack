// Checks for the login form and Settings -> Accounts. They match backend/src/auth.php;
// the server checks everything again (and also the current password and taken usernames).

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
    else if (password !== values.confirm_password) errors.confirm_password = 'The new passwords do not match.';

    return errors;
}
