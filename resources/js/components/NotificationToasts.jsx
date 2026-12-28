import { useCallback, useEffect, useRef, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { Button } from 'react-bootstrap';
import { X } from 'react-bootstrap-icons';

const TYPE_STYLES = {
    leave: 'toast-leave',
    payroll: 'toast-payroll',
    announcement: 'toast-announcement',
    notice: 'toast-notice',
    profile: 'toast-profile',
    success: 'toast-success',
    warning: 'toast-warning',
    info: 'toast-info',
};

const TYPE_ICON = {
    leave: '🗓️',
    payroll: '💰',
    announcement: '📢',
    notice: '📋',
    profile: '👤',
    success: '✅',
    warning: '⚠️',
    info: '🔔',
};

export default function NotificationToasts({ toasts, onDismiss, onOpen }) {
    if (toasts.length === 0) {
        return null;
    }

    return (
        <div className="notification-toast-stack" aria-live="polite" aria-relevant="additions">
            {toasts.map((toast) => (
                <ToastItem
                    key={toast.key}
                    toast={toast}
                    onDismiss={onDismiss}
                    onOpen={onOpen}
                />
            ))}
        </div>
    );
}

function ToastItem({ toast, onDismiss, onOpen }) {
    const [visible, setVisible] = useState(false);
    const navigate = useNavigate();
    const timerRef = useRef(null);

    useEffect(() => {
        const enter = window.requestAnimationFrame(() => setVisible(true));
        timerRef.current = window.setTimeout(() => handleClose(), 8000);

        return () => {
            window.cancelAnimationFrame(enter);
            if (timerRef.current) {
                window.clearTimeout(timerRef.current);
            }
        };
    }, []);

    const handleClose = () => {
        setVisible(false);
        window.setTimeout(() => onDismiss(toast.key), 250);
    };

    const handleOpen = () => {
        if (timerRef.current) {
            window.clearTimeout(timerRef.current);
        }
        onOpen(toast);
        if (toast.link) {
            navigate(toast.link);
        }
        handleClose();
    };

    const styleClass = TYPE_STYLES[toast.type] || TYPE_STYLES.info;

    return (
        <div className={`notification-toast ${styleClass}${visible ? ' show' : ''}`} role="alert">
            <button type="button" className="notification-toast-icon" onClick={handleOpen} aria-label="Open notification">
                {TYPE_ICON[toast.type] || TYPE_ICON.info}
            </button>
            <button type="button" className="notification-toast-body text-start" onClick={handleOpen}>
                <div className="notification-toast-title">{toast.title}</div>
                {toast.body && <div className="notification-toast-text">{toast.body}</div>}
            </button>
            <Button variant="link" className="notification-toast-close" onClick={handleClose} aria-label="Dismiss">
                <X size={16} />
            </Button>
        </div>
    );
}
