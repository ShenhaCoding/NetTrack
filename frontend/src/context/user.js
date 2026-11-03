// The signed-in user, shared by the whole page (header, account popup, Settings).
// onUserChange(fn) tells you when the profile changes, so every place shows the new name.

const USER_KEY = 'nettrack-user';

let currentUser = null;
const listeners = new Set();

export function getUser() {
    return currentUser;
}

export function setUser(user) {
    currentUser = user;
    remember(user);
    listeners.forEach((listener) => listener(user));
}

export function onUserChange(listener) {
    listeners.add(listener);
    return () => listeners.delete(listener);
}

// The user this browser last saw signed in (null after signing out).
// Pages use it to show the name at once, before the server answers.
export function rememberedUser() {
    try {
        return JSON.parse(localStorage.getItem(USER_KEY));
    } catch {
        return null; // storage can be blocked (private windows); never break the page
    }
}

function remember(user) {
    try {
        if (user) localStorage.setItem(USER_KEY, JSON.stringify(user));
        else localStorage.removeItem(USER_KEY);
    } catch {
        // ignore
    }
}
