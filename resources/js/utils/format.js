export function formatINR(value) {
    const n = Number(value || 0);
    return n.toLocaleString('en-IN', {
        style: 'currency',
        currency: 'INR',
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    });
}

export function trimDays(value) {
    const n = Number(value || 0);
    return Number.isInteger(n) ? String(n) : String(n);
}

export async function downloadBlob(api, url, filename) {
    const res = await api.get(url, { responseType: 'blob' });
    const objectUrl = window.URL.createObjectURL(new Blob([res.data]));
    const a = document.createElement('a');
    a.href = objectUrl;
    a.download = filename;
    document.body.appendChild(a);
    a.click();
    a.remove();
    window.URL.revokeObjectURL(objectUrl);
}
