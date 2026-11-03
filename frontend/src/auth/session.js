// Signing in and out, using backend/api/auth.php.

import { api } from '../services/api.js';
import { setUser, rememberedUser } from '../context/user.js';

// The signed-in user. Nobody signed in -> api.js goes to the login page.
export async function requireUser() {
    const { user } = await api.get('auth.php');
    setUser(user);
    return user;
}

// For the login page: the user if this browser is still signed in, else null.
export async function findSignedInUser() {
    if (!rememberedUser()) return null;
    try {
        return await requireUser();
    } catch {
        setUser(null);
        return null;
    }
}

export async function signIn(login, password) {
    const { user } = await api.post('auth.php', { login, password }, { action: 'login' });
    setUser(user);
    return user;
}

export async function signOut() {
    const { message } = await api.post('auth.php', {}, { action: 'logout' });
    setUser(null);
    return message;
}
