import { useState } from 'react';
import {
    Alert,
    Button,
    Card,
    Col,
    Form,
    Row,
} from 'react-bootstrap';
import {
    EnvelopeFill,
    KeyFill,
    PersonFill,
    ShieldLockFill,
} from 'react-bootstrap-icons';
import { Link } from 'react-router-dom';
import { useAuth } from '../context/AuthContext';
import EmployeeAvatar from '../components/EmployeeAvatar';
import PageHeader from '../components/ui/PageHeader';
import api from '../api/client';

const emptyPasswordForm = {
    current_password: '',
    password: '',
    password_confirmation: '',
};

export default function Account() {
    const { user, isAdmin } = useAuth();
    const [form, setForm] = useState(emptyPasswordForm);
    const [saving, setSaving] = useState(false);
    const [alert, setAlert] = useState({ type: '', message: '' });

    const roleLabel = user?.assigned_role?.name || (isAdmin ? 'Admin' : 'Employee');

    const handleSubmit = async (e) => {
        e.preventDefault();
        setSaving(true);
        setAlert({ type: '', message: '' });

        try {
            const { data } = await api.put('/auth/password', form);
            setAlert({ type: 'success', message: data.message || 'Password updated successfully.' });
            setForm(emptyPasswordForm);
        } catch (err) {
            setAlert({
                type: 'danger',
                message: err.response?.data?.message
                    || Object.values(err.response?.data?.errors || {}).flat().join(' ')
                    || 'Failed to update password.',
            });
        } finally {
            setSaving(false);
        }
    };

    return (
        <div>
            <PageHeader
                title="Account Settings"
                crumbs={[{ label: 'Dashboard', to: '/dashboard' }, { label: 'Account Settings' }]}
            />

            {alert.message && (
                <Alert variant={alert.type} dismissible onClose={() => setAlert({ type: '', message: '' })}>
                    {alert.message}
                </Alert>
            )}

            <Row className="g-4">
                <Col lg={4}>
                    <Card className="data-card h-100">
                        <Card.Body className="text-center">
                            <EmployeeAvatar
                                employeeId={user?.employee?.id}
                                name={user?.name}
                                firstName={user?.employee?.first_name}
                                lastName={user?.employee?.last_name}
                                hasProfilePhoto={user?.employee?.has_profile_photo}
                                className="directory-avatar lg mx-auto mb-3"
                            />
                            <h5 className="fw-semibold mb-1">{user?.name}</h5>
                            <div className="text-muted small mb-3">{user?.email}</div>
                            <div className="d-inline-flex align-items-center gap-2 small text-muted">
                                <ShieldLockFill size={14} />
                                {roleLabel}
                            </div>
                            {user?.employee && (
                                <div className="mt-3 pt-3 border-top small text-muted text-start">
                                    <div><strong>Employee ID:</strong> {user.employee.employee_code}</div>
                                    {user.employee.department && (
                                        <div className="mt-1"><strong>Department:</strong> {user.employee.department}</div>
                                    )}
                                    {user.employee.designation && (
                                        <div className="mt-1"><strong>Designation:</strong> {user.employee.designation}</div>
                                    )}
                                    <div className="mt-3">
                                        <Link to="/my-profile" className="small">Go to employee profile onboarding →</Link>
                                    </div>
                                </div>
                            )}
                        </Card.Body>
                    </Card>
                </Col>

                <Col lg={8}>
                    <Card className="data-card mb-4">
                        <Card.Body>
                            <h6 className="text-secondary mb-3">Account Information</h6>
                            <p className="small text-muted mb-3">
                                Your name and email are managed by HR. Contact your administrator if any details are incorrect.
                            </p>
                            <Row className="g-3">
                                <Col md={6}>
                                    <Form.Label className="small text-muted">
                                        <PersonFill className="me-1" size={13} /> Full name
                                    </Form.Label>
                                    <Form.Control value={user?.name || ''} disabled readOnly />
                                </Col>
                                <Col md={6}>
                                    <Form.Label className="small text-muted">
                                        <EnvelopeFill className="me-1" size={13} /> Email
                                    </Form.Label>
                                    <Form.Control value={user?.email || ''} disabled readOnly />
                                </Col>
                                <Col md={6}>
                                    <Form.Label className="small text-muted">
                                        <ShieldLockFill className="me-1" size={13} /> Role
                                    </Form.Label>
                                    <Form.Control value={roleLabel} disabled readOnly />
                                </Col>
                            </Row>
                        </Card.Body>
                    </Card>

                    <Card className="data-card">
                        <Card.Body>
                            <h6 className="text-secondary mb-3">
                                <KeyFill className="me-1" size={16} /> Change Password
                            </h6>
                            <Form onSubmit={handleSubmit}>
                                <Row className="g-3">
                                    <Col xs={12}>
                                        <Form.Group>
                                            <Form.Label>Current password</Form.Label>
                                            <Form.Control
                                                type="password"
                                                value={form.current_password}
                                                onChange={(e) => setForm({ ...form, current_password: e.target.value })}
                                                autoComplete="current-password"
                                                required
                                            />
                                        </Form.Group>
                                    </Col>
                                    <Col md={6}>
                                        <Form.Group>
                                            <Form.Label>New password</Form.Label>
                                            <Form.Control
                                                type="password"
                                                value={form.password}
                                                onChange={(e) => setForm({ ...form, password: e.target.value })}
                                                autoComplete="new-password"
                                                required
                                            />
                                        </Form.Group>
                                    </Col>
                                    <Col md={6}>
                                        <Form.Group>
                                            <Form.Label>Confirm new password</Form.Label>
                                            <Form.Control
                                                type="password"
                                                value={form.password_confirmation}
                                                onChange={(e) => setForm({ ...form, password_confirmation: e.target.value })}
                                                autoComplete="new-password"
                                                required
                                            />
                                        </Form.Group>
                                    </Col>
                                    <Col xs={12}>
                                        <Button type="submit" variant="primary" disabled={saving}>
                                            {saving ? 'Updating...' : 'Update password'}
                                        </Button>
                                    </Col>
                                </Row>
                            </Form>
                        </Card.Body>
                    </Card>
                </Col>
            </Row>
        </div>
    );
}
