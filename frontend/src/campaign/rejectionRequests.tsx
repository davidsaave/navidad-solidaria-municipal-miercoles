import { CheckCircle2, Clock3, XCircle } from 'lucide-react'
import { useEffect, useRef, useState, type FormEvent } from 'react'
import { isAxiosError } from 'axios'
import { Link } from 'react-router-dom'
import { api, responseMessage } from '../lib/api'

type Summary = { code: string; status: string; requested_at: string; resolved_at: string | null }
type Review = Summary & { id: number; child: string; requester: string; reason: string; reviewer: string | null; justification: string | null; eligible: boolean; can_resolve: boolean }
type Page<T> = { data: T[]; current_page: number; last_page: number }
type Decision = 'aprobada' | 'denegada'
type Eligible = { code: string; campaign: string }

const statuses: Record<string, string> = { pendiente: 'Pendiente', aprobada: 'Aceptada', denegada: 'Rechazada' }
const date = new Intl.DateTimeFormat('es-CL', { dateStyle: 'medium', timeStyle: 'short' })

function rejectionError(error: unknown) {
  if (isAxiosError(error)) {
    if (error.response?.status === 403) return 'Tu cuenta no tiene permiso para esta acción.'
    if (error.response?.status === 404) return 'No se encontró la postulación o solicitud dentro de tu alcance.'
  }
  return responseMessage(error)
}

function useRequestPage<T>(endpoint: string, page: number, revision: number, view?: 'pending' | 'accepted' | 'denied') {
  const [state, setState] = useState<{ key: string; data?: Page<T>; error?: string }>()
  const key = `${endpoint}|${page}|${revision}|${view ?? ''}`

  useEffect(() => {
    const controller = new AbortController()
    api.get<Page<T>>(endpoint, { params: { page, view }, signal: controller.signal })
      .then(({ data }) => { if (!controller.signal.aborted) setState({ key, data }) })
      .catch((error: unknown) => { if (!controller.signal.aborted) setState({ key, error: rejectionError(error) }) })
    return () => controller.abort()
  }, [endpoint, page, view, key])

  return state?.key === key ? state : undefined
}

function Pagination({ page, last, change }: { page: number; last?: number; change: (page: number) => void }) {
  if (page === 1 && (last ?? 1) < 2) return null
  return <nav className="d-flex gap-2 align-items-center" aria-label="Páginas de solicitudes">
    <button type="button" className="btn btn-outline-secondary" disabled={page === 1} onClick={() => change(page - 1)}>Anterior</button>
    <span>Página {page}</span>
    <button type="button" className="btn btn-outline-secondary" disabled={page >= (last ?? page)} onClick={() => change(page + 1)}>Siguiente</button>
  </nav>
}

