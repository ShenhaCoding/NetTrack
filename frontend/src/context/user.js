// The signed-in user, shared by every part of the page (sidebar chip, account popup, Settings).
// Call onUserChange(fn) to hear when the profile changes, so everything shows the new name.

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

// The user this browser last saw signed in, or null after signing out. Pages use it to show
// the name straight away, before the server answers; the login page uses it to only ask
// the server "am I still signed in?" when that's likely.
export function rememberedUser() {
    try {
        return JSON.parse(localStorage.getItem(USER_KEY));
    } catch {
        return null; // storage can be blocked (private windows); never let it break the page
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
