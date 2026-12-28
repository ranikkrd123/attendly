import { Dropdown, Spinner } from 'react-bootstrap';
import { BellFill, VolumeUpFill, VolumeMuteFill } from 'react-bootstrap-icons';
import { useNavigate } from 'react-router-dom';
import { useNotifications } from '../context/NotificationContext';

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

function timeAgo(dateStr) {
    const diff = Math.floor((Date.now() - new Date(dateStr).getTime()) / 1000);
    if (diff < 60) return 'just now';
    if (diff < 3600) return `${Math.floor(diff / 60)}m ago`;
    if (diff < 86400) return `${Math.floor(diff / 3600)}h ago`;
    if (diff < 604800) return `${Math.floor(diff / 86400)}d ago`;
    return new Date(dateStr).toLocaleDateString();
}

export default function NotificationBell() {
    const navigate = useNavigate();
    const {
        items,
        unread,
        listLoading,
        soundEnabled,
        loadList,
        markRead,
        markAllRead,
        toggleSound,
    } = useNotifications();

    const handleToggle = (nextOpen) => {
        if (nextOpen) {
            loadList();
        }
    };

    const openItem = async (item) => {
        if (!item.read_at) {
            await markRead(item.id);
        }
        if (item.link) {
            navigate(item.link);
        }
    };

    return (
        <Dropdown align="end" onToggle={handleToggle}>
            <Dropdown.Toggle
                as="button"
                className="header-icon-btn no-caret"
                id="notification-bell"
                title="Notifications"
            >
                <BellFill size={18} />
                {unread > 0 && (
                    <span className="dot-badge">{unread > 99 ? '99+' : unread}</span>
                )}
            </Dropdown.Toggle>

            <Dropdown.Menu style={{ width: 340, maxHeight: 460, overflowY: 'auto' }} className="shadow">
                <div className="d-flex justify-content-between align-items-center px-3 py-2 border-bottom">
                    <span className="fw-semibold">Notifications</span>
                    <div className="d-flex align-items-center gap-2">
                        <button
                            type="button"
                            className="btn btn-link btn-sm p-0 text-muted"
                            title={soundEnabled ? 'Mute notification sound' : 'Enable notification sound'}
                            onClick={(e) => {
                                e.stopPropagation();
                                toggleSound(!soundEnabled);
                            }}
                        >
                            {soundEnabled ? <VolumeUpFill size={15} /> : <VolumeMuteFill size={15} />}
                        </button>
                        {unread > 0 && (
                            <button type="button" className="btn btn-link btn-sm p-0 text-decoration-none" onClick={(e) => { e.stopPropagation(); markAllRead(); }}>
                                Mark all read
                            </button>
                        )}
                    </div>
                </div>

                {listLoading ? (
                    <div className="text-center py-4"><Spinner animation="border" size="sm" /></div>
                ) : items.length === 0 ? (
                    <div className="text-center text-muted py-4 small">You're all caught up.</div>
                ) : (
                    items.map((item) => (
                        <button
                            type="button"
                            key={item.id}
                            className={`dropdown-item d-flex gap-2 py-2 px-3 text-wrap ${item.read_at ? '' : 'bg-light'}`}
                            onClick={() => openItem(item)}
                        >
                            <span style={{ fontSize: '1.1rem', lineHeight: 1 }}>{TYPE_ICON[item.type] || TYPE_ICON.info}</span>
                            <span className="flex-grow-1">
                                <span className={`d-block small ${item.read_at ? 'fw-normal' : 'fw-semibold'}`}>{item.title}</span>
                                {item.body && <span className="d-block small text-muted">{item.body}</span>}
                                <span className="d-block text-muted" style={{ fontSize: '0.7rem' }}>{timeAgo(item.created_at)}</span>
                            </span>
                            {!item.read_at && <span className="text-primary" style={{ fontSize: '0.6rem' }}>●</span>}
                        </button>
                    ))
                )}
                <button type="button" className="dropdown-item text-center text-primary small py-2 border-top" onClick={() => navigate('/notifications')}>
                    See all notifications
                </button>
            </Dropdown.Menu>
        </Dropdown>
    );
}
