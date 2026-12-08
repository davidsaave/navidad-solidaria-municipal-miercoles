import { useState, type FormEvent } from 'react'
import { Link, useSearchParams } from 'react-router-dom'
import { api, responseMessage } from '../lib/api'
import { useInventoryOptions, useInventoryPage } from '../inventory/inventoryApi'
import { validationLabel, validationLabels } from './municipalValidation'

type Entry = {
  id: number; code: string; child: string; birth_date: string; age: number; age_group: string | null; sex: string | null;
  campaign: string; territory: string; organization: string | null; point: string; status: string; validation_status: string | null
}
type Match = {
  id: number; registration_id: number; resolution: string | null; first_name: string; last_name: string; second_last_name: string | null; birth_date: string;
  source_first_name: string; source_last_name: string; source_second_last_name: string | null; source_birth_date: string
  document_type?: string | null; same_document?: boolean
}
type Result = Entry & {
  matches: Match[]; history: { id: number; actor: string; decision: string; reason: string | null; decided_at: string }[]
  document_type?: string | null; duplicate_justification?: string | null
}
const documentNames: Record<string, string> = { rut: 'RUT', ipe: 'IPE' }
const initialFilter = { status: 'pending', campaign_id: '', sector_id: '', organization_id: '', search: '' }
const decisionLabels: Record<string, string> = { validated: 'Validado', observed: 'Observado', distinct: 'Personas distintas', duplicate: 'Duplicado confirmado' }

