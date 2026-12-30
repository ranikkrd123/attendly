import { useCallback, useEffect, useMemo, useState } from 'react';
import { Alert, Button, Card, Col, Form, Row, Spinner } from 'react-bootstrap';
import DemoDaysNotice from './DemoDaysNotice';
import api from '../../api/client';
import { useAuth } from '../../context/AuthContext';
import { todayString } from '../../utils/dates';
import { MONTHS, STATUS_META, statusMeta } from '../../utils/attendance';
import CorrectionModal from './CorrectionModal';


export default function AttendanceSheet() {
    const { can, isAdmin } = useAuth();
    const [month, setMonth] = useState(() => Number(todayString().slice(5, 7)));
    const [year, setYear] = useState(() => Number(todayString().slice(0, 4)));
    const [departmentId, setDepartmentId] = useState('');
    const [departments, setDepartments] = useState([]);
    const [sheet, setSheet] = useState(null);
    const [loading, setLoading] = useState(false);
    const [alert, setAlert] = useState({ type: '', message: '' });
    const [correctionId, setCorrectionId] = useState(null);
    const [exporting, setExporting] = useState(false);

    useEffect(() => {
        api.get('/employees/form-data')
            .then(({ data }) => setDepartments(data.departments))
            .catch(() => {});
    }, []);

    const loadSheet = useCallback(async () => {
        setLoading(true);
        setAlert({ type: '', message: '' });
        try {
            const params = { month, year };
            if (departmentId) params.department_id = departmentId;
            const { data } = await api.get('/attendance/sheet', { params });
            setSheet(data);
        } catch {
            setAlert({ type: 'danger', message: 'Failed to load attendance sheet.' });
        } finally {
            setLoading(false);
        }
    }, [month, year, departmentId]);

    useEffect(() => {
        loadSheet();
    }, [loadSheet]);

    const dayNumbers = useMemo(
        () => (sheet ? Array.from({ length: sheet.days_in_month }, (_, i) => i + 1) : []),
        [sheet]
    );

    const canEdit = isAdmin && can('attendance.edit') && !sheet?.is_locked;

    const openCell = async (employeeId, day, cell) => {
        const date = `${year}-${String(month).padStart(2, '0')}-${String(day).padStart(2, '0')}`;
        if (!canEdit || cell?.status === 'not_employed' || date > todayString()) return;

        if (cell?.daily_id) {
            setCorrectionId(cell.daily_id);
            return;
        }
        try {
            const { data } = await api.post('/attendance/daily/ensure', { employee_id: employeeId, date });
            setCorrectionId(data.data.id);
        } catch (err) {
            setAlert({ type: 'danger', message: err.response?.data?.message || 'Could not open that day for editing.' });
        }
    };

    const handleExport = async () => {
        setExporting(true);
        try {
            const params = { month, year };
            if (departmentId) params.department_id = departmentId;
            const res = await api.get('/attendance/export', { params, responseType: 'blob' });
            const url = window.URL.createObjectURL(new Blob([res.data]));
            const a = document.createElement('a');
            a.href = url;
            a.download = `attendance-${year}-${String(month).padStart(2, '0')}.xlsx`;
            a.click();
            window.URL.revokeObjectURL(url);
        } catch {
            setAlert({ type: 'danger', message: 'Export failed.' });
        } finally {
            setExporting(false);
        }
    };

    const years = [2024, 2025, 2026, 2027];

    return (
        <div>
            {alert.message && (
                <Alert variant={alert.type} dismissible onClose={() => setAlert({ type: '', message: '' })}>
                    {alert.message}
                </Alert>
            )}

            <Card className="border-0 shadow-sm mb-3">
                <Card.Body>
                    <Row className="g-2 align-items-end">
                        <Col md={3}>
                            <Form.Label className="small text-muted mb-1">Month</Form.Label>
                            <Form.Select value={month} onChange={(e) => setMonth(Number(e.target.value))}>
                                {MONTHS.map((m, i) => <option key={m} value={i + 1}>{m}</option>)}
                            </Form.Select>
                        </Col>
                        <Col md={2}>
                            <Form.Label className="small text-muted mb-1">Year</Form.Label>
                            <Form.Select value={year} onChange={(e) => setYear(Number(e.target.value))}>
                                {years.map((y) => <option key={y} value={y}>{y}</option>)}
                            </Form.Select>
                        </Col>
                        <Col md={4}>
                            <Form.Label className="small text-muted mb-1">Department</Form.Label>
                            <Form.Select value={departmentId} onChange={(e) => setDepartmentId(e.target.value)}>
                                <option value="">All Departments</option>
                                {departments.map((d) => <option key={d.id} value={d.id}>{d.name}</option>)}
                            </Form.Select>
                        </Col>
                        <Col md={3} className="text-md-end">
                            {can('attendance.export') && (
                                <Button variant="outline-success" onClick={handleExport} disabled={exporting || !sheet}>
                                    {exporting ? 'Exporting...' : 'Export Excel'}
                                </Button>
                            )}
                        </Col>
                    </Row>
                </Card.Body>
            </Card>

            {sheet?.is_locked && (
                <Alert variant="info">Payroll for this month is locked, so attendance cannot be changed.</Alert>
            )}

            <DemoDaysNotice count={sheet?.demo_days_excluded} />

            <div className="attendance-legend mb-3">
                {Object.entries(STATUS_META).map(([key, meta]) => (
                    <span key={key} className="attendance-legend-item">
                        <span className="attendance-legend-swatch" style={{ background: meta.bg, color: meta.color }}>{meta.code}</span>
                        {meta.label}
                    </span>
                ))}
            </div>

            <Card className="data-card">
                <Card.Body className="p-0 attendance-sheet-wrap">
                    {loading ? (
                        <div className="text-center py-5"><Spinner animation="border" /></div>
                    ) : !sheet || sheet.employees.length === 0 ? (
                        <p className="text-muted text-center py-5 mb-0">No active employees found.</p>
                    ) : (
                        <table className="attendance-sheet-table table mb-0">
                            <thead>
                                <tr>
                                    <th className="sticky-col">Employee</th>
                                    {dayNumbers.map((d) => {
                                        const date = new Date(year, month - 1, d);
                                        const weekend = date.getDay() === 0 || date.getDay() === 6;
                                        return (
                                            <th key={d} className={`text-center p-1${weekend ? ' attendance-weekend' : ''}`}>
                                                {d}
                                            </th>
                                        );
                                    })}
                                    <th className="text-center">P</th>
                                    <th className="text-center">A</th>
                                </tr>
                            </thead>
                            <tbody>
                                {sheet.employees.map((emp) => (
                                    <tr key={emp.employee_id}>
                                        <td className="sticky-col">
                                            <div className="fw-medium">{emp.name}</div>
                                            <div className="text-muted" style={{ fontSize: '0.7rem' }}>
                                                {emp.employee_code} · {emp.shift || 'No shift'}
                                            </div>
                                        </td>
                                        {dayNumbers.map((d) => {
                                            const cell = emp.days[d];
                                            const meta = statusMeta(cell?.status);
                                            const title = cell?.check_in
                                                ? `${cell.check_in}${cell.check_in_next_day ? ' (+1 day)' : ''}${cell.check_out ? ' - ' + cell.check_out + (cell.check_out_next_day ? ' (+1 day)' : '') : ' (no checkout)'}${cell.late_minutes ? ' · late ' + cell.late_minutes + 'm' : ''}`
                                                : meta.label;
                                            return (
                                                <td
                                                    key={d}
                                                    className="text-center p-0"
                                                    title={title}
                                                    onClick={() => openCell(emp.employee_id, d, cell)}
                                                    style={{
                                                        background: meta.bg,
                                                        color: meta.color,
                                                        cursor: canEdit ? 'pointer' : 'default',
                                                        fontWeight: 600,
                                                        position: 'relative',
                                                    }}
                                                >
                                                    {meta.code}
                                                    {cell?.late_minutes > 0 && (
                                                        <span style={{
                                                            position: 'absolute', top: 0, right: 1,
                                                            fontSize: '0.5rem', color: '#dc2626',
                                                        }}>•</span>
                                                    )}
                                                    {cell?.is_corrected && (
                                                        <span style={{
                                                            position: 'absolute', bottom: 0, right: 1,
                                                            fontSize: '0.5rem', color: '#0d6efd',
                                                        }}>✎</span>
                                                    )}
                                                </td>
                                            );
                                        })}
                                        <td className="text-center fw-bold text-success">{emp.summary.present}</td>
                                        <td className="text-center fw-bold text-danger">{emp.summary.absent}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    )}
                </Card.Body>
            </Card>

            <CorrectionModal
                dailyId={correctionId}
                onClose={() => setCorrectionId(null)}
                onSaved={() => { setCorrectionId(null); loadSheet(); }}
            />
        </div>
    );
}
