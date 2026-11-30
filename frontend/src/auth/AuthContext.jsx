import { createContext, useCallback, useContext, useEffect, useMemo, useState } from 'react';
import { refreshSession, setAccessToken, setSessionExpiredHandler } from '../api/client.js';
import { authApi } from '../api/endpoints.js';

export const AuthContext = createContext(null);

/**
 * Holds the signed-in user. status is 'loading' while we try to restore a
 * session from the refresh cookie on first load, then 'authenticated' or
 * 'anonymous'.
 */
export function AuthProvider({ children }) {
  const [user, setUser] = useState(null);
  const [status, setStatus] = useState('loading');
  const [notice, setNotice] = useState('');

  const startSession = useCallback((data) => {
    setAccessToken(data.access_token);
    setUser(data.user);
    setStatus('authenticated');
    setNotice('');
  }, []);

  useEffect(() => {
    setSessionExpiredHandler(() => {
      setUser(null);
      setStatus('anonymous');
      setNotice('Your session has ended. Log in again to continue.');
    });
    refreshSession()
      .then(startSession)
      .catch(() => setStatus('anonymous'));
  }, [startSession]);

  const login = useCallback(async (credentials) => startSession(await authApi.login(credentials)), [startSession]);
  const register = useCallback(async (details) => startSession(await authApi.register(details)), [startSession]);
  const logout = useCallback(async () => {
    await authApi.logout().catch(() => {});
    setAccessToken(null);
    setUser(null);
    setStatus('anonymous');
  }, []);

  const value = useMemo(
    () => ({ user, status, notice, isAdmin: user?.role === 'admin', login, register, logout }),
    [user, status, notice, login, register, logout],
  );

  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>;
}

export function useAuth() {
  const context = useContext(AuthContext);
  if (!context) throw new Error('useAuth must be used inside <AuthProvider>');
  return context;
}
