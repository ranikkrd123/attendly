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

/** "17:05" as 5:05 PM. */
export function clock(time) {
    if (!time) return '—';
    const [hours, minutes] = time.split(':').map(Number);

    return `${hours % 12 || 12}:${String(minutes).padStart(2, '0')} ${hours < 12 ? 'AM' : 'PM'}`;
}

/** A time on a shift day. "+1 day" marks a time after midnight. */
export function shiftClock(time, nextDay) {
    return time && nextDay ? `${clock(time)} (+1 day)` : clock(time);
}

/** 545 minutes as 9h 5m. */
export function duration(minutes) {
    if (minutes === null || minutes === undefined) return '—';
    const total = Math.round(Number(minutes));

    return `${Math.floor(total / 60)}h ${total % 60}m`;
}

export function formatDate(date) {
    return date ? new Date(date).toLocaleDateString('en-IN', { day: '2-digit', month: 'short', year: 'numeric' }) : '—';
}

export function timeAgo(date) {
    const seconds = Math.floor((Date.now() - new Date(date).getTime()) / 1000);
    if (seconds < 60) return 'just now';
    if (seconds < 3600) return `${Math.floor(seconds / 60)}m ago`;
    if (seconds < 86400) return `${Math.floor(seconds / 3600)}h ago`;
    if (seconds < 604800) return `${Math.floor(seconds / 86400)}d ago`;

    return formatDate(date);
}