export function PortalRejection() {
  const [code, setCode] = useState('')
  const [match, setMatch] = useState<Eligible>()
  const [reason, setReason] = useState('')
  const [confirmation, setConfirmation] = useState(false)
  const [error, setError] = useState('')
  const [notice, setNotice] = useState('')
  const [busy, setBusy] = useState(false)
  const [page, setPage] = useState(1)
  const [revision, setRevision] = useState(0)
  const state = useRequestPage<Summary>('/api/portal/rejections', page, revision)

  async function lookup(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    if (!code.trim() || busy) return
    setBusy(true)
    setError('')
    setNotice('')
    try {
      const { data } = await api.post<{ data: Eligible }>('/api/portal/rejections/lookup', { code: code.trim() })
      setMatch(data.data)
    } catch (error) {
      setError(rejectionError(error))
    } finally {
      setBusy(false)
    }
  }

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    if (!match || !reason.trim() || busy) return
    if (!confirmation) { setConfirmation(true); return }
    setBusy(true)
    setError('')
    try {
      await api.post('/api/portal/rejections', { code: match.code, reason: reason.trim() })
      setNotice(`${match.code} · Solicitud pendiente de revisión.`)
      setCode('')
      setMatch(undefined)
      setReason('')
      setConfirmation(false)
      setPage(1)
      setRevision((current) => current + 1)
    } catch (error) {
      setError(rejectionError(error))
    } finally {
      setBusy(false)
    }
  }

  return <section className="content-narrow">
    <Link to="/portal">Volver a postulaciones</Link>
    <h1 className="mt-3">Solicitar rechazo</h1>
    {error && <p className="alert alert-danger" role="alert">{error}</p>}
    {notice && <p className="alert alert-success" role="status">{notice}</p>}
    {!match ? <form className="card card-body mb-4" onSubmit={(event) => void lookup(event)}>
      <label className="form-label d-block">Código de inscripción
        <input required maxLength={32} className="form-control form-control-lg mt-1" value={code} disabled={busy} onChange={(event) => setCode(event.target.value)} />
      </label>
      <div><button type="submit" className="btn btn-success btn-lg" disabled={busy || !code.trim()}>Buscar postulación</button></div>
    </form> : <form className="card card-body mb-4" onSubmit={(event) => void submit(event)}>
      <h2 className="h5">{match.code}</h2>
      <p>{match.campaign}</p>
      <label className="form-label d-block">Motivo de la solicitud
        <textarea required maxLength={1000} className="form-control mt-1" rows={3} disabled={busy || confirmation} value={reason} onChange={(event) => setReason(event.target.value)} />
      </label>
      {confirmation && <p className="alert alert-info" role="status">Confirma el envío para revisión. La inscripción conserva su estado.</p>}
      <div className="d-flex flex-wrap gap-2">
        <button type="submit" className="btn btn-success btn-lg" disabled={busy || !reason.trim()}>{confirmation ? 'Confirmar solicitud' : 'Revisar solicitud'}</button>
        <button type="button" className="btn btn-outline-secondary btn-lg" disabled={busy} onClick={() => {
          if (confirmation) setConfirmation(false)
          else { setMatch(undefined); setReason(''); setError('') }
        }}>{confirmation ? 'Editar motivo' : 'Buscar otro código'}</button>
      </div>
    </form>}
    <h2 className="h4">Mis solicitudes</h2>
    {!state && <p role="status">Cargando solicitudes…</p>}
    {state?.error && <p role="alert" className="alert alert-danger">{state.error}</p>}
    {state?.data?.data.length === 0 && <p>Sin solicitudes en esta página.</p>}
    {state?.data?.data.map((item, index) => <article className="card card-body mb-2" key={item.code + item.requested_at + index}>
      <h3 className="h6 mb-1">{item.code}</h3>
      <p className="mb-1"><RejectionStatus status={item.status} /></p>
      <small>{date.format(new Date(item.resolved_at ?? item.requested_at))}</small>
    </article>)}
    <Pagination page={page} last={state?.data?.last_page} change={setPage} />
  </section>
}

