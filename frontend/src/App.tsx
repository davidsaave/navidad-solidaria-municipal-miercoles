import { lazy, Suspense, useState, type ComponentType } from 'react'
import { BrowserRouter, Link, NavLink, Navigate, Outlet, Route, Routes } from 'react-router-dom'
import { Boxes, CalendarDays, ClipboardList, FileBarChart2, Gift, House, Landmark, ListChecks, LogOut, MapPin, Menu, ScrollText, ShieldCheck, Truck, UsersRound } from 'lucide-react'
import { AuthProvider } from './auth/AuthContext'
import { useAuth } from './auth/useAuth'
import { LoginPage } from './auth/LoginPage'
import { ForgotPasswordPage, ResetPasswordPage } from './auth/PasswordPages'
import { PermissionRoute, ProtectedRoute } from './auth/ProtectedRoute'
import { PortalLayout, PortalHome, PortalLookup, PortalWizard } from './campaign/RegistrationPortal'
import { PortalRejection, RejectionReviewPage } from './campaign/rejectionRequests'
import { usesRegistrationPortal } from './campaign/registrationActions'
import './App.css'

function page<T>(load: () => Promise<T>, name: keyof T) {
  return lazy(async () => ({ default: (await load())[name] as ComponentType }))
}

const HomeDashboard = page(() => import('./reporting/HomeDashboard'), 'HomeDashboard')
const ReportsHub = page(() => import('./reporting/ReportsHub'), 'ReportsHub')
const AdminUsersPage = page(() => import('./admin/AdminUsersPage'), 'AdminUsersPage')
const RolesPage = page(() => import('./admin/RolesPage'), 'RolesPage')
const AuditPage = page(() => import('./admin/AuditPage'), 'AuditPage')
const CampaignsPage = page(() => import('./campaign/CampaignPages'), 'CampaignsPage')
const CampaignRegistrationsPage = page(() => import('./campaign/CampaignPages'), 'CampaignRegistrationsPage')
const LocationsPage = page(() => import('./campaign/CampaignPages'), 'LocationsPage')
const OrganizationsPage = page(() => import('./campaign/OrganizationsPage'), 'OrganizationsPage')
const MunicipalReviewPage = page(() => import('./campaign/MunicipalReviewPage'), 'MunicipalReviewPage')
const OperationalStockPage = page(() => import('./inventory/OperationalStockPage'), 'OperationalStockPage')
const DeliveriesPage = page(() => import('./delivery/DeliveriesPage'), 'DeliveriesPage')
const DeliveryHistoryPage = page(() => import('./delivery/DeliveriesPage'), 'DeliveryHistoryPage')
const DeliveryReceiptPage = page(() => import('./delivery/DeliveriesPage'), 'DeliveryReceiptPage')
const DeliveryPreparationPage = page(() => import('./delivery/DeliveryPreparationPage'), 'DeliveryPreparationPage')

const loadingView = <div className="d-flex align-items-center gap-2 text-secondary p-4" role="status"><span className="spinner-border spinner-border-sm" aria-hidden="true" />Cargando…</div>

