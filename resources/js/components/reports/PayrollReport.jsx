import { useCallback, useEffect, useState } from 'react';
import { Alert, Badge, Card, Col, Form, Row, Spinner } from 'react-bootstrap';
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
import { formatINR, downloadBlob } from '../../utils/format';
import ReportToolbar from './ReportToolbar';
import ClassificationBadge from '../payroll/ClassificationBadge';
import { PALETTE, PRIMARY } from './reportColors';

const now = new Date();
const YEARS = Array.from({ length: 5 }, (_, i) => now.getFullYear() - 3 + i);

function Stat({ label, value, variant = 'primary' }) {
    return (
        <Card className="h-100">
            <Card.Body>
                <div className={`text-${variant} text-uppercase small fw-semibold`}>{label}</div>
                <div className="h4 fw-bold mb-0 mt-1">{value}</div>
            </Card.Body>
        </Card>
    );
}

export default function PayrollReport() {
    const [month, setMonth] = useState(7);
    const [year, setYear] = useState(2026);
    const [data, setData] = useState(null);
    const [loading, setLoading] = useState(false);
    const [exportingExcel, setExportingExcel] = useState(false);
    const [exportingPdf, setExportingPdf] = useState(false);
    const [error, setError] = useState('');

    const filters = { month, year };

    const load = useCallback(async () => {
        setLoading(true);
        setError('');
        try {
            const { data: res } = await api.get('/reports/payroll', { params: { month, year } });
            setData(res);
        } catch {
            setError('Failed to load payroll report.');
        } finally {
            setLoading(false);
        }
    }, [month, year]);

    useEffect(() => { load(); }, [load]);

    const applyPreset = (f) => {
        if (f.month) setMonth(Number(f.month));
        if (f.year) setYear(Number(f.year));
    };

    const handleExportExcel = async () => {
        setExportingExcel(true);
        try {
            await downloadBlob(api, `/reports/payroll/export?month=${month}&year=${year}`,
                `payroll-report-${year}-${String(month).padStart(2, '0')}.xlsx`);
        } finally {
            setExportingExcel(false);
        }
    };

    const handleExportPdf = async () => {
        setExportingPdf(true);
        try {
            await downloadBlob(api, `/reports/payroll/pdf?month=${month}&year=${year}`,
                `payroll-report-${year}-${String(month).padStart(2, '0')}.pdf`);
        } finally {
            setExportingPdf(false);
        }
    };

    return (
        <div>
            <ReportToolbar
                reportType="payroll"
                filters={filters}
                onApplyPreset={applyPreset}
                onExportExcel={handleExportExcel}
                onExportPdf={handleExportPdf}
                canExport={!!data?.has_run}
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
            </ReportToolbar>

            {error && <Alert variant="danger">{error}</Alert>}

            {loading || !data ? (
                <div className="text-center py-5"><Spinner animation="border" /></div>
            ) : !data.has_run ? (
                <Alert variant="info">
                    {data.is_demo
                        ? `${MONTHS[month - 1]} ${year} holds demonstration payroll, which is left out of reports. You can still open it from the Payroll page.`
                        : `No payroll run exists for ${MONTHS[month - 1]} ${year}. Generate it from the Payroll page first.`}
                </Alert>
            ) : (
                <>
                    <div className="mb-3">
                        <Badge bg={data.status === 'locked' ? 'success' : 'warning'}>{data.status}</Badge>
                        <ClassificationBadge classification={data.classification && { label: data.classification }} />
                    </div>
                    <Row className="g-3 mb-3">
                        <Col md={3} sm={6}><Stat label="Headcount" value={data.summary.headcount} /></Col>
                        <Col md={3} sm={6}><Stat label="Total Gross" value={formatINR(data.summary.total_gross)} variant="success" /></Col>
                        <Col md={3} sm={6}><Stat label="Total Deductions" value={formatINR(data.summary.total_deductions)} variant="danger" /></Col>
                        <Col md={3} sm={6}><Stat label="Total Net Pay" value={formatINR(data.summary.total_net)} variant="primary" /></Col>
                    </Row>

                    <Row className="g-3 mb-3">
                        <Col lg={5}>
                            <Card className="h-100">
                                <Card.Body>
                                    <h6 className="hrms-card-title mb-3">Deduction Breakdown</h6>
                                    {data.deduction_breakdown?.length === 0 ? (
                                        <p className="text-muted text-center py-5 mb-0">No deductions.</p>
                                    ) : (
                                        <ResponsiveContainer width="100%" height={280}>
                                            <PieChart>
                                                <Pie
                                                    data={data.deduction_breakdown}
                                                    dataKey="amount"
                                                    nameKey="label"
                                                    cx="50%"
                                                    cy="50%"
                                                    outerRadius={95}
                                                    label={({ label, percent }) => `${label} ${(percent * 100).toFixed(0)}%`}
                                                >
                                                    {data.deduction_breakdown.map((entry, i) => (
                                                        <Cell key={entry.label} fill={PALETTE[i % PALETTE.length]} />
                                                    ))}
                                                </Pie>
                                                <Tooltip formatter={(v) => formatINR(v)} />
                                            </PieChart>
                                        </ResponsiveContainer>
                                    )}
                                </Card.Body>
                            </Card>
                        </Col>
                        <Col lg={7}>
                            <Card className="h-100">
                                <Card.Body>
                                    <h6 className="hrms-card-title mb-3">Cost by Department</h6>
                                    <ResponsiveContainer width="100%" height={280}>
                                        <BarChart data={data.by_department}>
                                            <CartesianGrid strokeDasharray="3 3" vertical={false} stroke="#e5e7eb" />
                                            <XAxis dataKey="department" tick={{ fontSize: 10 }} />
                                            <YAxis tick={{ fontSize: 11 }} />
                                            <Tooltip formatter={(v) => formatINR(v)} />
                                            <Legend />
                                            <Bar dataKey="gross" fill={PRIMARY} name="Gross" radius={[4, 4, 0, 0]} />
                                            <Bar dataKey="net" fill={PALETTE[1]} name="Net" radius={[4, 4, 0, 0]} />
                                        </BarChart>
                                    </ResponsiveContainer>
                                </Card.Body>
                            </Card>
                        </Col>
                    </Row>

                    <Card className="data-card">
                        <div className="data-toolbar">
                            <h6 className="hrms-card-title">Per-Employee Payroll</h6>
                        </div>
                        <div className="table-responsive">
                            <table className="data-table">
                                <thead>
                                    <tr>
                                        <th>Code</th><th>Name</th><th>Department</th>
                                        <th className="text-end">Gross</th><th className="text-end">LOP</th>
                                        <th className="text-end">Not Employed</th>
                                        <th className="text-end">Deductions</th><th className="text-end">Net Pay</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {data.per_employee.map((r) => (
                                        <tr key={r.employee_code}>
                                            <td className="cell-sub">{r.employee_code}</td>
                                            <td className="cell-primary">{r.name}</td>
                                            <td className="cell-sub">{r.department}</td>
                                            <td className="text-end">{formatINR(r.gross)}</td>
                                            <td className="text-end text-danger">{r.lop > 0 ? formatINR(r.lop) : '—'}</td>
                                            <td className="text-end">{r.not_employed > 0 ? formatINR(r.not_employed) : '—'}</td>
                                            <td className="text-end">{formatINR(r.deductions)}</td>
                                            <td className="text-end fw-semibold">{formatINR(r.net)}</td>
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
