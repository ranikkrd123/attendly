import { useCallback, useEffect, useState } from 'react';
import {
    Alert,
    Badge,
    Button,
    Card,
    Col,
    Form,
    Modal,
    Row,
    Spinner,
} from 'react-bootstrap';
import { Link } from 'react-router-dom';
import api from '../api/client';
import ConfirmModal from '../components/ConfirmModal';
import PageHeader from '../components/ui/PageHeader';
import StatusPill from '../components/ui/StatusPill';
import { useNotifications } from '../context/NotificationContext';

const FILTERS = ['all', 'pending', 'approved', 'rejected', 'cancelled'];

const emptyForm = {
    leave_type_id: '',
    from_date: '',
    to_date: '',
    is_half_day: false,
    half_day_type: 'first_half',
    reason: '',
    exception_requested: false,
};

function formatRange(from, to, isHalf, halfType) {
    const f = new Date(from).toLocaleDateString('en-IN', { day: '2-digit', month: 'short', year: 'numeric' });
    if (isHalf) {
        const label = halfType === 'first_half' ? '1st half' : '2nd half';
        return `${f} (${label})`;
    }
    if (from === to) return f;
    const t = new Date(to).toLocaleDateString('en-IN', { day: '2-digit', month: 'short', year: 'numeric' });
    return `${f} → ${t}`;
}

