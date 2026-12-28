import { useCallback, useEffect, useState } from 'react';
import {
    Alert,
    Badge,
    Button,
    Card,
    Col,
    Form,
    Row,
    Spinner,
    Table,
} from 'react-bootstrap';
import api from '../api/client';
import ConfirmModal from '../components/ConfirmModal';
import ClassificationBadge from '../components/payroll/ClassificationBadge';
import PayslipModal from '../components/payroll/PayslipModal';
import StatutorySettingsModal from '../components/payroll/StatutorySettingsModal';
import AdjustmentsManager from '../components/payroll/AdjustmentsManager';
import { useAuth } from '../context/AuthContext';
import PageHeader from '../components/ui/PageHeader';
import { MONTHS } from '../utils/attendance';
import { downloadBlob, formatINR } from '../utils/format';

const now = new Date();
const YEARS = Array.from({ length: 5 }, (_, i) => now.getFullYear() - 3 + i);

export default function Payroll() {
    const { can } = useAuth();
    const [runs, setRuns] = useState([]);
    const [loading, setLoading] = useState(true);
    const [alert, setAlert] = useState({ type: '', message: '' });
    const [warnings, setWarnings] = useState([]);

    const [month, setMonth] = useState(now.getMonth() + 1);
    const [year, setYear] = useState(now.getFullYear());
    const [generating, setGenerating] = useState(false);

    const [openRun, setOpenRun] = useState(null);
    const [runDetail, setRunDetail] = useState(null);
    const [detailLoading, setDetailLoading] = useState(false);

    const [payslipId, setPayslipId] = useState(null);
    const [lockTarget, setLockTarget] = useState(null);
    const [deleteTarget, setDeleteTarget] = useState(null);
    const [processing, setProcessing] = useState(false);
    const [showSettings, setShowSettings] = useState(false);
    const [showAdjustments, setShowAdjustments] = useState(false);

    const isFrozen = (r) => ['demo', 'unverified'].includes(r.classification?.label);
    const monthLocked = runs.some((r) => r.month === month && r.year === year && (r.status === 'locked' || isFrozen(r)));

    const loadRuns = useCallback(async () => {
        setLoading(true);
        try {
            const { data } = await api.get('/payroll/runs');
            setRuns(data.data);
        } catch {
            setAlert({ type: 'danger', message: 'Failed to load payroll runs.' });
        } finally {
            setLoading(false);
        }
    }, []);

    useEffect(() => { loadRuns(); }, [loadRuns]);

    const loadRunDetail = useCallback(async (runId) => {
        setDetailLoading(true);
        try {
            const { data } = await api.get(`/payroll/runs/${runId}`);
            setRunDetail(data.data);
        } finally {
            setDetailLoading(false);
        }
    }, []);

    useEffect(() => {
        if (openRun) loadRunDetail(openRun);
        else setRunDetail(null);
    }, [openRun, loadRunDetail]);

    const generate = async () => {
        setGenerating(true);
        setWarnings([]);
        setAlert({ type: '', message: '' });
        try {
            const { data } = await api.post('/payroll/runs', { month, year });
            let msg = data.message;
            if (data.skipped?.length) {
                msg += ` Skipped (no salary structure): ${data.skipped.join(', ')}.`;
            }
            setAlert({ type: 'success', message: msg });
            setWarnings(data.warnings || []);
            await loadRuns();
            setOpenRun(data.run.id);
        } catch (err) {
            setAlert({ type: 'danger', message: err.response?.data?.message || 'Generation failed.' });
        } finally {
            setGenerating(false);
        }
    };

    const doLock = async () => {
        if (!lockTarget) return;
        setProcessing(true);
        try {
            await api.post(`/payroll/runs/${lockTarget.id}/lock`);
            setAlert({ type: 'success', message: `Payroll for ${MONTHS[lockTarget.month - 1]} ${lockTarget.year} locked.` });
            setLockTarget(null);
            await loadRuns();
            if (openRun === lockTarget.id) loadRunDetail(lockTarget.id);
        } catch (err) {
            setAlert({ type: 'danger', message: err.response?.data?.message || 'Lock failed.' });
            setLockTarget(null);
        } finally {
            setProcessing(false);
        }
    };

    const doDelete = async () => {
        if (!deleteTarget) return;
        setProcessing(true);
        try {
            await api.delete(`/payroll/runs/${deleteTarget.id}`);
            setAlert({ type: 'success', message: 'Draft payroll deleted.' });
            if (openRun === deleteTarget.id) setOpenRun(null);
            setDeleteTarget(null);
            loadRuns();
        } catch (err) {
            setAlert({ type: 'danger', message: err.response?.data?.message || 'Delete failed.' });
            setDeleteTarget(null);
        } finally {
            setProcessing(false);
        }
    };

    const downloadBankAdvice = async (run) => {
        try {
            await downloadBlob(api, `/payroll/runs/${run.id}/bank-advice`, `bank-advice-${MONTHS[run.month - 1]}-${run.year}.xlsx`);
        } catch {
            setAlert({ type: 'danger', message: 'Failed to download bank advice.' });
        }
    };

    return (
        <div>
            <PageHeader
                title="Payroll"
                crumbs={[{ label: 'Dashboard', to: '/dashboard' }, { label: 'Payroll' }]}
                actions={<Button variant="light" className="border" onClick={() => setShowSettings(true)}>Statutory Settings</Button>}
            />

            {alert.message && (
                <Alert variant={alert.type} dismissible onClose={() => setAlert({ type: '', message: '' })}>
                    {alert.message}
                </Alert>
            )}

            {warnings.length > 0 && (
                <Alert variant="warning" dismissible onClose={() => setWarnings([])}>
                    <div className="fw-semibold">Check before locking</div>
                    <ul className="mb-0">{warnings.map((w) => <li key={w}>{w}</li>)}</ul>
                </Alert>
            )}

            <Card className="border-0 shadow-sm mb-3">
                <Card.Body className="d-flex flex-wrap align-items-end gap-3">
                    <div>
                        <Form.Label className="small text-muted mb-1">Month</Form.Label>
                        <Form.Select value={month} onChange={(e) => setMonth(Number(e.target.value))} style={{ width: 160 }}>
                            {MONTHS.map((m, i) => <option key={m} value={i + 1}>{m}</option>)}
                        </Form.Select>
                    </div>
                    <div>
                        <Form.Label className="small text-muted mb-1">Year</Form.Label>
                        <Form.Select value={year} onChange={(e) => setYear(Number(e.target.value))} style={{ width: 120 }}>
                            {YEARS.map((y) => <option key={y} value={y}>{y}</option>)}
                        </Form.Select>
                    </div>
                    <Button variant="primary" onClick={generate} disabled={generating || monthLocked || !can('payroll.create')}>
                        {generating ? 'Generating...' : 'Generate Payroll'}
                    </Button>
                    <Button variant="outline-primary" onClick={() => setShowAdjustments((v) => !v)}>
                        {showAdjustments ? 'Hide' : 'Bonus / Adjustments'}
                    </Button>
                    <span className="text-muted small ms-auto">
                        {monthLocked
                            ? 'This month is locked and read-only.'
                            : "Re-running a draft month recalculates it. Locked months are read-only."}
                    </span>
                </Card.Body>
            </Card>

            {showAdjustments && (
                <Card className="border-0 shadow-sm mb-3">
                    <Card.Body>
                        <AdjustmentsManager
                            month={month}
                            year={year}
                            locked={monthLocked || !can('payroll.edit')}
                            onChanged={() => { /* adjustments apply on next generate */ }}
                        />
                    </Card.Body>
                </Card>
            )}

            <Card className="border-0 shadow-sm mb-3">
                <Card.Header className="bg-white fw-medium">Payroll Runs</Card.Header>
                <Card.Body className="p-0">
                    {loading ? (
                        <div className="text-center py-5"><Spinner animation="border" /></div>
                    ) : runs.length === 0 ? (
                        <p className="text-muted text-center py-5 mb-0">No payroll runs yet.</p>
                    ) : (
                        <Table responsive hover className="mb-0 align-middle">
                            <thead className="table-light">
                                <tr>
                                    <th>Period</th>
                                    <th>Status</th>
                                    <th className="text-end">Payslips</th>
                                    <th className="text-end">Total Net</th>
                                    <th>Generated By</th>
                                    <th className="text-end">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                {runs.map((r) => (
                                    <tr key={r.id} className={openRun === r.id ? 'table-active' : ''}>
                                        <td className="fw-medium">{MONTHS[r.month - 1]} {r.year}</td>
                                        <td>
                                            <Badge bg={r.status === 'locked' ? 'success' : 'warning'}>{r.status}</Badge>
                                            <ClassificationBadge classification={r.classification} />
                                        </td>
                                        <td className="text-end">{r.payslips_count}</td>
                                        <td className="text-end">{formatINR(r.total_net)}</td>
                                        <td className="text-muted">{r.generated_by?.name || '—'}</td>
                                        <td className="text-end">
                                            <Button size="sm" variant="outline-primary" className="me-2" onClick={() => setOpenRun(r.id)}>
                                                View
                                            </Button>
                                            {r.status === 'locked' && !isFrozen(r) && can('payroll.export') && (
                                                <Button size="sm" variant="outline-dark" className="me-2" onClick={() => downloadBankAdvice(r)}>
                                                    Bank Advice
                                                </Button>
                                            )}
                                            {r.status === 'draft' && !isFrozen(r) && (
                                                <>
                                                    {can('payroll.lock') && (
                                                        <Button size="sm" variant="outline-success" className="me-2" onClick={() => setLockTarget(r)}>
                                                            Lock
                                                        </Button>
                                                    )}
                                                    {can('payroll.delete') && (
                                                        <Button size="sm" variant="outline-danger" onClick={() => setDeleteTarget(r)}>
                                                            Delete
                                                        </Button>
                                                    )}
                                                </>
                                            )}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </Table>
                    )}
                </Card.Body>
            </Card>

            {openRun && (
                <Card className="border-0 shadow-sm">
                    <Card.Header className="bg-white fw-medium d-flex justify-content-between align-items-center">
                        <span>
                            Payslips {runDetail ? `— ${MONTHS[runDetail.month - 1]} ${runDetail.year}` : ''}
                            <ClassificationBadge classification={runDetail?.classification} />
                        </span>
                        <Button size="sm" variant="link" onClick={() => setOpenRun(null)}>Close</Button>
                    </Card.Header>
                    <Card.Body className="p-0">
                        {detailLoading || !runDetail ? (
                            <div className="text-center py-4"><Spinner animation="border" /></div>
                        ) : (
                            <Table responsive hover className="mb-0 align-middle">
                                <thead className="table-light">
                                    <tr>
                                        <th>Code</th>
                                        <th>Employee</th>
                                        <th className="text-end">Gross</th>
                                        <th className="text-end">LOP</th>
                                        <th className="text-end">Deductions</th>
                                        <th className="text-end">Net Pay</th>
                                        <th className="text-end">Payslip</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {runDetail.payslips.map((p) => (
                                        <tr key={p.id}>
                                            <td>{p.employee?.employee_code}</td>
                                            <td>{p.employee?.first_name} {p.employee?.last_name}</td>
                                            <td className="text-end">{formatINR(p.gross_earnings)}</td>
                                            <td className="text-end text-danger">
                                                {Number(p.lop_amount) > 0 ? formatINR(p.lop_amount) : '—'}
                                                {Number(p.not_employed_days) > 0 && (
                                                    <div className="small text-muted">{Number(p.not_employed_days)} d not employed: {formatINR(p.not_employed_amount)}</div>
                                                )}
                                            </td>
                                            <td className="text-end">{formatINR(p.fixed_deductions)}</td>
                                            <td className="text-end fw-semibold">{formatINR(p.net_pay)}</td>
                                            <td className="text-end">
                                                <Button size="sm" variant="outline-secondary" onClick={() => setPayslipId(p.id)}>
                                                    View
                                                </Button>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </Table>
                        )}
                    </Card.Body>
                </Card>
            )}

            {payslipId && <PayslipModal payslipId={payslipId} onClose={() => setPayslipId(null)} />}

            <StatutorySettingsModal show={showSettings} onClose={() => setShowSettings(false)} />


            <ConfirmModal
                show={!!lockTarget}
                title="Lock Payroll"
                message={`Lock payroll for ${lockTarget ? MONTHS[lockTarget.month - 1] : ''} ${lockTarget?.year}? Payslips become visible to employees and the run can no longer be edited.`}
                confirmLabel="Lock"
                confirmVariant="success"
                loading={processing}
                onConfirm={doLock}
                onCancel={() => setLockTarget(null)}
            />

            <ConfirmModal
                show={!!deleteTarget}
                title="Delete Draft Payroll"
                message={`Delete the draft payroll for ${deleteTarget ? MONTHS[deleteTarget.month - 1] : ''} ${deleteTarget?.year}?`}
                confirmLabel="Delete"
                loading={processing}
                onConfirm={doDelete}
                onCancel={() => setDeleteTarget(null)}
            />
        </div>
    );
}
