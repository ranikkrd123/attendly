import { useCallback, useEffect, useState } from 'react';
import { Alert, Card, Col, Form, Row, Spinner, Table } from 'react-bootstrap';
import DemoDaysNotice from '../attendance/DemoDaysNotice';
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
import { MONTHS } from '../../utils/attendance';
import { downloadBlob } from '../../utils/format';
import ReportToolbar from './ReportToolbar';
import { PRIMARY, STATUS_COLORS } from './reportColors';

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

export default function AttendanceReport({ departments }) {
    const [month, setMonth] = useState(7);
    const [year, setYear] = useState(2026);
    const [departmentId, setDepartmentId] = useState('');
    const [data, setData] = useState(null);
    const [loading, setLoading] = useState(false);
    const [exportingExcel, setExportingExcel] = useState(false);
    const [exportingPdf, setExportingPdf] = useState(false);
    const [error, setError] = useState('');

    const filters = { month, year, ...(departmentId ? { department_id: departmentId } : {}) };

    const params = useCallback(() => {
        const p = { month, year };
        if (departmentId) p.department_id = departmentId;
        return p;
    }, [month, year, departmentId]);

    const load = useCallback(async () => {
        setLoading(true);
        setError('');
        try {
            const { data: res } = await api.get('/reports/attendance', { params: params() });
            setData(res);
        } catch {
            setError('Failed to load attendance report.');
        } finally {
            setLoading(false);
        }
    }, [params]);

    useEffect(() => { load(); }, [load]);

    const applyPreset = (f) => {
        if (f.month) setMonth(Number(f.month));
        if (f.year) setYear(Number(f.year));
        setDepartmentId(f.department_id ? String(f.department_id) : '');
    };

    const handleExportExcel = async () => {
        setExportingExcel(true);
        try {
            await downloadBlob(api, `/reports/attendance/export?${new URLSearchParams(params()).toString()}`,
                `attendance-report-${year}-${String(month).padStart(2, '0')}.xlsx`);
        } finally {
            setExportingExcel(false);
        }
    };

    const handleExportPdf = async () => {
        setExportingPdf(true);
        try {
            await downloadBlob(api, `/reports/attendance/pdf?${new URLSearchParams(params()).toString()}`,
                `attendance-report-${year}-${String(month).padStart(2, '0')}.pdf`);
        } finally {
            setExportingPdf(false);
        }
    };

    const pieData = data
        ? Object.entries(data.status_distribution)
            .filter(([, v]) => v > 0)
            .map(([k, v]) => ({ name: k.replace('_', ' '), value: v, key: k }))
        : [];

    return (
        <div>
            <ReportToolbar
                reportType="attendance"
                filters={filters}
                onApplyPreset={applyPreset}
                onExportExcel={handleExportExcel}
                onExportPdf={handleExportPdf}
                canExport={!!data}
                exportingExcel={exportingExcel}
                exportingPdf={exportingPdf}
            >
                <div>
                    <Form.Label className="small text-muted mb-1">Month</Form.Label>
                    <Form.Select value={month} onChange={(e) => setMonth(Number(e.target.value))} style={{ width: 150 }}>
                        {MONTHS.map((m, i) => <option key={m} value={i + 1}>{m}</option>)}
                    </Form.Select>
                </div>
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
            <DemoDaysNotice count={data?.demo_days_excluded} />

            {loading || !data ? (
                <div className="text-center py-5"><Spinner animation="border" /></div>
            ) : (
                <>
                    <Row className="g-3 mb-3">
                        <Col md={3} sm={6}><Stat label="Employees" value={data.summary.employees} /></Col>
                        <Col md={3} sm={6}><Stat label="Present Days" value={data.summary.total_present} variant="success" /></Col>
                        <Col md={3} sm={6}><Stat label="Absent Days" value={data.summary.total_absent} variant="danger" /></Col>
                        <Col md={3} sm={6}><Stat label="Avg Attendance" value={`${data.summary.avg_attendance_pct}%`} variant="info" /></Col>
                    </Row>

                    <Row className="g-3 mb-3">
                        <Col lg={8}>
                            <Card className="h-100">
                                <Card.Body>
                                    <h6 className="hrms-card-title mb-3">Daily Attendance Trend</h6>
                                    <ResponsiveContainer width="100%" height={280}>
                                        <BarChart data={data.daily_trend}>
                                            <CartesianGrid strokeDasharray="3 3" vertical={false} stroke="#e5e7eb" />
                                            <XAxis dataKey="day" tick={{ fontSize: 11 }} />
                                            <YAxis allowDecimals={false} tick={{ fontSize: 11 }} />
                                            <Tooltip />
                                            <Legend />
                                            <Bar dataKey="present" stackId="a" fill={STATUS_COLORS.present} name="Present" />
                                            <Bar dataKey="leave" stackId="a" fill={STATUS_COLORS.leave} name="Leave" />
                                            <Bar dataKey="absent" stackId="a" fill={STATUS_COLORS.absent} name="Absent" />
                                        </BarChart>
                                    </ResponsiveContainer>
                                </Card.Body>
                            </Card>
                        </Col>
                        <Col lg={4}>
                            <Card className="h-100">
                                <Card.Body>
                                    <h6 className="hrms-card-title mb-3">Status Distribution</h6>
                                    <ResponsiveContainer width="100%" height={280}>
                                        <PieChart>
                                            <Pie data={pieData} dataKey="value" nameKey="name" cx="50%" cy="50%" outerRadius={90} label>
                                                {pieData.map((entry) => (
                                                    <Cell key={entry.key} fill={STATUS_COLORS[entry.key] || '#9ca3af'} />
                                                ))}
                                            </Pie>
                                            <Tooltip />
                                        </PieChart>
                                    </ResponsiveContainer>
                                </Card.Body>
                            </Card>
                        </Col>
                    </Row>

                    <Row className="g-3 mb-3">
                        <Col lg={6}>
                            <Card className="h-100">
                                <Card.Body>
                                    <h6 className="hrms-card-title mb-3">Department-wise Attendance %</h6>
                                    {data.by_department?.length === 0 ? (
                                        <p className="text-muted text-center py-5 mb-0">No data.</p>
                                    ) : (
                                        <ResponsiveContainer width="100%" height={260}>
                                            <BarChart data={data.by_department} layout="vertical" margin={{ left: 20 }}>
                                                <CartesianGrid strokeDasharray="3 3" horizontal={false} stroke="#e5e7eb" />
                                                <XAxis type="number" domain={[0, 100]} tick={{ fontSize: 11 }} unit="%" />
                                                <YAxis type="category" dataKey="department" width={100} tick={{ fontSize: 10 }} />
                                                <Tooltip formatter={(v) => `${v}%`} />
                                                <Bar dataKey="attendance_pct" fill={PRIMARY} name="Attendance %" radius={[0, 4, 4, 0]} />
                                            </BarChart>
                                        </ResponsiveContainer>
                                    )}
                                </Card.Body>
                            </Card>
                        </Col>
                        <Col lg={6}>
                            <Card className="h-100">
                                <Card.Body>
                                    <h6 className="hrms-card-title mb-3">Most Late Arrivals (Top 10)</h6>
                                    {data.late_leaders?.length === 0 ? (
                                        <p className="text-muted text-center py-5 mb-0">No late arrivals this month.</p>
                                    ) : (
                                        <ResponsiveContainer width="100%" height={260}>
                                            <BarChart data={data.late_leaders} layout="vertical" margin={{ left: 20 }}>
                                                <CartesianGrid strokeDasharray="3 3" horizontal={false} stroke="#e5e7eb" />
                                                <XAxis type="number" allowDecimals={false} tick={{ fontSize: 11 }} />
                                                <YAxis type="category" dataKey="name" width={100} tick={{ fontSize: 10 }} />
                                                <Tooltip />
                                                <Bar dataKey="late" fill={STATUS_COLORS.leave} name="Late Days" radius={[0, 4, 4, 0]} />
                                            </BarChart>
                                        </ResponsiveContainer>
                                    )}
                                </Card.Body>
                            </Card>
                        </Col>
                    </Row>

                    <Card className="data-card">
                        <div className="data-toolbar">
                            <h6 className="hrms-card-title">Per-Employee Summary</h6>
                        </div>
                        <div className="table-responsive">
                            <table className="data-table">
                                <thead>
                                    <tr>
                                        <th>Code</th><th>Name</th><th>Department</th>
                                        <th className="text-end">Present</th><th className="text-end">Absent</th>
                                        <th className="text-end">Leave</th><th className="text-end">Late</th>
                                        <th className="text-end">Weekly Off</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {data.per_employee.map((r) => (
                                        <tr key={r.employee_code}>
                                            <td className="cell-sub">{r.employee_code}</td>
                                            <td className="cell-primary">{r.name}</td>
                                            <td className="cell-sub">{r.department || '—'}</td>
                                            <td className="text-end">{r.present}</td>
                                            <td className="text-end">{r.absent}</td>
                                            <td className="text-end">{r.leave}</td>
                                            <td className="text-end">{r.late}</td>
                                            <td className="text-end">{r.weekly_off}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </Card>
                </>
            )}
        </div>
    );
}
