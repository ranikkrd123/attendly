/** First letter(s) of employee name for avatar fallback. */
export function employeeInitials({ name, firstName, lastName } = {}) {
    if (firstName || lastName) {
        const f = (firstName || '').trim()[0] || '';
        const l = (lastName || '').trim()[0] || '';
        const combined = `${f}${l}`.toUpperCase();

        return combined || '?';
    }

    return (name || '')
        .split(' ')
        .filter(Boolean)
        .slice(0, 2)
        .map((part) => part[0])
        .join('')
        .toUpperCase() || '?';
}