export function MunicipalReviewPage() {
  const [params] = useSearchParams()
  const planning = params.get('planning') === '1'
  const planningFilters = new URLSearchParams(params)
  planningFilters.delete('planning')
  const campaigns = useInventoryOptions(planning ? null : '/api/campaigns')
  const territories = useInventoryOptions(planning ? null : '/api/sectors')
  const organizations = useInventoryOptions(planning ? null : '/api/organizations')
  const [draft, setDraft] = useState(initialFilter)
  const [filters, setFilters] = useState(initialFilter)
  const [page, setPage] = useState(1)
  const [revision, setRevision] = useState(0)
  const [entry, setEntry] = useState<Result>()
  const [decision, setDecision] = useState('validated')
  const [reason, setReason] = useState('')
  const [match, setMatch] = useState('')
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')
  const selection = planning ? { ...Object.fromEntries(params), search: filters.search, page } : { ...filters, page }
  const result = useInventoryPage<Entry>('/api/municipal-reviews', selection, revision, true)

  async function open(id: number) {
    setBusy(true)
    setError('')
    try {
      const { data } = await api.get<{ data: Result }>('/api/municipal-reviews/' + id)
      setEntry(data.data)
      setDecision('validated')
      setReason('')
      setMatch('')
    } catch (reason) {
      setError(responseMessage(reason))
    } finally {
      setBusy(false)
    }
  }

  async function save(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    if (!entry || busy) return
    const resolution = decision === 'distinct' || decision === 'duplicate'
    const selected = entry.matches.find((item) => String(item.id) === match)
    setBusy(true)
    setError('')
    try {
      const id = resolution ? selected?.registration_id : entry.id
      const { data } = await api.post<{ data: Result }>('/api/municipal-reviews/' + id + '/decisions', {
        decision, reason: reason.trim() || null, match_id: resolution ? Number(match) : undefined,
      })
      setEntry(data.data)
      setReason('')
      setMatch('')
      setRevision((value) => value + 1)
    } catch (reason) {
      setError(responseMessage(reason))
    } finally {
      setBusy(false)
    }
  }

  return <section>
    <h1 className="h3">Validación municipal</h1>
    {(error || result?.error) && <p role="alert" className="alert alert-danger">{error || result?.error}</p>}
    <form className="row g-2 mb-3" onSubmit={(event) => { event.preventDefault(); setFilters(draft); setPage(1) }}>
      {planning ? <p className="col-12 text-secondary mb-1">Filtros de planificación aplicados. <Link to={'/reports?vista=planificacion&' + planningFilters.toString()}>Volver a Planificación</Link></p> : <>
      <label className="col-sm-6 col-lg form-label">Revisión<select className="form-select" value={draft.status} onChange={(event) => setDraft({ ...draft, status: event.target.value })}>
        {Object.entries(validationLabels).map(([id, label]) => <option key={id} value={id}>{label}</option>)}
      </select></label>
      {([['campaign_id', 'Campaña', campaigns], ['sector_id', 'Territorio', territories], ['organization_id', 'Organización', organizations]] as const).map(([key, label, data]) =>
        <label className="col-sm-6 col-lg form-label" key={key}>{label}<select className="form-select" value={draft[key]} onChange={(event) => setDraft({ ...draft, [key]: event.target.value })}>
          <option value="">Todos</option>{data?.options.map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}
        </select></label>)}</>}
      <label className="col-sm-8 col-lg form-label">Nombre o código<input className="form-control" value={draft.search} onChange={(event) => setDraft({ ...draft, search: event.target.value })} /></label>
      <div className="col-sm-auto align-self-center"><button className="btn btn-outline-success">Buscar</button></div>
    </form>
    <div className="table-responsive">
      <table className="table align-middle">
        <thead><tr><th>Código</th><th>Beneficiario</th><th>Organización</th><th>Validación</th><th>Acción</th></tr></thead>
        <tbody>{result?.page?.data.map((row) => <tr key={row.id}>
          <td>{row.code}</td><td>{row.child}</td><td>{row.organization ?? row.territory}</td><td>{validationLabel(row.validation_status)}</td>
          <td><button className="btn btn-outline-success" disabled={busy} onClick={() => void open(row.id)}>Revisar</button></td>
        </tr>)}</tbody>
      </table>
    </div>
    {!result && <p role="status">Cargando inscripciones…</p>}
    {result?.page?.data.length === 0 && <p>No hay inscripciones para estos filtros.</p>}
    {result?.page && result.page.last_page > 1 && <nav className="d-flex gap-2 mb-3" aria-label="Páginas de revisión">
      <button className="btn btn-outline-secondary" disabled={page === 1} onClick={() => setPage(page - 1)}>Anterior</button>
      <button className="btn btn-outline-secondary" disabled={page === result.page.last_page} onClick={() => setPage(page + 1)}>Siguiente</button>
    </nav>}
    {entry && <article className="card card-body">
      <h2 className="h5">{entry.child} · {entry.code}</h2>
      <p>{entry.birth_date} · {entry.age} años · {entry.age_group ?? 'Sin rango'} · Sexo {entry.sex ?? 'sin informar'}</p>
      <p>{entry.campaign} · {entry.territory} · {entry.organization ?? 'Sin organización registrada'} · {entry.point}</p>
      <p>{validationLabel(entry.validation_status)} · Estado operativo {entry.status} · Documento {entry.document_type ? documentNames[entry.document_type] ?? entry.document_type : 'no registrado'}</p>
      {entry.duplicate_justification && <div className="alert alert-warning">
        <strong>Duplicidad justificada al inscribir:</strong> {entry.duplicate_justification}
      </div>}
      {entry.matches.length > 0 && <>
        <h3 className="h6">Coincidencias detectadas</h3>
        <ul>{entry.matches.map((item) => <li key={item.id}>
          {item.first_name} {item.last_name} {item.second_last_name ?? ''} ({item.birth_date})
          {item.same_document && <span className="badge text-bg-danger ms-2">Mismo {item.document_type ? documentNames[item.document_type] ?? 'documento' : 'documento'}</span>}
          {item.resolution && <span className="badge text-bg-secondary ms-2">{decisionLabels[item.resolution] ?? item.resolution}</span>}
        </li>)}</ul>
      </>}
      <form onSubmit={(event) => void save(event)}>
        <label className="form-label w-100">Decisión<select className="form-select" value={decision} onChange={(event) => setDecision(event.target.value)}>
          {Object.entries(decisionLabels).map(([id, label]) => <option key={id} value={id}>{label}</option>)}
        </select></label>
        {(decision === 'distinct' || decision === 'duplicate') && <label className="form-label w-100">Coincidencia<select className="form-select" required value={match} onChange={(event) => setMatch(event.target.value)}>
          <option value="">Selecciona una coincidencia</option>{entry.matches.filter((item) => item.resolution === null && (decision !== 'duplicate' || item.registration_id === entry.id)).map((item) =>
            <option key={item.id} value={item.id}>{item.source_first_name} {item.source_last_name} ({item.source_birth_date}) · {item.first_name} {item.last_name} ({item.birth_date})</option>)}
        </select></label>}
        {decision === 'observed' && <p className="small text-secondary">El Encargado autorizado puede leer esta observación. Evita incluir datos de otras personas.</p>}
        <label className="form-label w-100">Motivo<textarea className="form-control" maxLength={1000} required={decision !== 'validated'} value={reason} onChange={(event) => setReason(event.target.value)} /></label>
        <div className="d-flex flex-wrap gap-2"><button className="btn btn-success" disabled={busy}>Guardar decisión</button>
          <button type="button" className="btn btn-outline-secondary" onClick={() => setEntry(undefined)}>Cerrar revisión</button></div>
      </form>
      <h3 className="h6 mt-4">Historial de decisiones</h3>
      <ul className="mb-0">{entry.history.map((item) => <li key={item.id}>{decisionLabels[item.decision]} · {item.actor} · {new Date(item.decided_at).toLocaleString('es-CL', { timeZone: 'America/Santiago' })}{item.reason && ' · ' + item.reason}</li>)}</ul>
      {!entry.history.length && <p className="mb-0">Sin decisiones municipales.</p>}
    </article>}
  </section>
}
