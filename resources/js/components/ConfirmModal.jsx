import { Modal, Button } from 'react-bootstrap';

export default function ConfirmModal({
    show,
    title = 'Confirm',
    message,
    confirmLabel = 'Confirm',
    confirmVariant = 'danger',
    loading = false,
    onConfirm,
    onCancel,
}) {
    return (
        <Modal show={show} onHide={onCancel} centered>
            <Modal.Header closeButton>
                <Modal.Title>{title}</Modal.Title>
            </Modal.Header>
            <Modal.Body>{message}</Modal.Body>
            <Modal.Footer>
                <Button variant="secondary" onClick={onCancel} disabled={loading}>
                    Cancel
                </Button>
                <Button variant={confirmVariant} onClick={onConfirm} disabled={loading}>
                    {loading ? 'Please wait...' : confirmLabel}
                </Button>
            </Modal.Footer>
        </Modal>
    );
}
