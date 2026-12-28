const MAP = {
    active: { cls: 'status-green', label: 'Active' },
    inactive: { cls: 'status-red', label: 'Inactive' },
    on_leave: { cls: 'status-amber', label: 'On Leave' },
    probation: { cls: 'status-blue', label: 'Probation' },
    pending: { cls: 'status-amber', label: 'Pending' },
    approved: { cls: 'status-green', label: 'Approved' },
    cancelled: { cls: 'status-gray', label: 'Cancelled' },
    rejected: { cls: 'status-red', label: 'Rejected' },
    draft: { cls: 'status-amber', label: 'Draft' },
    locked: { cls: 'status-green', label: 'Locked' },
};

/**
 * Status pill with a colored dot. Pass either a known `status` key or a custom
 * `variant` (green|red|amber|blue|gray) + `label`.
 */
export default function StatusPill({ status, variant, label }) {
    const preset = status ? MAP[status] : null;
    const cls = preset ? preset.cls : `status-${variant || 'gray'}`;
    const text = label || preset?.label || status || '—';

    return (
        <span className={`status-pill ${cls}`}>
            <span className="dot" />
            {text}
        </span>
    );
}
