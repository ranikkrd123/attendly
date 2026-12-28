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
            window.location.href = '/login';
        }

        return Promise.reject(error);
    }
);

export default api;
