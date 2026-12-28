export const FLAG_LABELS = {
    no_location: 'No location',
    low_accuracy: 'Location not precise',
    clock_difference: 'Phone clock differs',
    on_leave: 'On approved leave',
    crossed_midnight: 'Punched out after midnight',
    no_punch_out: 'No Punch Out',
    too_long: 'Too long: Punch Out forgotten?',
    month_locked: 'Payroll already locked',
};

export const PROBLEM_LABELS = {
    denied: 'Permission refused',
    unavailable: 'Location not found',
    timeout: 'Took too long',
    unsupported: 'Not supported by the browser',
};

/** Whether the punches count, in the employee's words. */
export function reviewText(session) {
    if (session.review_status === 'rejected') return 'Not accepted by HR';
    if (session.review_status === 'partial') return 'Punch Out not accepted by HR';
    if (session.review_status === 'pending' && session.flags.includes('no_location')) return 'Waiting for HR to accept';
    if (session.flags.some((f) => ['too_long', 'month_locked'].includes(f))) return 'Punch Out not counted. HR will check';

    return '';
}
