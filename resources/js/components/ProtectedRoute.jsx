import { Navigate, Outlet } from 'react-router-dom';
import { Spinner } from 'react-bootstrap';
import { useAuth } from '../context/AuthContext';

export default function ProtectedRoute({ adminOnly = false, permission }) {
    const { user, loading, isAdmin, can } = useAuth();

    if (loading) {
        return (
            <div className="d-flex justify-content-center align-items-center min-vh-login">
                <Spinner animation="border" role="status">
                    <span className="visually-hidden">Loading...</span>
                </Spinner>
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
