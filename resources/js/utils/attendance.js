export const STATUS_META = {
    present: { code: 'P', label: 'Present', bg: '#d1fae5', color: '#065f46' },
    absent: { code: 'A', label: 'Absent', bg: '#fee2e2', color: '#991b1b' },
    leave: { code: 'L', label: 'Leave', bg: '#fef3c7', color: '#92400e' },
    half_day: { code: 'HD', label: 'Half Day', bg: '#ffedd5', color: '#c2410c' },
    holiday: { code: 'H', label: 'Holiday', bg: '#dbeafe', color: '#1e40af' },
    weekly_off: { code: 'WO', label: 'Weekly Off', bg: '#f3f4f6', color: '#374151' },
    wfh: { code: 'WFH', label: 'Work From Home', bg: '#ccfbf1', color: '#0f766e' },
    not_employed: { code: '-', label: 'Not Employed', bg: '#ffffff', color: '#9ca3af' },
    pending: { code: '–', label: 'Pending (today)', bg: '#fef9c3', color: '#854d0e' },
};

export const MONTHS = [
    'January', 'February', 'March', 'April', 'May', 'June',
    'July', 'August', 'September', 'October', 'November', 'December',
];

export function statusMeta(status) {
    return STATUS_META[status] || { code: '', label: '', bg: '#fff', color: '#9ca3af' };
}
