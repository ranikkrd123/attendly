import { ChevronLeft, ChevronRight } from 'react-bootstrap-icons';

function pageWindow(current, last) {
    const pages = [];
    const push = (p) => pages.push(p);

    if (last <= 7) {
        for (let i = 1; i <= last; i++) push(i);
        return pages;
    }

    push(1);
    if (current > 3) push('…');
    for (let i = Math.max(2, current - 1); i <= Math.min(last - 1, current + 1); i++) push(i);
    if (current < last - 2) push('…');
    push(last);
    return pages;
}

/**
 * Pagination footer matching the design: "Showing X to Y of Z entries" + pager
 * + per-page selector.
 */
export default function Paginator({ meta, onPage, perPage, onPerPage, perPageOptions = [10, 15, 25, 50] }) {
    if (!meta) return null;
    const { current_page: current, last_page: last, from, to, total } = meta;

    return (
        <div className="data-footer">
            <div className="text-muted small">
                Showing {from || 0} to {to || 0} of {total || 0} entries
            </div>
            <div className="d-flex align-items-center gap-3">
                <div className="pager">
                    <button type="button" disabled={current <= 1} onClick={() => onPage(current - 1)} title="Previous">
                        <ChevronLeft size={14} />
                    </button>
                    {pageWindow(current, last).map((p, i) => (
                        p === '…'
                            ? <button key={`e${i}`} type="button" disabled>…</button>
                            : (
                                <button
                                    key={p}
                                    type="button"
                                    className={p === current ? 'active' : ''}
                                    onClick={() => onPage(p)}
                                >
                                    {p}
                                </button>
                            )
                    ))}
                    <button type="button" disabled={current >= last} onClick={() => onPage(current + 1)} title="Next">
                        <ChevronRight size={14} />
                    </button>
                </div>
                {onPerPage && (
                    <select
                        className="form-select form-select-sm"
                        style={{ width: 'auto' }}
                        value={perPage}
                        onChange={(e) => onPerPage(Number(e.target.value))}
                    >
                        {perPageOptions.map((n) => <option key={n} value={n}>{n} / page</option>)}
                    </select>
                )}
            </div>
        </div>
    );
}
