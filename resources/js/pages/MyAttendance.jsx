import { useCallback, useEffect, useMemo, useState } from 'react';
import { Alert, Card, Col, Form, Row, Spinner } from 'react-bootstrap';
import api from '../api/client';
import { MONTHS, STATUS_META, statusMeta } from '../utils/attendance';
import PageHeader from '../components/ui/PageHeader';

export default function MyAttendance() {
    const now = new Date();
    const [month, setMonth] = useState(7);
    const [year, setYear] = useState(2025);
    const [data, setData] = useState(null);
    const [loading, setLoading] = useState(false);
    const [alert, setAlert] = useState({ type: '', message: '' });

    const load = useCallback(async () => {
        setLoading(true);
        setAlert({ type: '', message: '' });
        try {
            const res = await api.get('/attendance/my', { params: { month, year } });
            setData(res.data);
        } catch (err) {
            setAlert({ type: 'danger', message: err.response?.data?.message || 'Failed to load attendance.' });
            setData(null);
        } finally {
            setLoading(false);
        }
    }, [month, year]);

    useEffect(() => { load(); }, [load]);

    const employee = data?.employee;
    const dayNumbers = useMemo(
        () => (data ? Array.from({ length: data.days_in_month }, (_, i) => i + 1) : []),
        [data]
    );
    const years = [2024, 2025, 2026, 2027];

    return (
        <div>
            <PageHeader
                title="My Attendance"
                crumbs={[{ label: 'Dashboard', to: '/dashboard' }, { label: 'My Attendance' }]}
            />

            {alert.message && <Alert variant={alert.type}>{alert.message}</Alert>}

            <Card className="border-0 shadow-sm mb-3">
                <Card.Body>
                    <Row className="g-2 align-items-end">
                        <Col md={4}>
                            <Form.Label className="small text-muted mb-1">Month</Form.Label>
                            <Form.Select value={month} onChange={(e) => setMonth(Number(e.target.value))}>
                                {MONTHS.map((m, i) => <option key={m} value={i + 1}>{m}</option>)}
                            </Form.Select>
                        </Col>
                        <Col md={3}>
                            <Form.Label className="small text-muted mb-1">Year</Form.Label>
                            <Form.Select value={year} onChange={(e) => setYear(Number(e.target.value))}>
                                {years.map((y) => <option key={y} value={y}>{y}</option>)}
                            </Form.Select>
                        </Col>
                    </Row>
                </Card.Body>
            </Card>

            {loading ? (
                <div className="text-center py-5"><Spinner animation="border" /></div>
            ) : employee ? (
                <>
                    <Row className="g-3 mb-3">
                        <Col md={3}><SummaryBox label="Present" value={employee.summary.present} variant="success" /></Col>
                        <Col md={3}><SummaryBox label="Absent" value={employee.summary.absent} variant="danger" /></Col>
                        <Col md={3}><SummaryBox label="Leave" value={employee.summary.leave + employee.summary.half_day} variant="warning" /></Col>
                        <Col md={3}><SummaryBox label="Late days" value={employee.summary.late} variant="secondary" /></Col>
                    </Row>

                    <Card className="border-0 shadow-sm">
                        <Card.Body className="p-0" style={{ overflowX: 'auto' }}>
                            <table className="table table-bordered mb-0 text-center" style={{ fontSize: '0.8rem' }}>
                                <thead className="table-light">
                                    <tr>
                                        {dayNumbers.map((d) => <th key={d} className="p-1" style={{ minWidth: 34 }}>{d}</th>)}
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr>
                                        {dayNumbers.map((d) => {
                                            const cell = employee.days[d];
                                            const meta = statusMeta(cell?.status);
                                            const title = cell?.check_in
                                                ? `${cell.check_in}${cell.check_out ? ' - ' + cell.check_out : ''}`
                                                : meta.label;
                                            return (
                                                <td key={d} title={title} style={{ background: meta.bg, color: meta.color, fontWeight: 600 }}>
                                                    {meta.code}
                                                </td>
                                            );
                                        })}
                                    </tr>
                                </tbody>
                            </table>
                        </Card.Body>
                    </Card>

                    <div className="d-flex flex-wrap gap-3 mt-3">
                        {Object.entries(STATUS_META).map(([key, meta]) => (
                            <span key={key} className="d-inline-flex align-items-center gap-1 small">
                                <span style={{
                                    background: meta.bg, color: meta.color, padding: '0 6px',
                                    borderRadius: 4, fontWeight: 600, minWidth: 26, textAlign: 'center',
                                }}>{meta.code}</span>
                                {meta.label}
                            </span>
                        ))}
                    </div>
                </>
            ) : (
                <p className="text-muted">No attendance data available.</p>
            )}
        </div>
    );
}

function SummaryBox({ label, value, variant }) {
    return (
        <Card className="border-0 shadow-sm">
            <Card.Body className="text-center">
                <div className={`fs-3 fw-bold text-${variant}`}>{value}</div>
                <div className="text-muted">{label}</div>
            </Card.Body>
        </Card>
    );
}