export default function MyLeave() {
    const { pollNow } = useNotifications();
    const [balances, setBalances] = useState([]);
    const [requests, setRequests] = useState([]);
    const [leaveTypes, setLeaveTypes] = useState([]);
    const [profile, setProfile] = useState(null);
    const [loading, setLoading] = useState(true);
    const [alert, setAlert] = useState({ type: '', message: '' });
    const [showModal, setShowModal] = useState(false);
    const [form, setForm] = useState(emptyForm);
    const [saving, setSaving] = useState(false);
    const [formError, setFormError] = useState('');
    const [cancelTarget, setCancelTarget] = useState(null);
    const [cancelling, setCancelling] = useState(false);
    const [filter, setFilter] = useState('all');
    const shownRequests = requests.filter((r) => filter === 'all' || r.status === filter);

    const load = useCallback(async () => {
        setLoading(true);
        try {
            const [{ data: mine }, { data: types }] = await Promise.all([
                api.get('/leave/my'),
                api.get('/leave-types'),
            ]);
            setBalances(mine.balances || []);
            setRequests(mine.requests || []);
            setProfile(mine.profile || null);
            setLeaveTypes((types.data || []).filter((t) => t.is_active));
        } catch (err) {
            setAlert({
                type: 'danger',
                message: err.response?.data?.message || 'Failed to load leave data.',
            });
        } finally {
            setLoading(false);
        }
    }, []);

    useEffect(() => { load(); }, [load]);

    const leaveBlocked = profile?.leave_blocked;
    const canApplyLeave = profile?.can_apply_leave !== false;

    const openApply = () => {
        if (leaveBlocked) {
            setAlert({
                type: 'warning',
                message: profile.leave_blocked_message || 'Complete your profile before applying for leave.',
            });
            return;
        }
        setForm({ ...emptyForm, leave_type_id: leaveTypes[0]?.id || '' });
        setFormError('');
        setShowModal(true);
    };

    const setHalfDay = (checked) => {
        setForm((prev) => ({
            ...prev,
            is_half_day: checked,
            to_date: checked ? prev.from_date : prev.to_date,
        }));
    };

    const handleSubmit = async (e) => {
        e.preventDefault();
        setSaving(true);
        setFormError('');
        try {
            const payload = {
                ...form,
                to_date: form.is_half_day ? form.from_date : form.to_date,
            };
            await api.post('/leave/requests', payload);
            setAlert({ type: 'success', message: 'Leave request submitted. Admins will be notified.' });
            setShowModal(false);
            load();
            window.setTimeout(() => pollNow(), 500);
        } catch (err) {
            const msg = err.response?.data?.message
                || Object.values(err.response?.data?.errors || {}).flat().join(' ')
                || 'Submit failed.';
            setFormError(msg);
        } finally {
            setSaving(false);
        }
    };

    const cancelRequest = async () => {
        setCancelling(true);
        try {
            await api.post(`/leave/requests/${cancelTarget.id}/cancel`);
            setAlert({ type: 'success', message: 'Leave request cancelled.' });
            load();
        } catch (err) {
            setAlert({ type: 'danger', message: err.response?.data?.message || 'Cancel failed.' });
        } finally {
            setCancelTarget(null);
            setCancelling(false);
        }
    };

    if (loading) {
        return <div className="text-center py-5"><Spinner animation="border" /></div>;
    }

    return (
        <div className="employee-page">
            <PageHeader
                title="Leave"
                actions={(
                    <Button
                        variant="primary"
                        onClick={openApply}
                        disabled={leaveTypes.length === 0 || !canApplyLeave}
                        title={leaveBlocked ? profile?.leave_blocked_message : undefined}
                    >
                        Apply for Leave
                    </Button>
                )}
            />

            {alert.message && (
                <Alert variant={alert.type} dismissible onClose={() => setAlert({ type: '', message: '' })}>
                    {alert.message}
                </Alert>
            )}

            {leaveBlocked && (
                <Alert variant="warning" className="mb-4">
                    <strong>Profile incomplete ({profile?.percent ?? 0}%):</strong>{' '}
                    {profile?.leave_blocked_message || 'Complete your employee profile before applying for leave.'}
                    {' '}
                    <Link to="/my-profile" className="alert-link">Go to My Profile</Link>
                </Alert>
            )}

            <Row className="g-3 mb-4">
                {balances.map((b) => {
                    const remaining = Number(b.total_days) - Number(b.used_days);
                    return (
                        <Col xs={6} key={b.id} md={3} sm={6}>
                            <Card className="border-0 shadow-sm h-100">
                                <Card.Body>
                                    <div className="d-flex justify-content-between align-items-start">
                                        <span className="text-muted small text-uppercase">
                                            {b.leave_type?.code}
                                        </span>
                                        <Badge bg={b.leave_type?.is_paid ? 'success' : 'secondary'}>
                                            {b.leave_type?.is_paid ? 'Paid' : 'Unpaid'}
                                        </Badge>
                                    </div>
                                    <h3 className="mb-0 mt-2">{remaining}</h3>
                                    <small className="text-muted">
                                        of {b.total_days} left ({b.used_days} used)
                                    </small>
                                    <div className="mt-1 small">{b.leave_type?.name}</div>
                                </Card.Body>
                            </Card>
                        </Col>
                    );
                })}
                {balances.length === 0 && (
                    <Col xs={12}>
                        <p className="text-muted">No leave balances allocated yet.</p>
                    </Col>
                )}
            </Row>

            <Card className="border-0 shadow-sm">
                <Card.Header className="bg-white d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <span className="fw-medium">My requests</span>
                    {requests.length > 0 && (
                        <Form.Select size="sm" className="w-auto" value={filter} onChange={(e) => setFilter(e.target.value)} aria-label="Show requests">
                            {FILTERS.map((f) => <option key={f} value={f}>{f[0].toUpperCase() + f.slice(1)}</option>)}
                        </Form.Select>
                    )}
                </Card.Header>
                <Card.Body className="p-0">
                    {requests.length === 0 ? (
                        <p className="text-muted text-center py-5 mb-0">No leave requests yet.</p>
                    ) : (
                        <div>
                            {shownRequests.length === 0 && <p className="text-muted text-center py-4 mb-0">No {filter} requests.</p>}
                            {shownRequests.map((r) => (
                                <div className="request-row" key={r.id}>
                                    <div className="flex-grow-1 min-w-0">
                                        <div className="fw-semibold">{r.leave_type?.name || r.leave_type?.code}</div>
                                        <div className="small">
                                            {formatRange(r.from_date, r.to_date, r.is_half_day, r.half_day_type)} · {Number(r.days)} day{Number(r.days) === 1 ? '' : 's'}
                                        </div>
                                        {r.reason && <div className="small text-muted text-break">{r.reason}</div>}
                                        {(r.cancel_reason || r.admin_remarks) && (
                                            <div className="small text-muted text-break">Remarks: {r.cancel_reason || r.admin_remarks}</div>
                                        )}
                                    </div>
                                    <div className="text-end flex-shrink-0">
                                        <StatusPill status={r.status} />
                                        {r.status === 'pending' && (
                                            <div className="mt-2">
                                                <Button size="sm" variant="outline-danger" onClick={() => setCancelTarget(r)}>Cancel</Button>
                                            </div>
                                        )}
                                    </div>
                                </div>
                            ))}
                        </div>
                    )}
                </Card.Body>
            </Card>

            <Modal show={showModal} onHide={() => setShowModal(false)} centered fullscreen="sm-down">
                <Form onSubmit={handleSubmit}>
                    <Modal.Header closeButton>
                        <Modal.Title>Apply for Leave</Modal.Title>
                    </Modal.Header>
                    <Modal.Body>
                        {formError && <Alert variant="danger">{formError}</Alert>}
                        <Row className="g-3">
                            <Col xs={12}>
                                <Form.Group>
                                    <Form.Label>Leave Type</Form.Label>
                                    <Form.Select
                                        value={form.leave_type_id}
                                        onChange={(e) => setForm({ ...form, leave_type_id: e.target.value })}
                                        required
                                    >
                                        {leaveTypes.map((t) => (
                                            <option key={t.id} value={t.id}>{t.name} ({t.code})</option>
                                        ))}
                                    </Form.Select>
                                </Form.Group>
                            </Col>
                            <Col xs={12}>
                                <Form.Check
                                    type="switch"
                                    label="Half day"
                                    checked={form.is_half_day}
                                    onChange={(e) => setHalfDay(e.target.checked)}
                                />
                            </Col>
                            <Col md={form.is_half_day ? 6 : 6}>
                                <Form.Group>
                                    <Form.Label>From date</Form.Label>
                                    <Form.Control
                                        type="date"
                                        value={form.from_date}
                                        onChange={(e) => setForm({
                                            ...form,
                                            from_date: e.target.value,
                                            to_date: form.is_half_day ? e.target.value : form.to_date,
                                        })}
                                        required
                                    />
                                </Form.Group>
                            </Col>
                            {form.is_half_day ? (
                                <Col md={6}>
                                    <Form.Group>
                                        <Form.Label>Half</Form.Label>
                                        <Form.Select
                                            value={form.half_day_type}
                                            onChange={(e) => setForm({ ...form, half_day_type: e.target.value })}
                                        >
                                            <option value="first_half">First half</option>
                                            <option value="second_half">Second half</option>
                                        </Form.Select>
                                    </Form.Group>
                                </Col>
                            ) : (
                                <Col md={6}>
                                    <Form.Group>
                                        <Form.Label>To date</Form.Label>
                                        <Form.Control
                                            type="date"
                                            value={form.to_date}
                                            min={form.from_date}
                                            onChange={(e) => setForm({ ...form, to_date: e.target.value })}
                                            required
                                        />
                                    </Form.Group>
                                </Col>
                            )}
                            <Col xs={12}>
                                <Form.Group>
                                    <Form.Label>Reason</Form.Label>
                                    <Form.Control
                                        as="textarea"
                                        rows={2}
                                        value={form.reason}
                                        onChange={(e) => setForm({ ...form, reason: e.target.value })}
                                    />
                                </Form.Group>
                            </Col>
                            <Col xs={12}>
                                <Form.Check
                                    type="checkbox"
                                    id="exception-requested"
                                    label="Ask HR for an exception if this is more than my balance"
                                    checked={form.exception_requested}
                                    onChange={(e) => setForm({ ...form, exception_requested: e.target.checked })}
                                />
                                <Form.Text className="text-muted">Weekly offs and holidays are not counted as leave.</Form.Text>
                            </Col>
                        </Row>
                    </Modal.Body>
                    <Modal.Footer>
                        <Button variant="secondary" onClick={() => setShowModal(false)} disabled={saving}>
                            Cancel
                        </Button>
                        <Button type="submit" variant="primary" disabled={saving}>
                            {saving ? 'Submitting...' : 'Submit Request'}
                        </Button>
                    </Modal.Footer>
                </Form>
            </Modal>

            <ConfirmModal
                show={!!cancelTarget}
                title="Cancel Leave Request"
                message={`Cancel your request for ${cancelTarget?.days} day(s)?`}
                confirmLabel="Cancel Request"
                loading={cancelling}
                onConfirm={cancelRequest}
                onCancel={() => setCancelTarget(null)}
            />
        </div>
    );
}
