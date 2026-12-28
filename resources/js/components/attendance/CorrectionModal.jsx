import { useEffect, useState } from 'react';
import { Alert, Button, Col, Form, Modal, Row, Spinner, Table } from 'react-bootstrap';
import api from '../../api/client';

const STATUS_OPTIONS = [
    ['present', 'Present'],
    ['absent', 'Absent'],
    ['leave', 'Leave'],
    ['half_day', 'Half Day'],
    ['holiday', 'Holiday'],
    ['wfh', 'Work From Home'],
    ['weekly_off', 'Weekly Off'],
];

export default function CorrectionModal({ dailyId, onClose, onSaved }) {
    const [loading, setLoading] = useState(true);
    const [saving, setSaving] = useState(false);
    const [error, setError] = useState('');
    const [detail, setDetail] = useState(null);
    const [punches, setPunches] = useState([]);
    const [form, setForm] = useState({ check_in: '', check_out: '', check_in_next_day: false, check_out_next_day: false, status: 'present', remarks: '' });

    useEffect(() => {
        if (!dailyId) return;
        setLoading(true);
        api.get(`/attendance/daily/${dailyId}`)
            .then(({ data }) => {
                setDetail(data.data);
                setPunches(data.punches);
                const date = data.data.attendance_date.substring(0, 10);
                const nextDay = (time) => !!time && time.substring(0, 10) > date;
                setForm({
                    check_in_next_day: nextDay(data.data.check_in),
                    check_out_next_day: nextDay(data.data.check_out),
                    check_in: data.data.check_in ? data.data.check_in.substring(11, 16) : '',
                    check_out: data.data.check_out ? data.data.check_out.substring(11, 16) : '',
                    status: data.data.status,
                    remarks: '',
                });
            })
            .catch(() => setError('Failed to load record.'))
            .finally(() => setLoading(false));
    }, [dailyId]);

    const handleSave = async (e) => {
        e.preventDefault();
        setSaving(true);
        setError('');
        try {
            await api.put(`/attendance/daily/${dailyId}`, form);
            onSaved();
        } catch (err) {
            setError(err.response?.data?.message
                || Object.values(err.response?.data?.errors || {}).flat().join(' ')
                || 'Save failed.');
        } finally {
            setSaving(false);
        }
    };

    return (
        <Modal show={!!dailyId} onHide={onClose} centered>
            <Form onSubmit={handleSave}>
                <Modal.Header closeButton>
                    <Modal.Title>
                        Correct Attendance
                        {detail && (
                            <div className="fs-6 text-muted">
                                {detail.employee?.first_name} {detail.employee?.last_name} —{' '}
                                {detail.attendance_date?.substring(0, 10)}
                            </div>
                        )}
                    </Modal.Title>
                </Modal.Header>
                <Modal.Body>
                    {error && <Alert variant="danger">{error}</Alert>}
                    {loading ? (
                        <div className="text-center py-4"><Spinner animation="border" /></div>
                    ) : (
                        <>
                            <Row className="g-3 mb-3">
                                <Col xs={6}>
                                    <Form.Label>Check In</Form.Label>
                                    <Form.Control
                                        type="time"
                                        value={form.check_in}
                                        onChange={(e) => setForm({ ...form, check_in: e.target.value })}
                                    />
                                    <NextDay field="check_in_next_day" form={form} setForm={setForm} />
                                </Col>
                                <Col xs={6}>
                                    <Form.Label>Check Out</Form.Label>
                                    <Form.Control
                                        type="time"
                                        value={form.check_out}
                                        onChange={(e) => setForm({ ...form, check_out: e.target.value })}
                                    />
                                    <NextDay field="check_out_next_day" form={form} setForm={setForm} />
                                </Col>
                                <Col xs={12}>
                                    <Form.Label>Status</Form.Label>
                                    <Form.Select
                                        value={form.status}
                                        onChange={(e) => setForm({ ...form, status: e.target.value })}
                                    >
                                        {STATUS_OPTIONS.map(([v, l]) => (
                                            <option key={v} value={v}>{l}</option>
                                        ))}
                                    </Form.Select>
                                </Col>
                                <Col xs={12}>
                                    <Form.Label htmlFor="correction-reason">Reason for the correction</Form.Label>
                                    <Form.Control
                                        id="correction-reason"
                                        as="textarea"
                                        required
                                        minLength={3}
                                        maxLength={500}
                                        rows={2}
                                        value={form.remarks}
                                        onChange={(e) => setForm({ ...form, remarks: e.target.value })}
                                    />
                                </Col>
                            </Row>

                            {punches.length > 0 && (
                                <>
                                    {detail?.remarks && <p className="small text-muted">Current note: {detail.remarks}</p>}
                                    <h6 className="text-muted">Raw punches ({punches.length})</h6>
                                    <Table size="sm" className="mb-0">
                                        <tbody>
                                            {punches.map((p) => (
                                                <tr key={p.id}>
                                                    <td>{p.punch_datetime.substring(11, 19)}{p.punch_datetime.substring(0, 10) > detail.attendance_date.substring(0, 10) && ' (+1 day)'}</td>
                                                    <td className="text-muted small">{p.source_label}{p.device_serial && ` ${p.device_serial}`}</td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </Table>
                                </>
                            )}
                        </>
                    )}
                </Modal.Body>
                <Modal.Footer>
                    <Button variant="secondary" onClick={onClose} disabled={saving}>Cancel</Button>
                    <Button type="submit" variant="primary" disabled={saving || loading}>
                        {saving ? 'Saving...' : 'Save Correction'}
                    </Button>
                </Modal.Footer>
            </Form>
        </Modal>
    );
}

/** The time was after midnight, at the end of a shift that began on this day. */
function NextDay({ field, form, setForm }) {
    return (
        <Form.Check
            type="checkbox" id={field} className="small mt-1" label="Next day"
            checked={form[field]} onChange={(e) => setForm({ ...form, [field]: e.target.checked })}
        />
    );
}