function AppLayout() {
  const { user, logout, hasPermission } = useAuth()
  const [collapsed, setCollapsed] = useState(false)
  const [mobileOpen, setMobileOpen] = useState(false)
  const generalView = user?.registration_general_view ?? hasPermission('campaign_registrations.view')
  const generalCreate = user?.registration_general_create ?? hasPermission('campaign_registrations.create')
  const inventory = hasPermission('inventory.manage')
  const groups = [
    { label: 'Resumen', links: [
      { to: '/', label: 'Inicio', Icon: House, show: true },
    ] },
    { label: 'Gestión de campaña', links: [
      { to: '/campaigns', label: 'Campañas', Icon: CalendarDays, show: hasPermission('campaigns.view') },
      { to: '/locations', label: 'Territorios y puntos', Icon: MapPin, show: hasPermission('sectors.view') },
      { to: '/organizations', label: 'Organizaciones', Icon: Landmark, show: hasPermission('organizations.manage') && hasPermission('sectors.manage') },
      { to: '/registrations', label: 'Inscripciones', Icon: ClipboardList, show: generalView },
      { to: '/portal', label: 'Postulaciones', Icon: ClipboardList, show: (!generalView && hasPermission('campaign_registrations.view')) || ((!generalView || !generalCreate) && hasPermission('campaign_registrations.create')) },
      { to: '/admin/validacion', label: 'Validación municipal', Icon: ListChecks, show: hasPermission('campaign_registrations.review') && generalView },
      { to: '/admin/solicitudes-rechazo', label: 'Solicitudes', Icon: ListChecks, show: hasPermission('campaign_registrations.rejection.review') },
      { to: '/portal/rechazo', label: 'Solicitar rechazo', Icon: ListChecks, show: !hasPermission('campaign_registrations.rejection.review') && hasPermission('campaign_registrations.rejection.request') },
    ] },
    { label: 'Inventario', links: [
      { to: '/toys', label: 'Abastecimiento', Icon: Gift, show: inventory },
    ] },
    { label: 'Distribución', links: [
      { to: '/toy-assignments', label: 'Asignaciones', Icon: Boxes, show: inventory && generalView },
      { to: '/deliveries', label: 'Entregas', Icon: Truck, show: hasPermission('deliveries.register') },
    ] },
    { label: 'Administración', links: [
      { to: '/admin/users', label: 'Usuarios', Icon: UsersRound, show: hasPermission('users.view') },
      { to: '/admin/roles', label: 'Roles y permisos', Icon: ShieldCheck, show: hasPermission('permissions.manage') },
      { to: '/admin/audit', label: 'Auditoría', Icon: ScrollText, show: hasPermission('audit.view') },
    ] },
    { label: 'Informes', links: [
      { to: '/reports', label: 'Reportes', Icon: FileBarChart2, show: hasPermission('reports.view') },
    ] },
  ]

  async function signOut() {
    try {
      await logout()
    } catch {
      window.location.assign('/login')
    }
  }

  return (
    <div className="app-shell">
      <a className="visually-hidden-focusable position-absolute z-3 bg-white p-2" href="#contenido-principal">Saltar al contenido</a>
      <header className="app-navbar admin-header">
        <Link className="brand-lockup" to="/"><span className="brand-icon"><Gift size={20} aria-hidden="true" /></span><span>Navidad Solidaria<small>Municipal</small></span></Link>
        <div className="header-account">
          <div className="header-account-info"><strong>{user?.name}</strong><small>{user?.roles.join(', ')}</small></div>
          <button className="btn btn-outline-light btn-sm header-button" onClick={() => void signOut()} type="button"><LogOut size={15} aria-hidden="true" />Cerrar sesión</button>
          <button className="btn btn-outline-light btn-sm header-button d-none d-lg-inline-flex" type="button" aria-controls="navegacion-principal" aria-expanded={!collapsed} aria-label={collapsed ? 'Expandir menú' : 'Contraer menú'} onClick={() => setCollapsed(!collapsed)}><Menu size={20} aria-hidden="true" /></button>
          <button className="btn btn-outline-light btn-sm header-button d-lg-none" type="button" aria-controls="navegacion-principal" aria-expanded={mobileOpen} aria-label={mobileOpen ? 'Cerrar menú' : 'Abrir menú'} onClick={() => setMobileOpen(!mobileOpen)}><Menu size={20} aria-hidden="true" /></button>
        </div>
      </header>
      <div className={'admin-layout' + (collapsed ? ' is-collapsed' : '') + (mobileOpen ? ' is-mobile-open' : '')}>
        <aside className="app-sidebar" id="navegacion-principal">
          <nav aria-label="Navegación principal">
            {groups.map(({ label, links }) => {
              const available = links.filter((link) => link.show)
              return available.length > 0 && <div className="nav-group" key={label}>
                <p className="nav-group-title">{label}</p>
                {available.map(({ to, label: name, Icon }) => <NavLink className="nav-link" key={to} to={to} end={to === '/' || to === '/portal'} title={name} onClick={() => setMobileOpen(false)}>
                  <Icon size={17} aria-hidden="true" /><span className="nav-label">{name}</span>
                </NavLink>)}
              </div>
            })}
          </nav>
        </aside>
        <main className="app-main" id="contenido-principal" tabIndex={-1}><Suspense fallback={loadingView}><Outlet /></Suspense></main>
      </div>
    </div>
  )
}

function HomePage() {
  const { user, hasPermission } = useAuth()
  if (hasPermission('reports.municipal') && hasPermission('reports.view')) return <HomeDashboard />

  const shortcuts = [
    { show: hasPermission('campaigns.view'), title: 'Campañas', text: 'Consulta periodos, estados y fechas de inscripción.', to: '/campaigns' },
    { show: hasPermission('campaign_registrations.view'), title: 'Inscripciones', text: 'Registra niños y adultos responsables y consulta sus códigos.', to: '/registrations' },
    { show: hasPermission('inventory.manage'), title: 'Abastecimiento', text: 'Consulta el inventario disponible por punto.', to: '/toys' },
    { show: hasPermission('deliveries.register'), title: 'Entregas', text: 'Confirma la entrega de juguetes con firma y comprobante.', to: '/deliveries' },
  ].filter((item) => item.show)

  return (
    <section className="content-narrow">
      <p className="text-success fw-semibold mb-1">Resumen</p>
      <h1 className="h2 mb-3">Hola, {user?.name}</h1>
      <p className="text-secondary">Las secciones disponibles dependen de tu rol.</p>
      <div className="row g-3 mt-3">
        {shortcuts.map((item) => <div className="col-12 col-md-6" key={item.to}><div className="card border-0 shadow-sm h-100"><div className="card-body">
          <h2 className="h5">{item.title}</h2><p className="text-secondary">{item.text}</p><Link className="btn btn-outline-success" to={item.to}>Abrir</Link>
        </div></div></div>)}
      </div>
    </section>
  )
}

