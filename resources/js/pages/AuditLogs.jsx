import { useEffect, useState } from 'react';
import { Alert, Button, Card, Col, Form, Row, Spinner, Table } from 'react-bootstrap';
import api from '../api/client';
import PageHeader from '../components/ui/PageHeader';
import Paginator from '../components/ui/Paginator';

const emptyFilters = { action: '', from: '', to: '' };

const show = (value) => (value === null || value === undefined ? '—' : typeof value === 'object' ? JSON.stringify(value) : String(value));

function Changes({ log }) {
    const keys = [...new Set([...Object.keys(log.old_values || {}), ...Object.keys(log.new_values || {})])];

    if (keys.length === 0) return <span className="text-muted">—</span>;

    return (
        <details>
            <summary>{keys.length} field(s)</summary>
            {keys.map((key) => (
                <div key={key} className="small text-break">
                    <strong>{key}</strong>: {log.old_values && <>{show(log.old_values[key])} → </>}{show(log.new_values?.[key])}
                </div>
            ))}
        </details>
    );
}

export default function AuditLogs() {
    const [filters, setFilters] = useState(emptyFilters);
    const [applied, setApplied] = useState(emptyFilters);
    const [page, setPage] = useState(1);
    const [perPage, setPerPage] = useState(25);
    const [data, setData] = useState(null);
    const [error, setError] = useState('');

    useEffect(() => {
        let active = true;
        const params = { ...Object.fromEntries(Object.entries(applied).filter(([, v]) => v)), page, per_page: perPage };
        api.get('/audit-logs', { params })
            .then((res) => { if (active) { setData(res.data); setError(''); } })
            .catch((err) => { if (active) setError(err.response?.data?.message || 'Failed to load the audit log.'); });
        return () => { active = false; };
    }, [applied, page, perPage]);

    const apply = (e) => {
        e.preventDefault();
        setPage(1);
        setApplied(filters);
    };

    return (
        <div>
            <PageHeader title="Audit Log" crumbs={[{ label: 'Dashboard', to: '/dashboard' }, { label: 'Audit Log' }]} />

            {error && <Alert variant="danger">{error}</Alert>}

            <Card className="filter-card mb-3">
                <Card.Body>
                    <Form onSubmit={apply}>
                        <Row className="g-2 align-items-end">
                            <Col md={4}>
                                <Form.Label htmlFor="audit-action">Action starts with</Form.Label>
                                <Form.Control id="audit-action" placeholder="e.g. payroll or leave.approved" value={filters.action}
                                    onChange={(e) => setFilters({ ...filters, action: e.target.value })} />
                            </Col>
                            <Col md={3}>
                                <Form.Label htmlFor="audit-from">From</Form.Label>
                                <Form.Control id="audit-from" type="date" value={filters.from} onChange={(e) => setFilters({ ...filters, from: e.target.value })} />
                            </Col>
                            <Col md={3}>
                                <Form.Label htmlFor="audit-to">To</Form.Label>
                                <Form.Control id="audit-to" type="date" value={filters.to} onChange={(e) => setFilters({ ...filters, to: e.target.value })} />
                            </Col>
                            <Col md={2}><Button type="submit" className="w-100">Filter</Button></Col>
                        </Row>
                    </Form>
                </Card.Body>
            </Card>

            <Card className="data-card">
                {!data ? (
                    <div className="text-center py-5"><Spinner animation="border" /></div>
                ) : data.data.length === 0 ? (
                    <p className="text-muted text-center py-5 mb-0">No entries found.</p>
                ) : (
                    <>
                        <Table responsive className="mb-0 align-middle">
                            <thead>
                                <tr><th>When</th><th>Who</th><th>Action</th><th>Record</th><th>Changes</th><th>Reason</th></tr>
                            </thead>
                            <tbody>
                                {data.data.map((log) => (
                                    <tr key={log.id}>
                                        <td className="text-nowrap">{new Date(log.created_at).toLocaleString('en-IN', { timeZone: 'Asia/Kolkata' })}</td>
                                        <td>{log.actor_name || '—'}</td>
                                        <td>{log.action}</td>
                                        <td>{log.subject_type ? `${log.subject_type} #${log.subject_id}` : '—'}</td>
                                        <td><Changes log={log} /></td>
                                        <td className="text-break">{log.reason || '—'}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </Table>
                        <Paginator meta={data} onPage={setPage} perPage={perPage} onPerPage={(n) => { setPerPage(n); setPage(1); }} />
                    </>
                )}
            </Card>
        </div>
    );
}
