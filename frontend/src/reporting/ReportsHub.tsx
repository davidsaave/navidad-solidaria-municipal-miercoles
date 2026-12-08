import { lazy, Suspense } from 'react'
import { useSearchParams } from 'react-router-dom'
import { useAuth } from '../auth/useAuth'
import { ReportsPage } from './ReportingPages'

const MunicipalPlanningPage = lazy(async () => ({ default: (await import('./MunicipalPlanningPage')).MunicipalPlanningPage }))
const ProjectionPage = lazy(async () => ({ default: (await import('./ProjectionPage')).ProjectionPage }))

const views = [
  { key: 'estadisticas', label: 'Estadísticas', admin: true },
  { key: 'planificacion', label: 'Planificación de regalos', admin: true },
  { key: 'rendicion', label: 'Rendición municipal', admin: true },
  { key: 'proyeccion', label: 'Proyección de compras', admin: true },
  { key: 'exportacion', label: 'Reportes y exportación', admin: false },
] as const

export function ReportsHub() {
  const { user } = useAuth()
  const [params, setParams] = useSearchParams()
  const isAdmin = Boolean(user?.roles.includes('Administrador'))
  const available = views.filter((view) => !view.admin || isAdmin)
  const active = available.find((view) => view.key === params.get('vista')) ?? available[0]

  return <section>
    <p className="text-success fw-semibold mb-1">Informes</p>
    <h1 className="h2 mb-3">Reportes</h1>
    <ul className="nav nav-tabs mb-4" role="tablist">
      {available.map((view) => <li className="nav-item" key={view.key} role="presentation">
        <button className={'nav-link' + (view.key === active.key ? ' active' : '')} type="button" role="tab" aria-selected={view.key === active.key}
          onClick={() => setParams({ vista: view.key })}>{view.label}</button>
      </li>)}
    </ul>
    <Suspense fallback={<p className="text-secondary" role="status">Cargando…</p>}>
      {active.key === 'estadisticas' && <MunicipalPlanningPage key="statistics" mode="statistics" embedded />}
      {active.key === 'planificacion' && <MunicipalPlanningPage key="planning" mode="planning" embedded />}
      {active.key === 'rendicion' && <MunicipalPlanningPage key="accountability" mode="accountability" embedded />}
      {active.key === 'proyeccion' && <ProjectionPage />}
      {active.key === 'exportacion' && <ReportsPage embedded />}
    </Suspense>
  </section>
}