export function RejectionReviewPage() {
  const [view, setView] = useState<'pending' | 'accepted' | 'denied'>('pending')
  const [page, setPage] = useState(1)
  const [revision, setRevision] = useState(0)
  const [selected, setSelected] = useState<{ item: Review; decision: Decision }>()
  const [justification, setJustification] = useState('')
  const [error, setError] = useState('')
  const [notice, setNotice] = useState('')
  const [busy, setBusy] = useState(false)
  const confirmationTitle = useRef<HTMLHeadingElement>(null)
  const state = useRequestPage<Review>('/api/registration-rejections', page, revision, view)
  useEffect(() => { if (selected) confirmationTitle.current?.focus() }, [selected])

  function start(item: Review, decision: Decision) {
    setSelected({ item, decision })
    setJustification('')
    setError('')
    setNotice('')
  }

  async function resolve(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    if (!selected || !justification.trim() || busy) return
    setBusy(true)
    setError('')
    try {
      await api.post(`/api/registration-rejections/${selected.item.id}/decision`, { decision: selected.decision, justification: justification.trim() })
      setNotice(`${statuses[selected.decision]}. La inscripción conserva su estado.`)
      setSelected(undefined)
      setRevision((current) => current + 1)
    } catch (error) {
      setError(rejectionError(error))
      if (isAxiosError(error) && error.response?.status === 409) setSelected(undefined)
      setRevision((current) => current + 1)
    } finally {
      setBusy(false)
    }
  }

  return <section>
    <h1 className="h3 mb-3">Solicitudes</h1>
    <p>La decisión administrativa se registra en la solicitud. La anulación de una inscripción corresponde a otro procedimiento.</p>
    <div className="d-flex flex-wrap gap-2 mb-3" aria-label="Vista de solicitudes">
      {(['pending', 'accepted', 'denied'] as const).map((tab) => <button key={tab} type="button" disabled={busy} aria-pressed={view === tab}
        className={view === tab ? 'btn btn-success' : 'btn btn-outline-success'}
        onClick={() => { setView(tab); setPage(1); setSelected(undefined); setError(''); setNotice('') }}>
        {({ pending: 'Pendientes', accepted: 'Aceptadas', denied: 'Rechazadas' })[tab]}
      </button>)}
    </div>
    {(error || state?.error) && <p className="alert alert-danger" role="alert">{error || state?.error}</p>}
    {notice && <p className="alert alert-success" role="status">{notice}</p>}
    {selected && <form className="card card-body border-success mb-3" onSubmit={(event) => void resolve(event)}>
      <h2 ref={confirmationTitle} tabIndex={-1} className="h5">Confirmar {selected.decision === 'aprobada' ? 'aprobación' : 'denegación'} · {selected.item.code}</h2>
      <label className="form-label d-block">{selected.decision === 'denegada' ? 'Motivo del rechazo' : 'Justificación de la decisión'}
        <textarea className="form-control mt-1" rows={3} maxLength={1000} required disabled={busy} value={justification} onChange={(event) => setJustification(event.target.value)} />
      </label>
      <div className="d-flex gap-2">
        <button type="submit" className="btn btn-success" disabled={busy || !justification.trim()}>Confirmar decisión</button>
        <button type="button" className="btn btn-outline-secondary" disabled={busy} onClick={() => setSelected(undefined)}>Cancelar</button>
      </div>
    </form>}
    {!state && <p role="status">Cargando solicitudes…</p>}
    {state?.data?.data.length === 0 && <p>Sin solicitudes en esta página.</p>}
    {state?.data?.data.map((item) => <article key={item.id} className="card card-body mb-3">
      <h2 className="h5">{item.code} · {item.child}</h2>
      <p className="mb-1"><RejectionStatus status={item.status} /> · <strong>{item.requester}</strong></p>
      <p className="small text-secondary mb-2">{date.format(new Date(item.requested_at))}</p>
      <p className="text-break mb-2"><strong>Motivo</strong> · {item.reason}</p>
      {item.resolved_at && <p className="text-break mb-0"><strong>Resolución</strong> · {item.reviewer} · {date.format(new Date(item.resolved_at))} · {item.justification}</p>}
      {view === 'pending' && !item.eligible && <p className="text-danger">La postulación ya no cumple los requisitos para aprobar.</p>}
      {item.can_resolve && <div className="d-flex gap-2">
        <button type="button" className="btn btn-outline-success" disabled={busy || !item.eligible} onClick={() => start(item, 'aprobada')}>Aceptar</button>
        <button type="button" className="btn btn-outline-danger" disabled={busy} onClick={() => start(item, 'denegada')}>Rechazar</button>
      </div>}
    </article>)}
    <Pagination page={page} last={state?.data?.last_page} change={(next) => { setPage(next); setSelected(undefined) }} />
  </section>
}

export function RejectionStatus({ status }: { status: string }) {
  const Icon = status === 'denegada' ? XCircle : status === 'aprobada' ? CheckCircle2 : Clock3
  return <span className="state-pill" data-tone={status === 'denegada' ? 'danger' : status === 'aprobada' ? 'success' : 'warning'}><Icon size={15} aria-hidden="true" />{statuses[status] ?? status}</span>
}
