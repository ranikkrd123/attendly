import { useCallback, useEffect, useState } from 'react';
import { Alert, Button, Card, Form, Spinner } from 'react-bootstrap';
import { CashStack, Download, FileEarmarkPdf } from 'react-bootstrap-icons';
import api from '../api/client';
import PayslipModal from '../components/payroll/PayslipModal';
import PageHeader from '../components/ui/PageHeader';
import { Empty, errorMessage, LoadError, Loading } from '../components/ui/States';
import { MONTHS } from '../utils/attendance';
import { openFile, saveFile } from '../utils/files';
import { formatINR } from '../utils/format';

const deductions = (p) => Number(p.fixed_deductions) + Number(p.lop_amount) + Number(p.not_employed_amount || 0);
const fileName = (p) => `payslip-${p.year}-${String(p.month).padStart(2, '0')}.pdf`;

export default function MyPayslips() {
    const [payslips, setPayslips] = useState(null);
    const [error, setError] = useState('');
    const [fileError, setFileError] = useState('');
    const [year, setYear] = useState('');
    const [openId, setOpenId] = useState(null);
    const [busy, setBusy] = useState('');

    const load = useCallback(() => {
        setError('');
        api.get('/payslips/my')
            .then(({ data }) => setPayslips(data.data))
            .catch((err) => setError(errorMessage(err, 'Your payslips could not be loaded.')));
    }, []);

    useEffect(load, [load]);

    const getFile = async (kind, payslip) => {
        setBusy(`${kind}-${payslip.id}`);
        setFileError('');
        try {
            await (kind === 'open' ? openFile : saveFile)(`/payslips/${payslip.id}/pdf`, fileName(payslip));
        } catch {
            setFileError('The payslip could not be opened. Please try again.');
        } finally {
            setBusy('');
        }
    };

    const years = [...new Set((payslips || []).map((p) => p.year))];
    const shown = (payslips || []).filter((p) => !year || p.year === Number(year));

    return (
        <div className="employee-page">
            <PageHeader
                title="Salary"
                actions={years.length > 1 && (
                    <Form.Select value={year} onChange={(e) => setYear(e.target.value)} aria-label="Year">
                        <option value="">All years</option>
                        {years.map((y) => <option key={y} value={y}>{y}</option>)}
                    </Form.Select>
                )}
            />

            {fileError && <Alert variant="danger" dismissible onClose={() => setFileError('')}>{fileError}</Alert>}
            {error && <LoadError message={error} onRetry={load} />}
            {!error && !payslips && <Loading />}
            {payslips?.length === 0 && (
                <Empty icon={<CashStack />} title="No payslips yet">They appear here once payroll is finalised.</Empty>
            )}

            <div className="card-grid">
                {shown.map((p) => (
                    <Card key={p.id} className="data-card">
                        <Card.Body>
                            <div className="d-flex justify-content-between align-items-start mb-3">
                                <h2 className="h6 fw-semibold mb-0">{MONTHS[p.month - 1]} {p.year}</h2>
                                <div className="text-end">
                                    <div className="small text-muted">Net pay</div>
                                    <div className="fs-5 fw-bold text-primary">{formatINR(p.net_pay)}</div>
                                </div>
                            </div>
                            <div className="line-item small"><span className="text-muted">Gross earnings</span><span>{formatINR(p.gross_earnings)}</span></div>
                            <div className="line-item small"><span className="text-muted">Deductions</span><span>{formatINR(deductions(p))}</span></div>
                            <div className="line-item small"><span className="text-muted">Paid days</span><span>{Number(p.payable_days)} of {p.days_in_month}</span></div>
                            <div className="action-row mt-3">
                                <Button onClick={() => setOpenId(p.id)}>View breakdown</Button>
                                <Button variant="outline-primary" disabled={!!busy} onClick={() => getFile('open', p)}>
                                    {busy === `open-${p.id}` ? <Spinner size="sm" /> : <><FileEarmarkPdf className="me-1" />Open PDF</>}
                                </Button>
                                <Button variant="outline-primary" disabled={!!busy} onClick={() => getFile('save', p)}>
                                    {busy === `save-${p.id}` ? <Spinner size="sm" /> : <><Download className="me-1" />Download</>}
                                </Button>
                            </div>
                        </Card.Body>
                    </Card>
                ))}
            </div>

            {openId && <PayslipModal payslipId={openId} onClose={() => setOpenId(null)} />}
        </div>
    );
}
