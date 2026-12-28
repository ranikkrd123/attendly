import { createContext, useContext, useEffect, useMemo, useState } from 'react';
import api from '../api/client';

const AuthContext = createContext(null);

export function AuthProvider({ children }) {
    const [user, setUser] = useState(() => {
        const stored = localStorage.getItem('auth_user');
        return stored ? JSON.parse(stored) : null;
    });
    const [loading, setLoading] = useState(true);

    useEffect(() => {
        const token = localStorage.getItem('auth_token');

        if (!token) {
            setLoading(false);
            return;
        }

        api.get('/auth/user')
            .then(({ data }) => {
                setUser(data.user);
                localStorage.setItem('auth_user', JSON.stringify(data.user));
            })
            .catch(() => {
                localStorage.removeItem('auth_token');
                localStorage.removeItem('auth_user');
                setUser(null);
            })
            .finally(() => setLoading(false));
    }, []);

    const login = async (email, password) => {
        const { data } = await api.post('/auth/login', { email, password });

        localStorage.setItem('auth_token', data.token);
        localStorage.setItem('auth_user', JSON.stringify(data.user));
        setUser(data.user);

        return data.user;
    };

    const logout = async () => {
        try {
            await api.post('/auth/logout');
        } finally {
            localStorage.removeItem('auth_token');
            localStorage.removeItem('auth_user');
            setUser(null);
        }
    };

    const refreshUser = async () => {
        const { data } = await api.get('/auth/user');
        setUser(data.user);
        localStorage.setItem('auth_user', JSON.stringify(data.user));
        return data.user;
    };

    const value = useMemo(
        () => ({
            user,
            loading,
            isAuthenticated: !!user,
            isAdmin: user?.role === 'admin',
            login,
            logout,
            refreshUser,
        }),
        [user, loading]
    );

    return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>;
}

export function useAuth() {
    const context = useContext(AuthContext);

    if (!context) {
        throw new Error('useAuth must be used within AuthProvider');
    }

    return context;
}
