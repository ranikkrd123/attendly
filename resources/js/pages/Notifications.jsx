import { useEffect, useState } from 'react';
import { Button, ButtonGroup, Card } from 'react-bootstrap';
import { BellFill, BellSlashFill } from 'react-bootstrap-icons';
import { useNavigate } from 'react-router-dom';
import PageHeader from '../components/ui/PageHeader';
import { Empty, Loading } from '../components/ui/States';
import { useNotifications } from '../context/NotificationContext';
import { timeAgo } from '../utils/format';
import { browserNotificationState, requestBrowserNotificationPermission } from '../utils/notificationSound';

export default function Notifications() {
    const navigate = useNavigate();
    const { items, unread, listLoading, loadList, markRead, markAllRead } = useNotifications();
    const [onlyUnread, setOnlyUnread] = useState(false);
    const [permission, setPermission] = useState(browserNotificationState);

    useEffect(() => { loadList(); }, [loadList]);

    const shown = onlyUnread ? items.filter((n) => !n.read_at) : items;

    const open = async (item) => {
        if (!item.read_at) await markRead(item.id);
        if (item.link?.startsWith('/')) navigate(item.link);
    };

    return (
        <div className="employee-page">
            <PageHeader
                title="Notifications"
                actions={unread > 0 && <Button variant="outline-primary" size="sm" onClick={markAllRead}>Mark all as read</Button>}
            />

            {permission === 'default' && (
                <Card className="mb-3">
                    <Card.Body className="d-flex flex-wrap align-items-center gap-3">
                        <div className="flex-grow-1">
                            <div className="fw-semibold">Show alerts on this device</div>
                            <div className="small text-muted">You see alerts while Attendly is open in the background.</div>
                        </div>
                        <Button size="sm" onClick={() => requestBrowserNotificationPermission().then(setPermission)}>Turn on</Button>
                    </Card.Body>
                </Card>
            )}

            <ButtonGroup className="mb-3" aria-label="Filter">
                <Button variant={onlyUnread ? 'outline-primary' : 'primary'} onClick={() => setOnlyUnread(false)}>All</Button>
                <Button variant={onlyUnread ? 'primary' : 'outline-primary'} onClick={() => setOnlyUnread(true)}>Unread ({unread})</Button>
            </ButtonGroup>

            {listLoading && items.length === 0 && <Loading />}
            {!listLoading && shown.length === 0 && (
                <Empty icon={<BellSlashFill />} title={onlyUnread ? 'No unread notifications' : 'No notifications yet'} />
            )}

            {shown.length > 0 && (
                <Card className="data-card">
                    {shown.map((n) => (
                        <button type="button" key={n.id} className={`notification-row${n.read_at ? '' : ' unread'}`} onClick={() => open(n)}>
                            <span className="feed-avatar"><BellFill /></span>
                            <span className="flex-grow-1 min-w-0">
                                <span className={`d-block ${n.read_at ? '' : 'fw-semibold'}`}>{n.title}</span>
                                {n.body && <span className="d-block small text-muted">{n.body}</span>}
                                <span className="d-block small text-muted">{timeAgo(n.created_at)}</span>
                            </span>
                            {!n.read_at && <span className="unread-dot" aria-label="Unread" />}
                        </button>
                    ))}
                </Card>
            )}
        </div>
    );
}
