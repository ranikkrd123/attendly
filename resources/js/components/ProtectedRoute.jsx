import { Navigate, Outlet } from 'react-router-dom';
import { Button, Spinner } from 'react-bootstrap';
import { useAuth } from '../context/AuthContext';

export default function ProtectedRoute({ adminOnly = false, permission }) {
    const { user, loading, unreachable, retry, isAdmin, can } = useAuth();

    if (loading) {
        return (
            <div className="d-flex justify-content-center align-items-center min-vh-login">
                <Spinner animation="border" role="status">
                    <span className="visually-hidden">Loading...</span>
                </Spinner>
            </div>
        );
    }

    if (unreachable) {
        return (
            <div className="d-flex flex-column justify-content-center align-items-center text-center min-vh-login p-4">
                <h1 className="page-title mb-2">Attendly cannot be reached</h1>
                <p className="text-muted">Check your internet connection and try again.</p>
                <Button onClick={retry}>Try again</Button>
            </div>
        );
    }

    if (!user) {
        return <Navigate to="/login" replace />;
    }

    if ((adminOnly && !isAdmin) || (permission && !can(permission))) {
        return <Navigate to="/dashboard" replace />;
    }

    return <Outlet />;
}
