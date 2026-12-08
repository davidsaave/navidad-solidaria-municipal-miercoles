import { useEffect, useState, type FormEvent } from 'react'
import { api, responseMessage } from '../lib/api'
import { queryString } from '../inventory/inventoryApi'
import { Pagination, ResultsState } from '../inventory/InventoryControls'
import { updatedAt, useAutoRefresh } from '../lib/useAutoRefresh'

type Log = {
  id: number; actor_name: string | null; event: string; label: string; critical: boolean
  subject_type: string | null; subject_id: number | null; metadata: Record<string, unknown>; created_at: string
}
type EventOption = { event: string; label: string; critical: boolean }
type Page<T> = { data: T[]; current_page: number; last_page: number; total: number }

const initial = { event: '', critical: '1', from: '', to: '' }
const subjects: Record<string, string> = {
  User: 'Usuario', Role: 'Rol', CampaignRegistration: 'Inscripción', Child: 'Niño o niña', Delivery: 'Entrega',
  Campaign: 'Campaña', Organization: 'Organización', DeliveryAuthorization: 'Autorización', Sector: 'Territorio', DeliveryPoint: 'Punto',
}

function detail(metadata: Record<string, unknown>) {
  return Object.entries(metadata).map(([key, value]) => key + ': ' + (Array.isArray(value) ? value.join(', ') : String(value))).join(' · ')
}

/** CR-08: consulta de auditoría. Es de solo lectura: la aplicación y la base de datos impiden modificar los registros. */
export function AuditPage() {
  const [events, setEvents] = useState<EventOption[]>([])
  const [draft, setDraft] = useState(initial)
  const [filters, setFilters] = useState({ ...initial, page: 1 })
  const tick = useAutoRefresh()
  const request = '/api/audit-logs?' + queryString(filters)
  const [result, setResult] = useState<{ request: string; page?: Page<Log>; error?: string; at?: Date }>()

  useEffect(() => {
    const controller = new AbortController()
    api.get<{ data: EventOption[] }>('/api/audit-logs/events', { signal: controller.signal })
      .then(({ data }) => setEvents(data.data)).catch(() => {})
    return () => controller.abort()
  }, [])

  useEffect(() => {
    const controller = new AbortController()
    api.get<Page<Log>>(request, { signal: controller.signal })
      .then(({ data }) => { if (!controller.signal.aborted) setResult({ request, page: data, at: new Date() }) })
      .catch((error: unknown) => {
        if (!controller.signal.aborted) setResult((previous) => previous?.request === request && previous.page ? previous : { request, error: responseMessage(error) })
      })
    return () => controller.abort()
  }, [request, tick])
  const current = result?.request === request ? result : undefined
  const page = current?.page
  const loadedAt = current?.at

  function apply(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    setFilters({ ...draft, page: 1 })
  }

  return <section>
    <p className="text-success fw-semibold mb-1">Administración</p>
    <h1 className="h2 mb-2">Auditoría</h1>
    <p className="text-secondary">Registro inmutable de las operaciones del sistema. Nadie puede editarlo ni borrarlo desde la aplicación.</p>
    <form className="card card-body border-0 shadow-sm mb-3" onSubmit={apply}>
      <div className="row g-2 align-items-end">
        <label className="col-12 col-md-4 form-label">Evento
          <select className="form-select mt-1" value={draft.event} onChange={(event) => setDraft({ ...draft, event: event.target.value })}>
            <option value="">Todos</option>
            {events.map((item) => <option key={item.event} value={item.event}>{item.label}{item.critical ? ' (crítico)' : ''}</option>)}
          </select></label>
        <label className="col-6 col-md-2 form-label">Desde
          <input type="date" className="form-control mt-1" value={draft.from} onChange={(event) => setDraft({ ...draft, from: event.target.value })} /></label>
        <label className="col-6 col-md-2 form-label">Hasta
          <input type="date" className="form-control mt-1" value={draft.to} onChange={(event) => setDraft({ ...draft, to: event.target.value })} /></label>
        <div className="col-12 col-md-2 form-check ms-2 mb-2">
          <input id="audit-critical" type="checkbox" className="form-check-input" checked={draft.critical === '1'}
            onChange={(event) => setDraft({ ...draft, critical: event.target.checked ? '1' : '' })} />
          <label className="form-check-label" htmlFor="audit-critical">Solo operaciones críticas</label>
        </div>
        <div className="col-auto mb-2"><button className="btn btn-success">Aplicar filtros</button></div>
      </div>
    </form>
    {loadedAt && <p className="small text-secondary" role="status">{updatedAt(loadedAt)}</p>}
    <ResultsState result={current} />
    {page?.data.length ? <div className="table-responsive"><table className="table align-middle bg-white">
      <thead><tr><th>Fecha</th><th>Operación</th><th>Responsable</th><th>Registro afectado</th><th>Detalle</th></tr></thead>
      <tbody>{page.data.map((log) => <tr key={log.id}>
        <td className="text-nowrap">{new Date(log.created_at).toLocaleString('es-CL', { timeZone: 'America/Santiago' })}</td>
        <td>{log.label}{log.critical && <span className="badge text-bg-warning ms-2">Crítica</span>}</td>
        <td>{log.actor_name ?? 'Sistema'}</td>
        <td>{log.subject_type ? (subjects[log.subject_type] ?? log.subject_type) + ' #' + log.subject_id : '—'}</td>
        <td className="small text-break">{detail(log.metadata) || '—'}</td>
      </tr>)}</tbody>
    </table></div> : null}
    <Pagination page={page} change={(value) => setFilters({ ...filters, page: value })} />
  </section>
}
