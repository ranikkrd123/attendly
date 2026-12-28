import { useEffect, useState } from 'react';
import { Alert, Badge, Button, Col, Modal, Row, Spinner, Table } from 'react-bootstrap';
import api from '../../api/client';
import { saveFile } from '../../utils/files';
import { formatINR } from '../../utils/format';
import { MONTHS } from '../../utils/attendance';
import ClassificationBadge from './ClassificationBadge';

export default function PayslipModal({ payslipId, onClose }) {
    const [data, setData] = useState(null);
    const [loading, setLoading] = useState(true);
    const [downloading, setDownloading] = useState(false);
    const [error, setError] = useState('');

    useEffect(() => {
        let active = true;
        (async () => {
            setLoading(true);
            try {
                const res = await api.get(`/payslips/${payslipId}`);
                if (active) setData(res.data.data);
            } catch {
                if (active) setError('The payslip could not be loaded.');
            } finally {
                if (active) setLoading(false);
            }
        })();
        return () => { active = false; };
    }, [payslipId]);

    const handlePdf = async () => {
        setDownloading(true);
        setError('');
        try {
            const emp = data.employee;
            const name = `payslip-${emp.employee_code}-${data.year}-${String(data.month).padStart(2, '0')}.pdf`;
            await saveFile(`/payslips/${payslipId}/pdf`, name);
        } catch {
            setError('The PDF could not be downloaded.');
        } finally {
            setDownloading(false);
        }
    };

    const emp = data?.employee;

    return (
        <Modal show onHide={onClose} size="lg" centered scrollable fullscreen="sm-down">
            <Modal.Header closeButton>
                <Modal.Title>
                    Payslip {data ? `— ${MONTHS[data.month - 1]} ${data.year}` : ''}
                </Modal.Title>
            </Modal.Header>
            <Modal.Body>
                {error && <Alert variant="danger">{error}</Alert>}
                {loading || !data ? (
                    loading && <div className="text-center py-4"><Spinner animation="border" /></div>
                ) : (
                    <>
                        <Row className="mb-3">
                            <Col md={6}>
                                <div className="fw-semibold fs-5">
                                    {emp.first_name} {emp.last_name}
                                </div>
                                <div className="text-muted small">
                                    {emp.employee_code} · {emp.department?.name || '—'} · {emp.designation?.name || '—'}
                                </div>
                            </Col>
                            <Col md={6} className="text-md-end">
                                <Badge bg={data.payroll_run?.status === 'locked' ? 'success' : 'warning'}>
                                    {data.payroll_run?.status}
                                </Badge>
                                <ClassificationBadge classification={data.payroll_run?.classification} />
                            </Col>
                        </Row>

                        <Row className="g-3">
                            <Col md={6}>
                                <Table size="sm" bordered className="mb-0">
                                    <thead className="table-success">
                                        <tr><th>Earnings</th><th className="text-end">Amount</th></tr>
                                    </thead>
                                    <tbody>
                                        {(data.earnings || []).map((e, i) => (
                                            <tr key={i}>
                                                <td>
                                                    {e.name}
                                                    {e.type === 'bonus' && <Badge bg="info" className="ms-2">Bonus</Badge>}
                                                </td>
                                                <td className="text-end">{formatINR(e.amount)}</td>
                                            </tr>
                                        ))}
                                        <tr className="fw-semibold"><td>Gross</td><td className="text-end">{formatINR(data.gross_earnings)}</td></tr>
                                    </tbody>
                                </Table>
                            </Col>
                            <Col md={6}>
                                <Table size="sm" bordered className="mb-0">
                                    <thead className="table-danger">
                                        <tr><th>Deductions</th><th className="text-end">Amount</th></tr>
                                    </thead>
                                    <tbody>
                                        {(data.deductions || []).map((d, i) => (
                                            <tr key={i}>
                                                <td>
                                                    {d.name}
                                                    {d.type === 'statutory' && <Badge bg="secondary" className="ms-2">Statutory</Badge>}
                                                    {d.type === 'other' && <Badge bg="warning" text="dark" className="ms-2">One-off</Badge>}
                                                </td>
                                                <td className="text-end">{formatINR(d.amount)}</td>
                                            </tr>
                                        ))}
                                        {Number(data.lop_amount) > 0 && (
                                            <tr>
                                                <td>Loss of Pay ({data.lop_days} d)</td>
                                                <td className="text-end">{formatINR(data.lop_amount)}</td>
                                            </tr>
                                        )}
                                        {Number(data.not_employed_amount) > 0 && (
                                            <tr>
                                                <td>Before joining / after exit ({Number(data.not_employed_days)} d)</td>
                                                <td className="text-end">{formatINR(data.not_employed_amount)}</td>
                                            </tr>
                                        )}
                                        <tr className="fw-semibold">
                                            <td>Total</td>
                                            <td className="text-end">{formatINR(Number(data.fixed_deductions) + Number(data.lop_amount) + Number(data.not_employed_amount || 0))}</td>
                                        </tr>
                                    </tbody>
                                </Table>
                            </Col>
                        </Row>

                        <div className="d-flex flex-wrap gap-2 justify-content-between align-items-center mt-3 p-3 bg-light rounded">
                            <span className="text-muted">
                                Payable {data.payable_days}/{data.days_in_month} days · Present {data.present_days} ·
                                Absent {data.absent_days} · Unpaid leave {data.unpaid_leave_days}
                            </span>
                            <span className="fs-5 fw-bold text-primary">Net: {formatINR(data.net_pay)}</span>
                        </div>
                    </>
                )}
            </Modal.Body>
            <Modal.Footer>
                <Button variant="secondary" onClick={onClose}>Close</Button>
                <Button variant="primary" onClick={handlePdf} disabled={!data || downloading}>
                    {downloading ? 'Preparing...' : 'Download PDF'}
                </Button>
            </Modal.Footer>
        </Modal>
    );
}
