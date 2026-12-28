import { Link } from 'react-router-dom';

/**
 * Reusable stat card with a colored icon tile, value, label and optional sub text.
 * colorClass: soft-purple | soft-green | soft-red | soft-amber | soft-blue | soft-teal
 */
export default function StatCard({ icon, colorClass = 'soft-blue', label, value, sub, subClass = 'text-muted', to }) {
    const inner = (
        <>
            <div className={`stat-icon ${colorClass}`}>{icon}</div>
            <div className="stat-value mt-3">{value}</div>
            <div className="stat-label">{label}</div>
            {sub && <div className={`small mt-1 ${subClass}`}>{sub}</div>}
        </>
    );
    return to
        ? <Link to={to} className="stat-card">{inner}</Link>
        : <div className="stat-card">{inner}</div>;
}
