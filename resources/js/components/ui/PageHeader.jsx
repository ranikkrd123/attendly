import { Link } from 'react-router-dom';
import { ChevronRight } from 'react-bootstrap-icons';

/**
 * Standard page header: title + breadcrumb + optional right-side actions.
 * crumbs: [{ label, to? }] — last one is rendered as the current page.
 */
export default function PageHeader({ title, crumbs = [], actions = null }) {
    return (
        <div className="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
            <div>
                <h1 className="page-title">{title}</h1>
                {crumbs.length > 0 && (
                    <nav className="page-breadcrumb">
                        {crumbs.map((c, i) => {
                            const isLast = i === crumbs.length - 1;
                            return (
                                <span key={i} className="d-flex align-items-center gap-1">
                                    {isLast || !c.to
                                        ? <span className="current">{c.label}</span>
                                        : <Link to={c.to}>{c.label}</Link>}
                                    {!isLast && <ChevronRight size={11} />}
                                </span>
                            );
                        })}
                    </nav>
                )}
            </div>
            {actions && <div className="d-flex gap-2 flex-wrap">{actions}</div>}
        </div>
    );
}
