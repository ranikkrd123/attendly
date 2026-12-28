import { useState } from 'react';
import { Alert, Button, Form, InputGroup, Spinner } from 'react-bootstrap';
import { Eye, EyeSlash, HddStackFill } from 'react-bootstrap-icons';
import { Link, Navigate } from 'react-router-dom';
import { useAuth } from '../context/AuthContext';

export default function Login() {
    const { login, isAuthenticated } = useAuth();
    const [email, setEmail] = useState('');
    const [password, setPassword] = useState('');
    const [showPassword, setShowPassword] = useState(false);
    const [error, setError] = useState('');
    const [expired] = useState(() => new URLSearchParams(window.location.search).has('expired'));
    const [submitting, setSubmitting] = useState(false);

    if (isAuthenticated) {
        return <Navigate to="/dashboard" replace />;
    }

    const handleSubmit = async (event) => {
        event.preventDefault();
        setError('');
        setSubmitting(true);

        try {
            await login(email, password);
        } catch (err) {
            setError(err.response
                ? err.response.data?.message || 'Invalid email or password.'
                : 'Attendly cannot be reached. Check your internet connection.');
        } finally {
            setSubmitting(false);
        }
    };

    return (
        <div className="auth-shell">
            <div className="auth-brand-panel d-none d-md-flex">
                <div className="auth-brand-content">
                    <div className="auth-brand-logo"><HddStackFill size={24} /></div>
                    <h2>Attendly</h2>
                    <p>Manage attendance, leave, payroll and your entire workforce from one modern platform.</p>
                </div>
            </div>

            <div className="auth-form-panel mx-auto">
                <div className="auth-card">
                    <div className="mb-4">
                        <h3>Welcome back</h3>
                        <p className="text-muted mb-0">Sign in to continue</p>
                    </div>

                    {expired && !error && <Alert variant="info">Your session ended. Please sign in again.</Alert>}
                    {error && <Alert variant="danger">{error}</Alert>}

                    <Form onSubmit={handleSubmit}>
                        <Form.Group className="mb-3" controlId="email">
                            <Form.Label>Email</Form.Label>
                            <Form.Control
                                type="email"
                                value={email}
                                onChange={(e) => setEmail(e.target.value)}
                                required
                                autoFocus
                                autoComplete="username"
                                inputMode="email"
                                placeholder="you@company.com"
                            />
                        </Form.Group>

                        <Form.Group className="mb-4" controlId="password">
                            <Form.Label>Password</Form.Label>
                            <InputGroup>
                                <Form.Control
                                    type={showPassword ? 'text' : 'password'}
                                    value={password}
                                    onChange={(e) => setPassword(e.target.value)}
                                    required
                                    autoComplete="current-password"
                                    placeholder="••••••••"
                                />
                                <Button
                                    type="button"
                                    variant="outline-secondary"
                                    onClick={() => setShowPassword((visible) => !visible)}
                                    aria-label={showPassword ? 'Hide password' : 'Show password'}
                                    title={showPassword ? 'Hide password' : 'Show password'}
                                >
                                    {showPassword ? <EyeSlash /> : <Eye />}
                                </Button>
                            </InputGroup>
                        </Form.Group>

                        <Button type="submit" variant="primary" className="w-100" disabled={submitting}>
                            {submitting ? (
                                <>
                                    <Spinner size="sm" className="me-2" />
                                    Signing in...
                                </>
                            ) : (
                                'Login'
                            )}
                        </Button>
                    </Form>

                    <div className="text-center mt-3">
                        <Link to="/forgot-password" className="text-decoration-none">
                            Forgot password?
                        </Link>
                    </div>
                </div>
            </div>
        </div>
    );
}
