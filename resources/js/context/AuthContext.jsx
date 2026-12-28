import { createContext, useContext, useEffect, useMemo, useState } from 'react';
import api, { markSignedIn, refreshCsrf } from '../api/client';

const AuthContext = createContext(null);

export function AuthProvider({ children }) {
    const [user, setUser] = useState(null);
    const [loading, setLoading] = useState(true);
    const [unreachable, setUnreachable] = useState(false);

    const loadUser = () => {
        setLoading(true);
        setUnreachable(false);
        api.get('/auth/user')
            .then(({ data }) => setUser(data.user))
            .catch((error) => {
                setUser(null);
                // Without a 401 the server has not said that this person is signed out.
                setUnreachable(error.response?.status !== 401);
            })
            .finally(() => setLoading(false));
    };

    useEffect(loadUser, []);
    useEffect(() => { if (user) markSignedIn(); }, [user]);

    const login = async (email, password) => {
        await refreshCsrf();
        const { data } = await api.post('/auth/login', { email, password });
        setUser(data.user);

        return data.user;
    };

    const logout = async () => {
        // Only show the login page once the server has really ended the session.
        await api.post('/auth/logout');
        window.location.replace('/login');
    };

    const refreshUser = async () => {
        const { data } = await api.get('/auth/user');
        setUser(data.user);
        return data.user;
    };

    const value = useMemo(
        () => ({
            user,
            loading,
            unreachable,
            retry: loadUser,
            isAuthenticated: !!user,
            isAdmin: user?.role === 'admin',
            // Hides what the user cannot use. The server checks every request itself.
            can: (...keys) => keys.some((key) => user?.permissions?.includes(key)),
            login,
            logout,
            refreshUser,
        }),
        [user, loading, unreachable]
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
