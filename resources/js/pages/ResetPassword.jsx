import { useState } from 'react';
import { Alert, Button, Form, Spinner } from 'react-bootstrap';
import { HddStackFill } from 'react-bootstrap-icons';
import { Link, useNavigate, useSearchParams } from 'react-router-dom';
import api from '../api/client';

export default function ResetPassword() {
    const [params] = useSearchParams();
    const navigate = useNavigate();
    const [form, setForm] = useState({
        email: params.get('email') || '',
        token: params.get('token') || '',
        password: '',
        password_confirmation: '',
    });
    const [error, setError] = useState('');
    const [success, setSuccess] = useState('');
    const [submitting, setSubmitting] = useState(false);

    const handleSubmit = async (event) => {
        event.preventDefault();
        setError('');
        setSuccess('');
        setSubmitting(true);

        try {
            const { data } = await api.post('/auth/reset-password', form);
            setSuccess(data.message);
            setTimeout(() => navigate('/login'), 2000);
        } catch (err) {
            const msg = err.response?.data?.message
                || Object.values(err.response?.data?.errors || {}).flat().join(' ')
                || 'Unable to reset password.';
            setError(msg);
        } finally {
            setSubmitting(false);
        }
    };

    return (
        <div className="auth-shell">
            <div className="auth-brand-panel d-none d-md-flex">
                <div className="auth-brand-content">
                    <div className="auth-brand-logo"><HddStackFill size={24} /></div>
                    <h2>New Password</h2>
                    <p>Choose a strong password to secure your HRMS account.</p>
                </div>
            </div>

            <div className="auth-form-panel mx-auto">
                <div className="auth-card">
                    <div className="mb-4">
                        <h3>Reset Password</h3>
                        <p className="text-muted mb-0">Enter your new password</p>
                    </div>

                    {error && <Alert variant="danger">{error}</Alert>}
                    {success && <Alert variant="success">{success}</Alert>}

                    {!success && (
                        <Form onSubmit={handleSubmit}>
                            <Form.Group className="mb-3">
                                <Form.Label>Email</Form.Label>
                                <Form.Control
                                    type="email"
                                    value={form.email}
                                    onChange={(e) => setForm({ ...form, email: e.target.value })}
                                    required
                                />
                            </Form.Group>
                            <Form.Group className="mb-3">
                                <Form.Label>Reset Token</Form.Label>
                                <Form.Control
                                    value={form.token}
                                    onChange={(e) => setForm({ ...form, token: e.target.value })}
                                    required
                                />
                            </Form.Group>
                            <Form.Group className="mb-3">
                                <Form.Label>New Password</Form.Label>
                                <Form.Control
                                    type="password"
                                    value={form.password}
                                    onChange={(e) => setForm({ ...form, password: e.target.value })}
                                    required
                                />
                            </Form.Group>
                            <Form.Group className="mb-4">
                                <Form.Label>Confirm Password</Form.Label>
                                <Form.Control
                                    type="password"
                                    value={form.password_confirmation}
                                    onChange={(e) => setForm({ ...form, password_confirmation: e.target.value })}
                                    required
                                />
                            </Form.Group>
                            <Button type="submit" variant="primary" className="w-100 mb-3" disabled={submitting}>
                                {submitting ? 'Resetting...' : 'Reset Password'}
                            </Button>
                        </Form>
                    )}

                    <div className="text-center">
                        <Link to="/login" className="text-decoration-none">Back to Login</Link>
                    </div>
                </div>
            </div>
        </div>
    );
}
