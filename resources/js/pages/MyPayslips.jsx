import { useCallback, useEffect, useState } from 'react';
import { Alert, Button, Card, Spinner, Table } from 'react-bootstrap';
import api from '../api/client';
import PayslipModal from '../components/payroll/PayslipModal';
import { MONTHS } from '../utils/attendance';
import { formatINR, downloadBlob } from '../utils/format';
import PageHeader from '../components/ui/PageHeader';

export default function MyPayslips() {
    const [payslips, setPayslips] = useState([]);
    const [loading, setLoading] = useState(true);
    const [alert, setAlert] = useState({ type: '', message: '' });
    const [payslipId, setPayslipId] = useState(null);
    const [downloadingId, setDownloadingId] = useState(null);

    const load = useCallback(async () => {
        setLoading(true);
        try {
            const { data } = await api.get('/payslips/my');
            setPayslips(data.data);
        } catch (err) {
            setAlert({ type: 'danger', message: err.response?.data?.message || 'Failed to load payslips.' });
        } finally {
            setLoading(false);
        }
    }, []);

    useEffect(() => { load(); }, [load]);

    const handleDownload = async (p) => {
        setDownloadingId(p.id);
        try {
            const name = `payslip-${p.year}-${String(p.month).padStart(2, '0')}.pdf`;
            await downloadBlob(api, `/payslips/${p.id}/pdf`, name);
        } catch {
            setAlert({ type: 'danger', message: 'Download failed.' });
        } finally {
            setDownloadingId(null);
        }
    };

    return (
        <div>
            <PageHeader
                title="My Payslips"
                crumbs={[{ label: 'Dashboard', to: '/dashboard' }, { label: 'My Payslips' }]}
            />

            {alert.message && (
                <Alert variant={alert.type} dismissible onClose={() => setAlert({ type: '', message: '' })}>
                    {alert.message}
                </Alert>
            )}

            <Card className="border-0 shadow-sm">
                <Card.Body className="p-0">
                    {loading ? (
                        <div className="text-center py-5"><Spinner animation="border" /></div>
                    ) : payslips.length === 0 ? (
                        <p className="text-muted text-center py-5 mb-0">
                            No payslips available yet. They appear here once payroll is finalised.
                        </p>
                    ) : (
                        <Table responsive hover className="mb-0 align-middle">
                            <thead className="table-light">
                                <tr>
                                    <th>Period</th>
                                    <th className="text-end">Gross</th>
                                    <th className="text-end">Deductions</th>
                                    <th className="text-end">Net Pay</th>
                                    <th className="text-end">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                {payslips.map((p) => (
                                    <tr key={p.id}>
                                        <td className="fw-medium">{MONTHS[p.month - 1]} {p.year}</td>
                                        <td className="text-end">{formatINR(p.gross_earnings)}</td>
                                        <td className="text-end">
                                            {formatINR(Number(p.fixed_deductions) + Number(p.lop_amount) + Number(p.not_employed_amount || 0))}
                                        </td>
                                        <td className="text-end fw-semibold">{formatINR(p.net_pay)}</td>
                                        <td className="text-end">
                                            <Button size="sm" variant="outline-primary" className="me-2" onClick={() => setPayslipId(p.id)}>
                                                View
                                            </Button>
                                            <Button
                                                size="sm"
                                                variant="outline-secondary"
                                                onClick={() => handleDownload(p)}
                                                disabled={downloadingId === p.id}
                                            >
                                                {downloadingId === p.id ? 'Preparing...' : 'PDF'}
                                            </Button>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </Table>
                    )}
                </Card.Body>
            </Card>

            {payslipId && <PayslipModal payslipId={payslipId} onClose={() => setPayslipId(null)} />}
        </div>
    );
}
