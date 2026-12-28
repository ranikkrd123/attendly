import api from '../api/client';

const cache = new Map();
const inflight = new Map();

export function getEmployeePhotoUrl(employeeId) {
    if (!employeeId) {
        return Promise.reject(new Error('Missing employee id'));
    }

    const key = String(employeeId);

    if (cache.has(key)) {
        return Promise.resolve(cache.get(key));
    }

    if (inflight.has(key)) {
        return inflight.get(key);
    }

    const promise = api.get(`/employees/${employeeId}/profile-photo`, { responseType: 'blob' })
        .then(({ data }) => {
            const url = URL.createObjectURL(data);
            cache.set(key, url);
            inflight.delete(key);
            return url;
        })
        .catch((err) => {
            inflight.delete(key);
            throw err;
        });

    inflight.set(key, promise);

    return promise;
}

export function invalidateEmployeePhoto(employeeId) {
    if (!employeeId) return;

    const key = String(employeeId);
    const url = cache.get(key);

    if (url) {
        URL.revokeObjectURL(url);
    }

    cache.delete(key);
    inflight.delete(key);
}
