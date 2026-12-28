import { useCallback, useEffect, useState } from 'react';
import { Alert, Card, Col, Form, Row, Spinner } from 'react-bootstrap';
import {
    Bar,
    BarChart,
    CartesianGrid,
    Cell,
    Legend,
    Pie,
    PieChart,
    ResponsiveContainer,
    Tooltip,
    XAxis,
    YAxis,
} from 'recharts';
import api from '../../api/client';
import { downloadBlob } from '../../utils/format';
import ReportToolbar from './ReportToolbar';
import { LEAVE_STATUS_COLORS, PALETTE, PRIMARY } from './reportColors';

const now = new Date();
const YEARS = Array.from({ length: 5 }, (_, i) => now.getFullYear() - 3 + i);

function Stat({ label, value, variant = 'primary' }) {
    return (
        <Card className="h-100">
            <Card.Body>
                <div className={`text-${variant} text-uppercase small fw-semibold`}>{label}</div>
                <div className="h3 fw-bold mb-0 mt-1">{value}</div>
            </Card.Body>
        </Card>
    );
}

export default function LeaveReport({ departments }) {
    const [year, setYear] = useState(2026);
    const [departmentId, setDepartmentId] = useState('');
    const [data, setData] = useState(null);
    const [loading, setLoading] = useState(false);
    const [exportingExcel, setExportingExcel] = useState(false);
    const [exportingPdf, setExportingPdf] = useState(false);
    const [error, setError] = useState('');

    const filters = { year, ...(departmentId ? { department_id: departmentId } : {}) };

    const params = useCallback(() => {
        const p = { year };
        if (departmentId) p.department_id = departmentId;
        return p;
    }, [year, departmentId]);

    const load = useCallback(async () => {
        setLoading(true);
        setError('');
        try {
            const { data: res } = await api.get('/reports/leave', { params: params() });
            setData(res);
        } catch {
            setError('Failed to load leave report.');
        } finally {
            setLoading(false);
        }
    }, [params]);

    useEffect(() => { load(); }, [load]);

    const applyPreset = (f) => {
        if (f.year) setYear(Number(f.year));
        setDepartmentId(f.department_id ? String(f.department_id) : '');
    };

    const handleExportExcel = async () => {
        setExportingExcel(true);
        try {
            await downloadBlob(api, `/reports/leave/export?${new URLSearchParams(params()).toString()}`,
                `leave-report-${year}.xlsx`);
        } finally {
            setExportingExcel(false);
        }
    };

    const handleExportPdf = async () => {
        setExportingPdf(true);
        try {
            await downloadBlob(api, `/reports/leave/pdf?${new URLSearchParams(params()).toString()}`,
                `leave-report-${year}.pdf`);
        } finally {
            setExportingPdf(false);
        }
    };

    return (
        <div>
            <ReportToolbar
                reportType="leave"
                filters={filters}
                onApplyPreset={applyPreset}
                onExportExcel={handleExportExcel}
                onExportPdf={handleExportPdf}
                canExport={!!data}
                exportingExcel={exportingExcel}
                exportingPdf={exportingPdf}
            >
                <div>
                    <Form.Label className="small text-muted mb-1">Year</Form.Label>
                    <Form.Select value={year} onChange={(e) => setYear(Number(e.target.value))} style={{ width: 110 }}>
                        {YEARS.map((y) => <option key={y} value={y}>{y}</option>)}
                    </Form.Select>
                </div>
                <div>
                    <Form.Label className="small text-muted mb-1">Department</Form.Label>
                    <Form.Select value={departmentId} onChange={(e) => setDepartmentId(e.target.value)} style={{ width: 200 }}>
                        <option value="">All Departments</option>
                        {departments.map((d) => <option key={d.id} value={d.id}>{d.name}</option>)}
                    </Form.Select>
                </div>
            </ReportToolbar>

            {error && <Alert variant="danger">{error}</Alert>}

            {loading || !data ? (
                <div className="text-center py-5"><Spinner animation="border" /></div>
            ) : (
                <>
                    <Row className="g-3 mb-3">
                        <Col md={3} sm={6}><Stat label="Total Requests" value={data.summary.total_requests} /></Col>
                        <Col md={3} sm={6}><Stat label="Approved" value={data.summary.approved} variant="success" /></Col>
                        <Col md={3} sm={6}><Stat label="Pending" value={data.summary.pending} variant="warning" /></Col>
                        <Col md={3} sm={6}><Stat label="Approved Days" value={data.summary.total_days} variant="info" /></Col>
                    </Row>

                    <Row className="g-3 mb-3">
                        <Col lg={4}>
                            <Card className="h-100">
                                <Card.Body>
                                    <h6 className="hrms-card-title mb-3">Request Status</h6>
                                    <ResponsiveContainer width="100%" height={260}>
                                        <PieChart>
                                            <Pie
                                                data={data.by_status_chart}
                                                dataKey="count"
                                                nameKey="status"
                                                cx="50%"
                                                cy="50%"
                                                outerRadius={85}
                                                label
                                            >
                                                {data.by_status_chart.map((entry) => (
                                                    <Cell key={entry.key} fill={LEAVE_STATUS_COLORS[entry.key] || '#9ca3af'} />
                                                ))}
                                            </Pie>
                                            <Tooltip />
                                            <Legend />
                                        </PieChart>
                                    </ResponsiveContainer>
                                </Card.Body>
                            </Card>
                        </Col>
                        <Col lg={4}>
                            <Card className="h-100">
                                <Card.Body>
                                    <h6 className="hrms-card-title mb-3">Leave Days by Type</h6>
                                    {data.by_type.length === 0 ? (
                                        <p className="text-muted text-center py-5 mb-0">No approved leave.</p>
                                    ) : (
                                        <ResponsiveContainer width="100%" height={260}>
                                            <PieChart>
                                                <Pie data={data.by_type} dataKey="days" nameKey="type" cx="50%" cy="50%" outerRadius={85} label>
                                                    {data.by_type.map((entry, i) => (
                                                        <Cell key={entry.type} fill={PALETTE[i % PALETTE.length]} />
                                                    ))}
                                                </Pie>
                                                <Tooltip />
                                            </PieChart>
                                        </ResponsiveContainer>
                                    )}
                                </Card.Body>
                            </Card>
                        </Col>
                        <Col lg={4}>
                            <Card className="h-100">
                                <Card.Body>
                                    <h6 className="hrms-card-title mb-3">Monthly Leave Trend</h6>
                                    <ResponsiveContainer width="100%" height={260}>
                                        <BarChart data={data.monthly_trend}>
                                            <CartesianGrid strokeDasharray="3 3" vertical={false} stroke="#e5e7eb" />
                                            <XAxis dataKey="month" tick={{ fontSize: 10 }} />
                                            <YAxis allowDecimals={false} tick={{ fontSize: 11 }} />
                                            <Tooltip />
                                            <Bar dataKey="days" fill={PRIMARY} name="Leave Days" radius={[4, 4, 0, 0]} />
                                        </BarChart>
                                    </ResponsiveContainer>
                                </Card.Body>
                            </Card>
                        </Col>
                    </Row>

                    <Card className="data-card">
                        <div className="data-toolbar">
                            <h6 className="hrms-card-title">Leave by Employee (Approved)</h6>
                        </div>
                        {data.by_employee.length === 0 ? (
                            <p className="text-muted text-center py-5 mb-0">No approved leave for this period.</p>
                        ) : (
                            <div className="table-responsive">
                                <table className="data-table">
                                    <thead>
                                        <tr>
                                            <th>Code</th><th>Employee</th>
                                            <th className="text-end">Approved Days</th><th className="text-end">Requests</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {data.by_employee.map((r) => (
                                            <tr key={r.employee_code}>
                                                <td className="cell-sub">{r.employee_code}</td>
                                                <td className="cell-primary">{r.name}</td>
                                                <td className="text-end">{r.days}</td>
                                                <td className="text-end">{r.requests}</td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        )}
                    </Card>
                </>
            )}
        </div>
    );
}