function AppRoutes() {
  const { hasPermission, user } = useAuth()
  const portal = usesRegistrationPortal(user)
  const generalView = user?.registration_general_view ?? hasPermission('campaign_registrations.view')
  // El alcance viene de los permisos del rol, no de su nombre.
  const pointDeliverer = Boolean(user?.scopes?.includes('scope.delivery_point'))
  return (
    <Routes>
      <Route path="/login" element={<LoginPage />} />
      <Route path="/forgot-password" element={<ForgotPasswordPage />} />
      <Route path="/reset-password" element={<ResetPasswordPage />} />
      <Route element={<ProtectedRoute />}>
        <Route element={portal || pointDeliverer ? <PortalLayout /> : <AppLayout />}>
          <Route index element={portal ? <PortalHome /> : pointDeliverer ? (hasPermission('deliveries.register') ? <DeliveriesPage /> : <section><h1>Entregas</h1><p>La operación requiere una asignación de punto autorizada.</p></section>) : <HomePage />} />
          <Route path="/portal" element={portal ? <PortalHome /> : <Navigate to="/" replace />} />
          <Route element={<PermissionRoute permission="campaign_registrations.rejection.request" />}>
            <Route path="/portal/rechazo" element={portal ? <PortalRejection /> : <Navigate to="/" replace />} />
          </Route>
          <Route element={<PermissionRoute permission="campaign_registrations.rejection.review" />}>
            <Route path="/admin/solicitudes-rechazo" element={<RejectionReviewPage />} />
          </Route>
          <Route element={<PermissionRoute permission="campaign_registrations.create" />}>
            <Route path="/portal/nueva" element={portal ? <PortalWizard /> : <Navigate to="/" replace />} />
          </Route>
          <Route element={<PermissionRoute permission="campaign_registrations.view" />}>
            <Route path="/portal/consulta" element={portal ? <PortalLookup /> : <Navigate to="/" replace />} />
          </Route>
          <Route element={<PermissionRoute permission="reports.view" />}>
            <Route path="/reports" element={<ReportsHub />} />
          </Route>
          <Route path="/dashboard" element={<Navigate to="/" replace />} />
          <Route path="/statistics" element={<Navigate to="/reports?vista=estadisticas" replace />} />
          <Route path="/planning" element={<Navigate to="/reports?vista=planificacion" replace />} />
          <Route path="/accountability" element={<Navigate to="/reports?vista=rendicion" replace />} />
          <Route element={<PermissionRoute permission="audit.view" />}>
            <Route path="/admin/audit" element={<AuditPage />} />
          </Route>
          <Route element={<PermissionRoute permission="users.view" />}>
            <Route path="/admin/users" element={<AdminUsersPage />} />
          </Route>
          <Route element={<PermissionRoute permission="permissions.manage" />}>
            <Route path="/admin/roles" element={<RolesPage />} />
          </Route>
          <Route element={<PermissionRoute permission="campaigns.view" />}>
            <Route path="/campaigns" element={<CampaignsPage />} />
          </Route>
          <Route element={<PermissionRoute permission="sectors.manage" />}>
            <Route path="/organizations" element={hasPermission('organizations.manage') ? <OrganizationsPage /> : <Navigate to="/" replace />} />
          </Route>
          <Route element={<PermissionRoute permission="sectors.view" />}>
            <Route path="/locations" element={<LocationsPage />} />
          </Route>
          <Route element={<PermissionRoute permission="campaign_registrations.view" />}>
            <Route path="/registrations" element={generalView ? <CampaignRegistrationsPage /> : <Navigate to="/portal" replace />} />
            <Route path="/admin/validacion" element={generalView && hasPermission('campaign_registrations.review') ? <MunicipalReviewPage /> : <Navigate to="/" replace />} />
          </Route>
          <Route element={<PermissionRoute permission="inventory.manage" />}>
            <Route path="/toys" element={<OperationalStockPage />} />
          </Route>
          <Route element={<PermissionRoute permission="campaign_registrations.view" />}>
            <Route element={<PermissionRoute permission="inventory.manage" />}>
              <Route path="/toy-assignments" element={generalView ? <DeliveryPreparationPage key="assignments" /> : <Navigate to="/portal" replace />} />
            </Route>
          </Route>
          <Route element={<PermissionRoute permission="deliveries.register" />}>
            <Route path="/deliveries" element={<DeliveriesPage />} />
            <Route path="/delivery-history" element={<DeliveryHistoryPage />} />
            <Route path="/delivery-receipts/:id" element={<DeliveryReceiptPage />} />
          </Route>
        </Route>
      </Route>
      <Route path="*" element={<Navigate to="/" replace />} />
    </Routes>
  )
}

export default function App() {
  return (
    <AuthProvider>
      <BrowserRouter>
        <Suspense fallback={loadingView}><AppRoutes /></Suspense>
      </BrowserRouter>
    </AuthProvider>
  )
}
