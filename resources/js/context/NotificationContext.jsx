import {
    createContext, useCallback, useContext, useEffect, useMemo, useRef, useState,
} from 'react';
import api from '../api/client';
import { useAuth } from './AuthContext';
import NotificationToasts from '../components/NotificationToasts';
import {
    isNotificationSoundEnabled,
    playNotificationSound,
    setNotificationSoundEnabled,
    showBrowserNotification,
} from '../utils/notificationSound';

const POLL_INTERVAL_MS = 8000;
const ON_PHONE = window.matchMedia('(pointer: coarse)').matches;

const NotificationContext = createContext(null);

export function NotificationProvider({ children }) {
    const { isAuthenticated } = useAuth();
    const [items, setItems] = useState([]);
    const [unread, setUnread] = useState(0);
    const [toasts, setToasts] = useState([]);
    const [soundEnabled, setSoundEnabled] = useState(isNotificationSoundEnabled);
    const [listLoading, setListLoading] = useState(false);

    const lastIdRef = useRef(0);
    const initializedRef = useRef(false);
    const pollRef = useRef(null);

    const announceNotifications = useCallback((newItems) => {
        if (!newItems?.length) {
            return;
        }

        playNotificationSound();

        const toastItems = newItems.map((n) => ({
            key: `toast-${n.id}`,
            id: n.id,
            type: n.type,
            title: n.title,
            body: n.body,
            link: n.link,
        }));

        setToasts((prev) => [...prev, ...toastItems].slice(-5));

        newItems.forEach((n) => {
            if (document.hidden) {
                showBrowserNotification(n.title, n.body, n.link);
            }
        });
    }, []);

    const poll = useCallback(async (init = false) => {
        try {
            const params = init
                ? { init: 1 }
                : { since_id: lastIdRef.current };

            const { data } = await api.get('/notifications/poll', { params });

            if (typeof data.latest_id === 'number') {
                lastIdRef.current = data.latest_id;
            }

            setUnread(data.unread_count ?? 0);

            if (init) {
                initializedRef.current = true;
                return;
            }

            if (initializedRef.current && data.new?.length) {
                announceNotifications(data.new);
                setItems((prev) => {
                    const merged = [...data.new, ...prev];
                    const seen = new Set();
                    return merged.filter((n) => {
                        if (seen.has(n.id)) return false;
                        seen.add(n.id);
                        return true;
                    }).slice(0, 50);
                });
            }
        } catch {
            /* ignore network errors during poll */
        }
    }, [announceNotifications]);

    const loadList = useCallback(async () => {
        setListLoading(true);
        try {
            const { data } = await api.get('/notifications');
            setItems(data.data);
            setUnread(data.unread_count);
            if (data.data?.length) {
                const maxId = Math.max(...data.data.map((n) => n.id));
                if (maxId > lastIdRef.current) {
                    lastIdRef.current = maxId;
                }
            }
        } catch {
            /* ignore */
        } finally {
            setListLoading(false);
        }
    }, []);

    const pollNow = useCallback(() => poll(false), [poll]);

    const markRead = useCallback(async (id) => {
        try {
            const { data } = await api.post(`/notifications/${id}/read`);
            setUnread(data.unread_count ?? 0);
            setItems((list) => list.map((n) => (
                n.id === id ? { ...n, read_at: new Date().toISOString() } : n
            )));
        } catch {
            /* ignore */
        }
    }, []);

    const markAllRead = useCallback(async () => {
        try {
            await api.post('/notifications/read-all');
            setUnread(0);
            setItems((list) => list.map((n) => (
                n.read_at ? n : { ...n, read_at: new Date().toISOString() }
            )));
        } catch {
            /* ignore */
        }
    }, []);

    const dismissToast = useCallback((key) => {
        setToasts((prev) => prev.filter((t) => t.key !== key));
    }, []);

    const openToast = useCallback(async (toast) => {
        if (toast.id) {
            await markRead(toast.id);
        }
    }, [markRead]);

    const toggleSound = useCallback((enabled) => {
        setNotificationSoundEnabled(enabled);
        setSoundEnabled(enabled);
    }, []);

    useEffect(() => {
        if (!isAuthenticated) {
            initializedRef.current = false;
            lastIdRef.current = 0;
            setItems([]);
            setUnread(0);
            setToasts([]);
            return undefined;
        }

        poll(true);

        pollRef.current = window.setInterval(() => {
            // On a phone, polling in the background would drain the battery and keep the session open.
            if (!(document.hidden && ON_PHONE)) poll(false);
        }, POLL_INTERVAL_MS);

        // Coming back also shows at once if the session has ended.
        const onVisible = () => { if (!document.hidden) poll(false); };
        document.addEventListener('visibilitychange', onVisible);

        return () => {
            if (pollRef.current) {
                window.clearInterval(pollRef.current);
            }
            document.removeEventListener('visibilitychange', onVisible);
        };
    }, [isAuthenticated, poll]);

    const value = useMemo(() => ({
        items,
        unread,
        listLoading,
        soundEnabled,
        loadList,
        pollNow,
        markRead,
        markAllRead,
        toggleSound,
    }), [items, unread, listLoading, soundEnabled, loadList, pollNow, markRead, markAllRead, toggleSound]);

    return (
        <NotificationContext.Provider value={value}>
            {children}
            {isAuthenticated && (
                <NotificationToasts
                    toasts={toasts}
                    onDismiss={dismissToast}
                    onOpen={openToast}
                />
            )}
        </NotificationContext.Provider>
    );
}

export function useNotifications() {
    const context = useContext(NotificationContext);

    if (!context) {
        throw new Error('useNotifications must be used within NotificationProvider');
    }

    return context;
}
