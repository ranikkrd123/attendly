import axios from 'axios';

// Signed-in state lives in an HttpOnly session cookie, which scripts cannot read.
const api = axios.create({
    baseURL: '/api',
    withCredentials: true,
    withXSRFToken: true,
    headers: {
        Accept: 'application/json',
        'Content-Type': 'application/json',
    },
});

// Left behind by versions that kept the token and profile in the browser.
localStorage.removeItem('auth_token');
localStorage.removeItem('auth_user');

const PUBLIC_PAGES = ['/login', '/forgot-password', '/reset-password'];

let wasSignedIn = false;

/** Lets a later 401 be explained as an expired session. */
export function markSignedIn() {
    wasSignedIn = true;
}

export function refreshCsrf() {
    return axios.get('/sanctum/csrf-cookie', { withCredentials: true });
}

api.interceptors.response.use(
    (response) => response,
    async (error) => {
        const { config, response } = error;

        // The CSRF token expired, for example after a long idle time: renew it and retry once.
        if (response?.status === 419 && config && !config.csrfRetried) {
            await refreshCsrf();
            return api({ ...config, csrfRetried: true });
        }

        if (response?.status === 401 && !PUBLIC_PAGES.includes(window.location.pathname)) {
            // A full page load, so nothing personal stays in memory. "replace" keeps the
            // private page out of the Back button.
            window.location.replace(wasSignedIn ? '/login?expired=1' : '/login');
        }

        return Promise.reject(error);
    }
);

export default api;
