import { useCallback, useEffect, useState } from 'react';
import {
    Alert,
    Badge,
    Button,
    Card,
    Col,
    Form,
    Modal,
    Nav,
    Row,
    Spinner,
    Table,
} from 'react-bootstrap';
import api from '../api/client';
import ConfirmModal from '../components/ConfirmModal';
import PageHeader from '../components/ui/PageHeader';
import { useAuth } from '../context/AuthContext';
import { useNotifications } from '../context/NotificationContext';

const STATUS_BADGE = {
    pending: 'warning',
    approved: 'success',
    rejected: 'danger',
    cancelled: 'secondary',
};

function formatRange(from, to, isHalf, halfType) {
    const f = new Date(from).toLocaleDateString('en-IN', { day: '2-digit', month: 'short' });
    if (isHalf) {
        const label = halfType === 'first_half' ? '1st half' : '2nd half';
        return `${f} (${label})`;
    }
    if (from === to) return f;
    const t = new Date(to).toLocaleDateString('en-IN', { day: '2-digit', month: 'short' });
    return `${f} → ${t}`;
}

function Requests() {
    const { can } = useAuth();
    const { pollNow } = useNotifications();
    const canDecide = can('leave.approve');
    const [requests, setRequests] = useState([]);
    const [loading, setLoading] = useState(true);
    const [status, setStatus] = useState('pending');
    const [alert, setAlert] = useState({ type: '', message: '' });
    const [actionTarget, setActionTarget] = useState(null);
    const [processing, setProcessing] = useState(false);
    const [rejectTarget, setRejectTarget] = useState(null);
    const [remarks, setRemarks] = useState('');
    // 'reject' or 'cancel' for rejectTarget
    const [closing, setClosing] = useState('reject');
    const [overrideReason, setOverrideReason] = useState('');
    const [approveError, setApproveError] = useState('');

    const load = useCallback(async () => {
        setLoading(true);
        try {
            const { data } = await api.get('/leave/requests', {
                params: status ? { status } : {},
            });
            setRequests(data.data);
        } catch {
            setAlert({ type: 'danger', message: 'Failed to load leave requests.' });
        } finally {
            setLoading(false);
        }
    }, [status]);

    useEffect(() => { load(); }, [load]);

    const openApprove = (request) => { setActionTarget(request); setOverrideReason(''); setApproveError(''); };
    const openClose = (request, action) => { setRejectTarget(request); setClosing(action); setRemarks(''); };

    const approve = async (e) => {
        e.preventDefault();
        if (!actionTarget) return;
        setProcessing(true);
        try {
            await api.put(`/leave/requests/${actionTarget.id}/approve`, { override_reason: overrideReason || null });
            setAlert({ type: 'success', message: 'Leave approved and attendance updated.' });
            setActionTarget(null);
            load();
            window.setTimeout(() => pollNow(), 500);
        } catch (err) {
            setApproveError(err.response?.data?.message || 'Approve failed.');
        } finally {
            setProcessing(false);
        }
    };

    const reject = async (e) => {
        e.preventDefault();
        if (!rejectTarget) return;
        setProcessing(true);
        try {
            const { data } = closing === 'cancel'
                ? await api.post(`/leave/requests/${rejectTarget.id}/cancel`, { reason: remarks })
                : await api.put(`/leave/requests/${rejectTarget.id}/reject`, { admin_remarks: remarks });
            setAlert({ type: 'success', message: data.message });
            setRejectTarget(null);
            setRemarks('');
            load();
            window.setTimeout(() => pollNow(), 500);
        } catch (err) {
            setAlert({ type: 'danger', message: err.response?.data?.message || 'Could not save.' });
            setRejectTarget(null);
        } finally {
            setProcessing(false);
        }
    };

    return (
        <div>
            {alert.message && (
                <Alert variant={alert.type} dismissible onClose={() => setAlert({ type: '', message: '' })}>
                    {alert.message}
                </Alert>
            )}

            <Card className="border-0 shadow-sm mb-3">
                <Card.Body className="d-flex align-items-center gap-3">
                    <Form.Label className="mb-0 fw-medium">Status</Form.Label>
                    <Form.Select value={status} onChange={(e) => setStatus(e.target.value)} style={{ width: 180 }}>
                        <option value="">All</option>
                        <option value="pending">Pending</option>
                        <option value="approved">Approved</option>
                        <option value="rejected">Rejected</option>
                        <option value="cancelled">Cancelled</option>
                    </Form.Select>
                </Card.Body>
            </Card>

            <Card className="border-0 shadow-sm">
                <Card.Body className="p-0">
                    {loading ? (
                        <div className="text-center py-5"><Spinner animation="border" /></div>
                    ) : requests.length === 0 ? (
                        <p className="text-muted text-center py-5 mb-0">No leave requests found.</p>
                    ) : (
                        <Table responsive hover className="mb-0 align-middle">
                            <thead className="table-light">
                                <tr>
                                    <th>Employee</th>
                                    <th>Type</th>
                                    <th>Period</th>
                                    <th>Days</th>
                                    <th>Reason</th>
                                    <th>Status</th>
                                    <th className="text-end">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                {requests.map((r) => (
                                    <tr key={r.id}>
                                        <td>
                                            <div className="fw-medium">
                                                {r.employee?.first_name} {r.employee?.last_name}
                                            </div>
                                            <small className="text-muted">{r.employee?.employee_code}</small>
                                        </td>
                                        <td>{r.leave_type?.code || r.leave_type?.name}</td>
                                        <td>{formatRange(r.from_date, r.to_date, r.is_half_day, r.half_day_type)}</td>
                                        <td>
                                            {r.days}
                                            {r.exception_requested && <Badge bg="info" className="ms-2">Over balance</Badge>}
                                        </td>
                                        <td className="text-muted" style={{ maxWidth: 220 }}>
                                            {r.reason || '—'}
                                        </td>
                                        <td>
                                            <Badge bg={STATUS_BADGE[r.status]}>{r.status}</Badge>
                                        </td>
                                        <td className="text-end">
                                            {canDecide && r.status === 'pending' ? (
                                                <>
                                                    <Button
                                                        variant="outline-success"
                                                        size="sm"
                                                        className="me-2"
                                                        onClick={() => openApprove(r)}
                                                    >
                                                        Approve
                                                    </Button>
                                                    <Button
                                                        variant="outline-danger"
                                                        size="sm"
                                                        onClick={() => openClose(r, 'reject')}
                                                    >
                                                        Reject
                                                    </Button>
                                                </>
                                            ) : (
                                                <>
                                                    <small className="text-muted">
                                                        {r.approver?.name ? `by ${r.approver.name}` : '—'}
                                                    </small>
                                                    {canDecide && r.status === 'approved' && (
                                                        <Button
                                                            variant="outline-danger"
                                                            size="sm"
                                                            className="ms-2"
                                                            onClick={() => openClose(r, 'cancel')}
                                                        >
                                                            Cancel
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

            <Modal show={!!actionTarget} onHide={() => setActionTarget(null)} centered>
                <Form onSubmit={approve}>
                    <Modal.Header closeButton>
                        <Modal.Title>Approve Leave</Modal.Title>
                    </Modal.Header>
                    <Modal.Body>
                        <p>
                            Approve {actionTarget?.days} day(s) leave for {actionTarget?.employee?.first_name}?
                            The attendance sheet will be marked accordingly.
                        </p>
                        {approveError && <Alert variant="danger">{approveError}</Alert>}
                        {can('leave.override') && (actionTarget?.exception_requested || approveError) && (
                            <Form.Group controlId="override-reason">
                                <Form.Label>Reason for allowing leave beyond the balance</Form.Label>
                                <Form.Control as="textarea" rows={2} maxLength={500} value={overrideReason}
                                    onChange={(e) => setOverrideReason(e.target.value)} />
                            </Form.Group>
                        )}
                    </Modal.Body>
                    <Modal.Footer>
                        <Button variant="secondary" onClick={() => setActionTarget(null)} disabled={processing}>Close</Button>
                        <Button type="submit" variant="success" disabled={processing}>{processing ? 'Approving...' : 'Approve'}</Button>
                    </Modal.Footer>
                </Form>
            </Modal>

            <Modal show={!!rejectTarget} onHide={() => setRejectTarget(null)} centered>
                <Form onSubmit={reject}>
                    <Modal.Header closeButton>
                        <Modal.Title>{closing === 'cancel' ? 'Cancel Leave' : 'Reject Leave'}</Modal.Title>
                    </Modal.Header>
                    <Modal.Body>
                        <p className="text-muted">
                            {closing === 'cancel'
                                ? `Cancel ${rejectTarget?.days} approved day(s) for ${rejectTarget?.employee?.first_name}? The leave balance and attendance are put back.`
                                : `Rejecting ${rejectTarget?.days} day(s) for ${rejectTarget?.employee?.first_name}.`}
                        </p>
                        <Form.Group>
                            <Form.Label>Remarks (optional)</Form.Label>
                            <Form.Control
                                as="textarea"
                                rows={2}
                                value={remarks}
                                onChange={(e) => setRemarks(e.target.value)}
                            />
                        </Form.Group>
                    </Modal.Body>
                    <Modal.Footer>
                        <Button variant="secondary" onClick={() => setRejectTarget(null)} disabled={processing}>
                            Close
                        </Button>
                        <Button type="submit" variant="danger" disabled={processing}>
                            {processing ? 'Saving...' : closing === 'cancel' ? 'Cancel Leave' : 'Reject'}
                        </Button>
                    </Modal.Footer>
                </Form>
            </Modal>
        </div>
    );
}

const emptyType = { name: '', code: '', default_days: 0, is_paid: true, is_active: true };

function LeaveTypes() {
    const [types, setTypes] = useState([]);
    const [loading, setLoading] = useState(true);
    const [alert, setAlert] = useState({ type: '', message: '' });
    const [showModal, setShowModal] = useState(false);
    const [editing, setEditing] = useState(null);
    const [form, setForm] = useState(emptyType);
    const [saving, setSaving] = useState(false);
    const [deleteTarget, setDeleteTarget] = useState(null);
    const [deleting, setDeleting] = useState(false);

    const load = useCallback(async () => {
        setLoading(true);
        try {
            const { data } = await api.get('/leave-types');
            setTypes(data.data);
        } catch {
            setAlert({ type: 'danger', message: 'Failed to load leave types.' });
        } finally {
            setLoading(false);
        }
    }, []);

    useEffect(() => { load(); }, [load]);

    const openCreate = () => { setEditing(null); setForm(emptyType); setShowModal(true); };
    const openEdit = (t) => {
        setEditing(t);
        setForm({
            name: t.name, code: t.code, default_days: t.default_days,
            is_paid: t.is_paid, is_active: t.is_active,
        });
        setShowModal(true);
    };

    const handleSave = async (e) => {
        e.preventDefault();
        setSaving(true);
        setAlert({ type: '', message: '' });
        try {
            if (editing) {
                await api.put(`/leave-types/${editing.id}`, form);
                setAlert({ type: 'success', message: 'Leave type updated.' });
            } else {
                await api.post('/leave-types', form);
                setAlert({ type: 'success', message: 'Leave type created.' });
            }
            setShowModal(false);
            load();
        } catch (err) {
            const msg = err.response?.data?.message
                || Object.values(err.response?.data?.errors || {}).flat().join(' ')
                || 'Save failed.';
            setAlert({ type: 'danger', message: msg });
        } finally {
            setSaving(false);
        }
    };

    const handleDelete = async () => {
        if (!deleteTarget) return;
        setDeleting(true);
        try {
            await api.delete(`/leave-types/${deleteTarget.id}`);
            setAlert({ type: 'success', message: 'Leave type deleted.' });
            setDeleteTarget(null);
            load();
        } catch (err) {
            setAlert({ type: 'danger', message: err.response?.data?.message || 'Delete failed.' });
            setDeleteTarget(null);
        } finally {
            setDeleting(false);
        }
    };

    return (
        <div>
            {alert.message && (
                <Alert variant={alert.type} dismissible onClose={() => setAlert({ type: '', message: '' })}>
                    {alert.message}
                </Alert>
            )}

            <div className="d-flex justify-content-end mb-3">
                <Button variant="primary" onClick={openCreate}>Add Leave Type</Button>
            </div>

            <Card className="border-0 shadow-sm">
                <Card.Body className="p-0">
                    {loading ? (
                        <div className="text-center py-5"><Spinner animation="border" /></div>
                    ) : types.length === 0 ? (
                        <p className="text-muted text-center py-5 mb-0">No leave types found.</p>
                    ) : (
                        <Table responsive hover className="mb-0">
                            <thead className="table-light">
                                <tr>
                                    <th>Code</th>
                                    <th>Name</th>
                                    <th>Default Days / Year</th>
                                    <th>Paid</th>
                                    <th>Status</th>
                                    <th className="text-end">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                {types.map((t) => (
                                    <tr key={t.id}>
                                        <td className="fw-medium">{t.code}</td>
                                        <td>{t.name}</td>
                                        <td>{t.default_days}</td>
                                        <td>
                                            <Badge bg={t.is_paid ? 'success' : 'secondary'}>
                                                {t.is_paid ? 'Paid' : 'Unpaid'}
                                            </Badge>
                                        </td>
                                        <td>
                                            <Badge bg={t.is_active ? 'primary' : 'secondary'}>
                                                {t.is_active ? 'Active' : 'Inactive'}
                                            </Badge>
                                        </td>
                                        <td className="text-end">
                                            <Button
                                                variant="outline-primary"
                                                size="sm"
                                                className="me-2"
                                                onClick={() => openEdit(t)}
                                            >
                                                Edit
                                            </Button>
                                            <Button
                                                variant="outline-danger"
                                                size="sm"
                                                onClick={() => setDeleteTarget(t)}
                                            >
                                                Delete
                                            </Button>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </Table>
                    )}
                </Card.Body>
            </Card>

            <Modal show={showModal} onHide={() => setShowModal(false)} centered>
                <Form onSubmit={handleSave}>
                    <Modal.Header closeButton>
                        <Modal.Title>{editing ? 'Edit Leave Type' : 'Add Leave Type'}</Modal.Title>
                    </Modal.Header>
                    <Modal.Body>
                        <Row className="g-3">
                            <Col md={8}>
                                <Form.Group>
                                    <Form.Label>Name</Form.Label>
                                    <Form.Control
                                        value={form.name}
                                        onChange={(e) => setForm({ ...form, name: e.target.value })}
                                        required
                                    />
                                </Form.Group>
                            </Col>
                            <Col md={4}>
                                <Form.Group>
                                    <Form.Label>Code</Form.Label>
                                    <Form.Control
                                        value={form.code}
                                        onChange={(e) => setForm({ ...form, code: e.target.value.toUpperCase() })}
                                        required
                                    />
                                </Form.Group>
                            </Col>
                            <Col md={6}>
                                <Form.Group>
                                    <Form.Label>Default days per year</Form.Label>
                                    <Form.Control
                                        type="number"
                                        min={0}
                                        value={form.default_days}
                                        onChange={(e) => setForm({ ...form, default_days: Number(e.target.value) })}
                                        required
                                    />
                                </Form.Group>
                            </Col>
                            <Col md={6} className="d-flex align-items-end gap-4">
                                <Form.Check
                                    type="switch"
                                    label="Paid"
                                    checked={form.is_paid}
                                    onChange={(e) => setForm({ ...form, is_paid: e.target.checked })}
                                />
                                <Form.Check
                                    type="switch"
                                    label="Active"
                                    checked={form.is_active}
                                    onChange={(e) => setForm({ ...form, is_active: e.target.checked })}
                                />
                            </Col>
                        </Row>
                    </Modal.Body>
                    <Modal.Footer>
                        <Button variant="secondary" onClick={() => setShowModal(false)} disabled={saving}>
                            Cancel
                        </Button>
                        <Button type="submit" variant="primary" disabled={saving}>
                            {saving ? 'Saving...' : 'Save'}
                        </Button>
                    </Modal.Footer>
                </Form>
            </Modal>

            <ConfirmModal
                show={!!deleteTarget}
                title="Delete Leave Type"
                message={`Are you sure you want to delete "${deleteTarget?.name}"?`}
                confirmLabel="Delete"
                loading={deleting}
                onConfirm={handleDelete}
                onCancel={() => setDeleteTarget(null)}
            />
        </div>
    );
}

export default function LeaveManagement() {
    const { can, isAdmin } = useAuth();
    const showTypes = isAdmin && can('leave.create', 'leave.edit', 'leave.delete');
    const [tab, setTab] = useState('requests');

    return (
        <div>
            <PageHeader
                title="Leave Management"
                crumbs={[{ label: 'Dashboard', to: '/dashboard' }, { label: 'Leave Management' }]}
            />

            <Nav variant="tabs" activeKey={tab} onSelect={setTab} className="mb-3">
                <Nav.Item>
                    <Nav.Link eventKey="requests">Requests</Nav.Link>
                </Nav.Item>
                {showTypes && (
                    <Nav.Item>
                        <Nav.Link eventKey="types">Leave Types</Nav.Link>
                    </Nav.Item>
                )}
            </Nav>

            {tab === 'requests' ? <Requests /> : <LeaveTypes />}
        </div>
    );
}
