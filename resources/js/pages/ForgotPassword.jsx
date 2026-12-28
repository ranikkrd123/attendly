import { useState } from 'react';
import { Alert, Button, Form, Spinner } from 'react-bootstrap';
import { HddStackFill } from 'react-bootstrap-icons';
import { Link } from 'react-router-dom';
import api from '../api/client';

export default function ForgotPassword() {
    const [email, setEmail] = useState('');
    const [error, setError] = useState('');
    const [success, setSuccess] = useState('');
    const [submitting, setSubmitting] = useState(false);

    const handleSubmit = async (event) => {
        event.preventDefault();
        setError('');
        setSuccess('');
        setSubmitting(true);

        try {
            const { data } = await api.post('/auth/forgot-password', { email });
            setSuccess(data.message);
        } catch (err) {
            const msg = err.response?.data?.message
                || Object.values(err.response?.data?.errors || {}).flat().join(' ')
                || 'Unable to send reset link.';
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
                    <h2>Reset Password</h2>
                    <p>We&apos;ll send you a secure link to reset your account password.</p>
                </div>
            </div>

            <div className="auth-form-panel mx-auto">
                <div className="auth-card">
                    <div className="mb-4">
                        <h3>Forgot Password</h3>
                        <p className="text-muted mb-0">Enter your email to receive a reset link</p>
                    </div>

                    {error && <Alert variant="danger">{error}</Alert>}
                    {success && <Alert variant="success">{success}</Alert>}

                    {!success && (
                        <Form onSubmit={handleSubmit}>
                            <Form.Group className="mb-4" controlId="email">
                                <Form.Label>Email</Form.Label>
                                <Form.Control
                                    type="email"
                                    value={email}
                                    onChange={(e) => setEmail(e.target.value)}
                                    required
                                    autoFocus
                                    placeholder="you@company.com"
                                />
                            </Form.Group>

                            <Button type="submit" variant="primary" className="w-100 mb-3" disabled={submitting}>
                                {submitting ? (
                                    <>
                                        <Spinner size="sm" className="me-2" />
                                        Sending...
                                    </>
                                ) : (
                                    'Send Reset Link'
                                )}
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
