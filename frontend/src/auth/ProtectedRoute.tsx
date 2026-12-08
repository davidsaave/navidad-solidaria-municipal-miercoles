import { Navigate, Outlet, useLocation } from 'react-router-dom'
import { useAuth } from './useAuth'
import { ChangePasswordPage } from './ChangePasswordPage'

export function ProtectedRoute() {
  const { user, loading } = useAuth()
  const location = useLocation()

  if (loading) {
    return <div className="container py-5 text-center">Cargando sesión…</div>
  }

  if (!user) {
    return <Navigate to="/login" replace state={{ from: location.pathname }} />
  }

  if (user.must_change_password) {
    return <ChangePasswordPage />
  }

  return <Outlet />
}

export function PermissionRoute({ permission }: { permission: string }) {
  const { user, loading, hasPermission } = useAuth()

  if (loading) {
    return <div className="container py-5 text-center">Cargando sesión…</div>
  }

  if (!user) {
    return <Navigate to="/login" replace />
  }

  if (!hasPermission(permission)) {
    return <main className="container py-5"><div className="alert alert-warning">No tienes permiso para ver esta sección.</div></main>
  }

  return <Outlet />
}
