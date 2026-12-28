import { Button, Card, Spinner } from 'react-bootstrap';
import { ExclamationTriangleFill } from 'react-bootstrap-icons';

export function Loading() {
    return (
        <div className="text-center py-5">
            <Spinner animation="border" role="status"><span className="visually-hidden">Loading...</span></Spinner>
        </div>
    );
}

export function Empty({ icon, title, children }) {
    return (
        <Card className="data-card">
            <Card.Body className="text-center py-5">
                {icon && <div className="empty-icon">{icon}</div>}
                <h2 className="h6 fw-semibold">{title}</h2>
                {children && <div className="text-muted small mb-0">{children}</div>}
            </Card.Body>
        </Card>
    );
}

export function LoadError({ message, onRetry }) {
    return (
        <Card className="data-card">
            <Card.Body className="text-center py-5">
                <div className="empty-icon text-danger"><ExclamationTriangleFill /></div>
                <p className="mb-3">{message}</p>
                <Button onClick={onRetry}>Try again</Button>
            </Card.Body>
        </Card>
    );
}

/** The server's own explanation if there is one. */
export function errorMessage(error, fallback) {
    if (!error.response) return 'Attendly cannot be reached. Check your internet connection.';

    return error.response.data?.message || Object.values(error.response.data?.errors || {}).flat().join(' ') || fallback;
}
