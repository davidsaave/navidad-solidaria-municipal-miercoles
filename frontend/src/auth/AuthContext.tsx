import { useCallback, useEffect, useMemo, useState } from 'react'
import type { PropsWithChildren } from 'react'
import { api, initializeCsrf } from '../lib/api'
import { AuthContext } from './authContextValue'
import type { AuthContextValue, AuthUser } from './authContextValue'

export function AuthProvider({ children }: PropsWithChildren) {
  const [user, setUser] = useState<AuthUser | null>(null)
  const [loading, setLoading] = useState(true)

  useEffect(() => {
    let mounted = true

    api.get<{ data: AuthUser }>('/api/me')
      .then((response) => { if (mounted) setUser(response.data.data) })
      .catch(() => { if (mounted) setUser(null) })
      .finally(() => { if (mounted) setLoading(false) })

    return () => { mounted = false }
  }, [])

  useEffect(() => {
    const interceptor = api.interceptors.response.use(undefined, (error: { response?: { status?: number; data?: { code?: string } }; config?: { url?: string } }) => {
      const url = error.config?.url ?? ''
      if (error.response?.status === 401 && !url.endsWith('/api/login') && !url.endsWith('/api/me')) setUser(null)
      // El backend bloquea todo hasta que la cuenta cambie su contraseña inicial.
      if (error.response?.status === 403 && error.response.data?.code === 'password_change_required') {
        setUser((current) => current ? { ...current, must_change_password: true } : current)
      }
      return Promise.reject(error)
    })
    return () => api.interceptors.response.eject(interceptor)
  }, [])

  const login = useCallback(async (email: string, password: string) => {
    await initializeCsrf()
    const response = await api.post<{ data: AuthUser }>('/api/login', { email, password })
    setUser(response.data.data)
  }, [])

  const logout = useCallback(async () => {
    await api.post('/api/logout')
    setUser(null)
  }, [])

  const userId = user?.id
  useEffect(() => {
    if (userId === undefined) return
    let pending: AbortController | undefined
    let lastCheck = Date.now()
    function refresh() {
      if (pending || document.visibilityState === 'hidden' || Date.now() - lastCheck < 30000) return
      lastCheck = Date.now()
      const request = new AbortController()
      pending = request
      api.get<{ data: AuthUser }>('/api/me', { signal: request.signal })
        .then(({ data }) => {
          if (!request.signal.aborted) setUser((current) => current?.id === userId ? data.data : current)
        })
        .catch((error: { response?: { status?: number } }) => {
          if (!request.signal.aborted && [401, 403].includes(error.response?.status ?? 0)) {
            setUser((current) => current?.id === userId ? null : current)
          }
        })
        .finally(() => { if (pending === request) pending = undefined })
    }
    const interval = window.setInterval(refresh, 60000)
    window.addEventListener('focus', refresh)
    return () => {
      pending?.abort()
      window.clearInterval(interval)
      window.removeEventListener('focus', refresh)
    }
  }, [userId])

  const value = useMemo<AuthContextValue>(() => ({
    user,
    loading,
    login,
    logout,
    replaceUser: setUser,
    hasPermission: (permission) => user?.permissions.includes(permission) ?? false,
  }), [user, loading, login, logout])

  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>
}
