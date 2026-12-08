import { useEffect, useRef, useState, type FormEvent, type PointerEvent } from 'react'
import { Link, useParams } from 'react-router-dom'
import { useAuth } from '../auth/useAuth'
import { CircleCheck, Gift, RefreshCw } from 'lucide-react'
import { PickupDetails } from '../campaign/PickupDetails'
import { PickupQrScanner } from './PickupQrScanner'
import { IdCardScanner } from './IdCardScanner'
import { runFromIdScan, type IdScan } from './idCard'
import { pickupStatus, type Pickup, type Schedule } from '../campaign/pickup'
import { api, responseMessage } from '../lib/api'
import { Feedback, OptionSelect, Pagination, ResultsState } from '../inventory/InventoryControls'
import { useInventoryOptions, useInventoryPage } from '../inventory/inventoryApi'
import { localDate, useDeliveryAction, type Assignment, type Person } from './deliveryUi'

type Pending = { id: number; code: string; child_name: string; guardians: string[]; status: string; delivery_point: Person; pickup?: Pickup; assignments: Assignment[] }
type Lookup = {
  id: number; code: string; delivery_point: Person; guardians: (Person & { without_run?: boolean })[]
  child_name: string; toys: string[]
  status: string; ready?: boolean; pickup?: Pickup; validation_block?: string | null
  subsidiary_organizations?: Person[]
}
type History = {
  id: number; status: 'entregada' | 'anulada'; delivered_by: number; delivered_at: string; voided_at: string | null
  voided_by: number | null; void_approved_by: number | null; void_reason: string | null
  registration: { code: string; delivery_point: Person }; responsible_user: Person
  receipt?: { child_name_snapshot: string; recipient_name_snapshot: string; items_snapshot: { name: string }[] }
}
type Receipt = {
  receipt_uuid: string; registration_code_snapshot: string; child_name_snapshot: string; recipient_name_snapshot: string
  staff_name_snapshot: string; delivered_at: string; signature_mime_type: string | null; delivery_point: Person
  campaign?: string; sector?: string; organization?: string | null
  delivery_status: 'entregada' | 'anulada'; recipient_type?: string
  id_scan?: { format: 'qr' | 'pdf417'; scanned_at: string } | null
  subsidiary?: { justification: string; representative_name: string; organization: string | null; signed_at: string } | null
  items_snapshot: { name: string; sku: string; quantity: number }[]
}

type Summary = { name: string; address: string | null; pending: number; completed: number; schedules: (Schedule & { campaign: string })[] }

export function DeliveriesPage() {
  const { hasPermission, user } = useAuth()
  const deliverer = user?.scopes?.includes('scope.delivery_point') === true
  const staff = hasPermission('campaign_registrations.view') || deliverer
  const [code, setCode] = useState('')
  const [lookupRut, setLookupRut] = useState('')
  const [scanning, setScanning] = useState(false)
  const lookupRequest = useRef<AbortController | null>(null)
  useEffect(() => () => lookupRequest.current?.abort(), [])
  const [entry, setEntry] = useState<Lookup>()
  const confirming = useRef(false)
  const canvas = useRef<HTMLCanvasElement>(null)
  const [deliveryId, setDeliveryId] = useState<number>()
  const [revision, setRevision] = useState(0)
  const action = useDeliveryAction()

  const [summary, setSummary] = useState<Summary>()
  useEffect(() => {
    if (!staff) return
    let lastRefresh = 0
    const refresh = () => {
      const now = Date.now()
      if (document.visibilityState === 'visible' && now - lastRefresh > 500) {
        lastRefresh = now
        setRevision((value) => value + 1)
      }
    }
    const interval = window.setInterval(refresh, 15000)
    window.addEventListener('focus', refresh)
    document.addEventListener('visibilitychange', refresh)
    return () => {
      window.clearInterval(interval)
      window.removeEventListener('focus', refresh)
      document.removeEventListener('visibilitychange', refresh)
    }
  }, [staff])

  useEffect(() => {
    if (!deliverer) return
    const controller = new AbortController()
    api.get<{ data: Summary }>('/api/deliveries/summary', { signal: controller.signal })
      .then(({ data }) => setSummary(data.data))
      .catch(() => { if (!controller.signal.aborted) setSummary(undefined) })
    return () => controller.abort()
  }, [deliverer, revision])

  function lookup(value: string, qr = false) {
    if (lookupRequest.current) return
    const controller = new AbortController()
    lookupRequest.current = controller
    setEntry(undefined)
    setDeliveryId(undefined)
    void action.execute(async () => {
      const payload = qr ? { qr: value } : { code: value, recipient_rut: staff ? null : lookupRut }
      const response = await api.post<{ data: Lookup }>('/api/deliveries/lookup', payload, { signal: controller.signal })
      if (!controller.signal.aborted) {
        setEntry(response.data.data)
        if (qr) setCode(response.data.data.code)
      }
    }).finally(() => { lookupRequest.current = null })
  }

  function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    const drawing = canvas.current
    if (!drawing?.getContext('2d')?.getImageData(0, 0, drawing.width, drawing.height).data.some((value, index) => index % 4 === 3 && value > 0)) return
    if (!entry || confirming.current || !window.confirm('¿Confirmas la entrega y el descuento de las unidades reservadas?')) return
    const form = new FormData(event.currentTarget)
    const payload = new FormData()
    if (form.get('mode') === 'retiro_subsidiario') {
      payload.set('recipient_type', 'retiro_subsidiario')
      for (const field of ['subsidiary_justification', 'representative_name', 'representative_rut', 'representative_organization_id']) {
        payload.set(field, String(form.get(field) ?? '').trim())
      }
    } else {
      const [type, id] = String(form.get('recipient')).split(':')
      payload.set('recipient_type', type)
      payload.set('recipient_id', id)
      payload.set('recipient_rut', String(form.get('recipient_rut')))
    }
    if (form.get('id_scan_format')) {
      payload.set('id_scan_format', String(form.get('id_scan_format')))
      payload.set('id_scan_payload', String(form.get('id_scan_payload')))
    }
    const photo = form.get('photo')
    if (photo instanceof File && photo.size) payload.set('photo', photo)
    confirming.current = true
    void action.execute(async () => {
      const signature = await new Promise<Blob | null>((resolve) => drawing.toBlob(resolve, 'image/png'))
      if (!signature) throw new Error('No fue posible registrar la firma.')
      payload.set('signature', signature, 'firma.png')
      const response = await api.post<{ data: { delivery_id: number } }>('/api/campaign-registrations/' + entry.id + '/deliveries', payload)
      setDeliveryId(response.data.data.delivery_id)
      setEntry(undefined)
      setLookupRut('')
      setRevision((value) => value + 1)
    }, 'Entrega confirmada correctamente').finally(() => { confirming.current = false })
  }

  return <section>
    <div className="d-flex flex-wrap gap-3 align-items-center justify-content-between mb-4">
      <h1 className="h3 mb-0">Entregas</h1><Link className="btn btn-outline-success" to="/delivery-history">Entregas completadas</Link>
    </div>
    <Feedback error={action.error} notice={action.notice} />
    {action.busy && <p role="status">Procesando…</p>}
    {deliverer && summary && <section className="card card-body mb-3" aria-label="Tu punto de entrega">
      <h2 className="h5">{summary.name}</h2>
      {summary.schedules.length ? summary.schedules.map((schedule) => <div className="mb-2" key={schedule.campaign}>
        <strong>{schedule.campaign}</strong>
        <PickupDetails pickup={{ name: summary.name, address: summary.address, schedule }} />
      </div>) : <PickupDetails pickup={summary} />}
      <div className="d-flex flex-wrap gap-3 mt-2">
        <span><Gift size={17} className="me-2" aria-hidden="true" />{summary.pending} pendientes</span>
        <span><CircleCheck size={17} className="me-2" aria-hidden="true" />{summary.completed} completadas</span>
      </div>
    </section>}
    {deliveryId && <div className="mb-3 d-flex flex-wrap gap-2">
      {(hasPermission('deliveries.receipts.view') || hasPermission('deliveries.receipts.view_own'))
        && <Link className="btn btn-outline-success" to={'/delivery-receipts/' + deliveryId}>Ver comprobante</Link>}
      <Link className="btn btn-outline-secondary" to="/delivery-history">Entregas completadas</Link>
    </div>}
    <form className="card border-0 shadow-sm mb-4" onSubmit={(event) => { event.preventDefault(); if (!scanning) lookup(code) }}><div className="card-body">
      <fieldset className="row g-3" disabled={action.busy}>
        <div className="col-12 col-md-6"><label htmlFor="delivery-code" className="form-label">Código de inscripción</label>
          <input id="delivery-code" className="form-control" required maxLength={32} value={code} onChange={(event) => setCode(event.target.value)} /></div>
        {!staff && <div className="col-12 col-md-6"><label htmlFor="delivery-lookup-rut" className="form-label">RUT del receptor</label>
          <input id="delivery-lookup-rut" className="form-control" required maxLength={20} autoComplete="off" value={lookupRut} onChange={(event) => setLookupRut(event.target.value)} /></div>}
        <div className="col-12 d-flex flex-wrap gap-2">
          <button className="btn btn-success" type="submit" disabled={scanning}>Consultar inscripción</button>
          {deliverer && <button className="btn btn-outline-success" type="button" disabled={scanning} onClick={() => setScanning(true)}>Escanear QR</button>}
        </div>
      </fieldset>
    </div></form>
    {deliverer && scanning && <PickupQrScanner cancel={() => setScanning(false)} scanned={(value) => {
      setScanning(false)
      lookup(value, true)
    }} />}
    {entry?.pickup && <div className="card card-body mb-3">
      <strong>{entry.child_name} · {entry.code}</strong>
      <PickupDetails pickup={entry.pickup} />
      {entry.ready === false && <p className="alert alert-info mt-2 mb-0" role="status">{entry.validation_block ?? (pickupStatus(entry.status) + (entry.status === 'juguete_asignado' ? ' · Revisa la reserva y el apoderado autorizado.' : ''))}</p>}
    </div>}
    {entry && entry.ready !== false && <DeliveryForm key={entry.id} entry={entry} busy={action.busy} defaultRut={staff ? '' : lookupRut} canvas={canvas} submit={submit} />}
    {staff && <PendingDeliveries scoped={deliverer} revision={revision} refresh={() => setRevision((value) => value + 1)} busy={action.busy || scanning} select={(entry) => { setCode(entry.code); lookup(entry.code) }} />}
  </section>
}

function PendingDeliveries({ scoped, revision, refresh, busy, select }: { scoped: boolean; revision: number; refresh: () => void; busy: boolean; select: (entry: Pending) => void }) {
  const points = useInventoryOptions(scoped ? null : '/api/delivery-points')
  const [filters, setFilters] = useState({ page: 1, search: '', delivery_point_id: '' })
  const result = useInventoryPage<Pending>('/api/deliveries/pending', filters, revision, true)
  return <div className="card border-0 shadow-sm"><div className="card-body">
    <div className="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2"><h2 className="h5 mb-0">Entregas pendientes</h2><button className="btn btn-outline-success btn-sm" type="button" onClick={refresh}><RefreshCw size={15} className="me-1" aria-hidden="true" />Actualizar lista</button></div>
    <Feedback error={points?.error} />
    <div className="row g-3 mb-3">
      <div className="col-12 col-md-6"><label htmlFor="pending-search" className="form-label">Buscar por código</label>
        <input id="pending-search" className="form-control" maxLength={32} value={filters.search} onChange={(event) => setFilters({ ...filters, search: event.target.value, page: 1 })} /></div>
      {!scoped && <div className="col-12 col-md-6"><OptionSelect id="pending-point" label="Punto de entrega" value={filters.delivery_point_id}
        options={points?.options} change={(value) => setFilters({ ...filters, delivery_point_id: value, page: 1 })} /></div>}
    </div>
    <ResultsState result={result} />
    {result?.page?.data.length ? <div className="table-responsive"><table className="table align-middle">
      <thead><tr><th>Inscripción</th><th>Niño</th><th>Apoderado</th><th>Punto</th><th>Juguetes reservados</th><th>Estado</th><th><span className="visually-hidden">Acción</span></th></tr></thead>
      <tbody>{result.page.data.map((entry) => <tr key={entry.id}><td>{entry.code}</td><td>{entry.child_name}</td><td>{entry.guardians.join(', ')}</td><td><PickupDetails pickup={entry.pickup ?? entry.delivery_point} /></td>
        <td>{entry.assignments.map((assignment) => assignment.inventory_balance.toy.name + ' × ' + assignment.quantity).join(', ')}</td><td>Pendiente</td>
        <td><button type="button" className="btn btn-sm btn-outline-success" disabled={busy} onClick={() => select(entry)}>Confirmar entrega</button></td>
      </tr>)}</tbody>
    </table></div> : null}
    <Pagination page={result?.page} change={(page) => setFilters({ ...filters, page })} />
  </div></div>
}

function DeliveryForm({ entry, busy, defaultRut, canvas, submit }: { entry: Lookup; busy: boolean; defaultRut: string; canvas: { current: HTMLCanvasElement | null }; submit: (event: FormEvent<HTMLFormElement>) => void }) {
  const [recipient, setRecipient] = useState('')
  const [mode, setMode] = useState<'apoderado' | 'retiro_subsidiario'>('apoderado')
  const [recipientRut, setRecipientRut] = useState(defaultRut)
  const [representativeRut, setRepresentativeRut] = useState('')
  const [justification, setJustification] = useState('')
  const [scanning, setScanning] = useState(false)
  const [idScan, setIdScan] = useState<IdScan>()
  const pointer = useRef<number | null>(null)
  const [signed, setSigned] = useState(false)
  const subsidiary = mode === 'retiro_subsidiario'
  const organizations = entry.subsidiary_organizations ?? []

  function changeMode(value: typeof mode) {
    setMode(value)
    setIdScan(undefined)
  }

  function draw(event: PointerEvent<HTMLCanvasElement>, start: boolean) {
    if (start ? !event.isPrimary || event.button !== 0 || pointer.current !== null : pointer.current !== event.pointerId) return
    const field = event.currentTarget
    const context = field.getContext('2d')
    if (!context) return
    const box = field.getBoundingClientRect()
    const x = (event.clientX - box.left) * field.width / box.width
    const y = (event.clientY - box.top) * field.height / box.height
    if (start) {
      pointer.current = event.pointerId
      field.setPointerCapture(event.pointerId)
      context.strokeStyle = '#164734'
      context.lineWidth = 3
      context.lineCap = 'round'
      context.beginPath()
      context.moveTo(x, y)
      return
    }
    context.lineTo(x, y)
    context.stroke()
    setSigned(true)
  }
  return <form className="card border-0 shadow-sm mb-4" onSubmit={submit}><div className="card-body">
    <h2 className="h5">Registrar entrega</h2>
    <p>{entry.code} · {entry.child_name} · {entry.delivery_point.name}</p>
    <p>{entry.toys.join(', ')}</p>
    <fieldset className="row g-3" disabled={busy}>
      <input type="hidden" name="mode" value={mode} />
      {idScan && <><input type="hidden" name="id_scan_format" value={idScan.format} /><input type="hidden" name="id_scan_payload" value={idScan.payload} /></>}
      {organizations.length > 0 && <div className="col-12">
        <span className="form-label d-block">Tipo de retiro</span>
        <div className="btn-group" role="group" aria-label="Tipo de retiro">
          <input type="radio" className="btn-check" id="mode-guardian" checked={!subsidiary} onChange={() => changeMode('apoderado')} />
          <label className="btn btn-outline-success" htmlFor="mode-guardian">Apoderado</label>
          <input type="radio" className="btn-check" id="mode-subsidiary" checked={subsidiary} onChange={() => changeMode('retiro_subsidiario')} />
          <label className="btn btn-outline-success" htmlFor="mode-subsidiary">Retiro subsidiario (junta de vecinos)</label>
        </div>
      </div>}
      {subsidiary ? <>
        <p className="col-12 small text-secondary mb-0">Úsalo cuando el apoderado no tiene RUN. Retira y firma el representante de la junta de vecinos; se registran su identidad, la fecha y la hora.</p>
        <div className="col-12"><label htmlFor="subsidiary-justification" className="form-label">Justificación</label>
          <textarea id="subsidiary-justification" name="subsidiary_justification" className="form-control" required minLength={15} maxLength={1000}
            value={justification} onChange={(event) => setJustification(event.target.value)} />
          <div className="form-text">Mínimo 15 caracteres. No incluyas datos de otras personas.</div></div>
        <div className="col-12 col-md-4"><label htmlFor="representative-organization" className="form-label">Junta de vecinos</label>
          <select id="representative-organization" name="representative_organization_id" className="form-select" required defaultValue={organizations.length === 1 ? organizations[0].id : ''}>
            <option value="">Selecciona la junta</option>
            {organizations.map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}
          </select></div>
        <div className="col-12 col-md-4"><label htmlFor="representative-name" className="form-label">Nombre del representante</label>
          <input id="representative-name" name="representative_name" className="form-control" required maxLength={200} autoComplete="off" /></div>
        <div className="col-12 col-md-4"><label htmlFor="representative-rut" className="form-label">RUT del representante</label>
          <input id="representative-rut" name="representative_rut" className="form-control" required maxLength={20} autoComplete="off"
            value={representativeRut} onChange={(event) => { setRepresentativeRut(event.target.value); setIdScan(undefined) }} /></div>
      </> : <>
        <div className="col-12 col-md-6"><label htmlFor="delivery-recipient" className="form-label">Receptor</label>
          <select id="delivery-recipient" name="recipient" className="form-select" required value={recipient} onChange={(event) => setRecipient(event.target.value)}>
            <option value="">Selecciona al receptor</option>
            {entry.guardians.map((item) => <option key={'guardian-' + item.id} value={'apoderado:' + item.id} disabled={item.without_run}>{item.name} · Apoderado{item.without_run ? ' (sin RUN: usar retiro subsidiario)' : ''}</option>)}
          </select></div>
        <div className="col-12 col-md-6"><label htmlFor="delivery-recipient-rut" className="form-label">RUT del receptor verificado</label>
          <input id="delivery-recipient-rut" name="recipient_rut" className="form-control" maxLength={20} required autoComplete="off"
            value={recipientRut} onChange={(event) => { setRecipientRut(event.target.value); setIdScan(undefined) }} /></div>
      </>}
      <div className="col-12">
        {scanning ? <IdCardScanner cancel={() => setScanning(false)} scanned={(scan) => {
          setScanning(false)
          setIdScan(scan)
          const run = runFromIdScan(scan) ?? ''
          if (subsidiary) setRepresentativeRut(run)
          else setRecipientRut(run)
        }} /> : <div className="d-flex flex-wrap align-items-center gap-2">
          <button type="button" className="btn btn-outline-success" onClick={() => setScanning(true)}>Escanear cédula</button>
          {idScan
            ? <span className="badge text-bg-success">Cédula escaneada ({idScan.format === 'qr' ? 'QR' : 'PDF417'})</span>
            : <span className="small text-secondary">Opcional: queda registrado como evidencia de la entrega.</span>}
        </div>}
      </div>
      <div className="col-12">
        <p id="delivery-signature-label" className="form-label">{subsidiary ? 'Firma electrónica del representante de la junta de vecinos' : 'Firma electrónica simple'}</p>
        <canvas ref={canvas} width={640} height={180} aria-labelledby="delivery-signature-label"
          className="d-block rounded bg-white mw-100" style={{ touchAction: 'none', outline: '1px solid var(--line)', height: 'auto' }}
          onPointerDown={(event) => draw(event, true)} onPointerMove={(event) => draw(event, false)}
          onPointerUp={(event) => { if (pointer.current === event.pointerId) pointer.current = null }}
          onPointerCancel={(event) => { if (pointer.current === event.pointerId) pointer.current = null }}
          onLostPointerCapture={(event) => { if (pointer.current === event.pointerId) pointer.current = null }} />
        <button type="button" className="btn btn-outline-secondary mt-2" disabled={!signed} onClick={() => {
          const field = canvas.current
          field?.getContext('2d')?.clearRect(0, 0, field.width, field.height)
          setSigned(false)
        }}>Limpiar firma</button>
      </div>
      <div className="col-12 col-md-6"><label htmlFor="delivery-photo" className="form-label">Fotografía opcional</label>
        <input id="delivery-photo" name="photo" type="file" accept="image/png,image/jpeg,image/webp" className="form-control" /></div>
      <div className="col-12"><button className="btn btn-success" type="submit" disabled={(subsidiary ? justification.trim().length < 15 : !recipient) || !signed || scanning}>Confirmar entrega</button></div>
    </fieldset>
  </div></form>
}

export function DeliveryHistoryPage() {
  const { hasPermission } = useAuth()
  const [filters, setFilters] = useState({ search: '', status: 'entregada', page: 1 })
  const [revision, setRevision] = useState(0)
  const [selected, setSelected] = useState<History>()
  const result = useInventoryPage<History>('/api/deliveries', filters, revision)
  const canView = hasPermission('deliveries.receipts.view') || hasPermission('deliveries.receipts.view_own')

  return <section>
    <div className="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
      <h1 className="h3 mb-0">Entregas completadas</h1><Link className="btn btn-outline-success" to="/deliveries">Volver a entregas</Link>
    </div>
    <div className="card border-0 shadow-sm mb-4"><div className="card-body">
      <div className="row g-3 mb-3">
        <div className="col-12 col-md-6"><label htmlFor="delivery-history-search" className="form-label">Buscar por código</label>
          <input id="delivery-history-search" className="form-control" maxLength={32} value={filters.search} onChange={(event) => setFilters({ ...filters, search: event.target.value, page: 1 })} /></div>
        <div className="col-12 col-md-6"><label htmlFor="delivery-history-status" className="form-label">Estado</label>
          <select id="delivery-history-status" className="form-select" value={filters.status} onChange={(event) => setFilters({ ...filters, status: event.target.value, page: 1 })}>
            <option value="">Todos</option><option value="entregada">Entregada</option><option value="anulada">Anulada</option>
          </select></div>
      </div>
      <ResultsState result={result} />
      {result?.page?.data.length ? <div className="table-responsive"><table className="table align-middle">
        <thead><tr><th>Inscripción</th><th>Niño</th><th>Juguete</th><th>Recibió</th><th>Punto</th><th>Responsable</th><th>Fecha</th><th>Estado</th><th><span className="visually-hidden">Acciones</span></th></tr></thead>
        <tbody>{result.page.data.map((entry) => <tr key={entry.id}>
          <td>{entry.registration.code}</td><td>{entry.receipt?.child_name_snapshot}</td><td>{entry.receipt?.items_snapshot.map((item) => item.name).join(', ')}</td><td>{entry.receipt?.recipient_name_snapshot}</td><td>{entry.registration.delivery_point.name}</td><td>{entry.responsible_user.name}</td>
          <td>{localDate(entry.delivered_at)}</td><td>{entry.status === 'anulada' ? <>
            Anulada {entry.voided_at && localDate(entry.voided_at)}
            <div className="small text-break">{entry.void_reason}</div>
            <div className="small">Operador {entry.voided_by} · Aprobador {entry.void_approved_by}</div>
          </> : 'Entregada'}</td>
          <td><div className="d-flex gap-2 flex-wrap">
            {canView && <Link className="btn btn-sm btn-outline-success" to={'/delivery-receipts/' + entry.id}>Comprobante</Link>}
            {entry.status === 'entregada' && <button className="btn btn-sm btn-outline-secondary" type="button" onClick={() => setSelected(entry)}>Gestionar</button>}
          </div></td>
        </tr>)}</tbody>
      </table></div> : null}
      <Pagination page={result?.page} change={(page) => setFilters({ ...filters, page })} />
    </div></div>
    {selected && <DeliveryManagement key={selected.id} delivery={selected} refresh={() => {
      setSelected((value) => value ? { ...value, status: 'anulada' } : value)
      setRevision((value) => value + 1)
    }} />}
  </section>
}

function DeliveryManagement({ delivery, refresh }: { delivery: History; refresh: () => void }) {
  const { user, hasPermission } = useAuth()
  const action = useDeliveryAction()
  const [approval, setApproval] = useState<{ approval: string; expires_at: string }>()
  const upload = hasPermission('deliveries.evidence.upload') || (hasPermission('deliveries.evidence.upload_own') && user?.id === delivery.delivered_by)
  const path = '/api/deliveries/' + delivery.id
  return <div className="card border-0 shadow-sm"><div className="card-body">
    <h2 className="h5">Entrega {delivery.registration.code}</h2>
    <Feedback error={action.error} notice={action.notice} />
    {action.busy && <p role="status">Procesando…</p>}
    {delivery.status === 'entregada' && <>
      {upload && <form className="mb-4" onSubmit={(event) => {
        event.preventDefault()
        const form = event.currentTarget
        const input = new FormData(form)
        void action.execute(async () => { await api.post(path + '/evidence', input); form.reset() }, 'Fotografía guardada en privado.')
      }}><fieldset disabled={action.busy}>
        <label htmlFor="delivery-photo" className="form-label">Fotografía opcional</label>
        <input id="delivery-photo" name="photo" className="form-control mb-2" type="file" required accept="image/png,image/jpeg,image/webp" />
        <button type="submit" className="btn btn-outline-success">Subir fotografía</button>
      </fieldset></form>}
      {hasPermission('deliveries.void') && <>
      <h3 className="h6">Anulación con segundo aprobador</h3>
      <p className="small">Identificador de tu usuario: {user?.id}. El operador y el aprobador deben usar el mismo motivo.</p>
      {<form className="mb-3" onSubmit={(event) => {
        event.preventDefault()
        const data = new FormData(event.currentTarget)
        setApproval(undefined)
        void action.execute(async () => {
          const response = await api.post<{ data: { approval: string; expires_at: string } }>(path + '/void-approval', {
            operator_id: Number(data.get('operator_id')), reason: data.get('reason'),
          })
          setApproval(response.data.data)
        }, 'Aprobación emitida.')
      }}><fieldset disabled={action.busy}>
        <div className="mb-2"><label htmlFor="void-operator" className="form-label">Identificador del operador</label>
          <input type="number" min={1} required id="void-operator" name="operator_id" className="form-control" defaultValue={delivery.delivered_by === user?.id ? '' : delivery.delivered_by} /></div>
        <div className="mb-2"><label htmlFor="approval-reason" className="form-label">Motivo que apruebas</label>
          <input id="approval-reason" name="reason" className="form-control" required maxLength={1000} /></div>
        <button type="submit" className="btn btn-outline-danger">Emitir aprobación</button>
      </fieldset></form>}
      {approval && <div className="alert alert-warning">
        <label className="form-label" htmlFor="issued-approval">Aprobación privada. Vence el {localDate(approval.expires_at)}.</label>
        <textarea id="issued-approval" className="form-control mb-2" readOnly value={approval.approval} />
        <button type="button" className="btn btn-sm btn-outline-secondary" onClick={() => setApproval(undefined)}>Ocultar aprobación</button>
      </div>}
      <form onSubmit={(event) => {
        event.preventDefault()
        if (!window.confirm('¿Anular la entrega y restaurar la reserva de inventario?')) return
        const data = new FormData(event.currentTarget)
        void action.execute(async () => {
          await api.post(path + '/void', { approval: data.get('approval'), reason: data.get('reason') })
          setApproval(undefined)
          refresh()
        }, 'Entrega anulada. El inventario y la reserva se restauraron.')
      }}><fieldset disabled={action.busy}>
        <div className="mb-2"><label htmlFor="void-reason" className="form-label">Motivo de anulación</label>
          <input id="void-reason" name="reason" className="form-control" required maxLength={1000} /></div>
        <div className="mb-2"><label htmlFor="void-token" className="form-label">Aprobación del segundo usuario</label>
          <textarea id="void-token" name="approval" className="form-control" required maxLength={2048} autoComplete="off" /></div>
        <button type="submit" className="btn btn-danger">Confirmar anulación</button>
      </fieldset></form>
      </>}
    </>}
  </div></div>
}

export function DeliveryReceiptPage() {
  const { id } = useParams()
  const { hasPermission } = useAuth()
  const [state, setState] = useState<{ id?: string; receipt?: Receipt; error?: string }>()
  const path = '/api/deliveries/' + id
  const canDownload = hasPermission('deliveries.evidence.download') || hasPermission('deliveries.evidence.download_own')
  const action = useDeliveryAction()
  useEffect(() => {
    const controller = new AbortController()
    api.get<{ data: Receipt }>(path + '/receipt', { signal: controller.signal })
      .then(({ data }) => { if (!controller.signal.aborted) setState({ id, receipt: data.data }) })
      .catch((error: unknown) => { if (!controller.signal.aborted) setState({ id, error: responseMessage(error) }) })
    return () => controller.abort()
  }, [path, id])
  const current = state?.id === id ? state : undefined
  const receipt = current?.receipt
  function download(url: string, name: string) {
    void action.execute(async () => {
      const { data } = await api.get<Blob>(url, { responseType: 'blob' })
      const objectUrl = URL.createObjectURL(data)
      const anchor = document.createElement('a')
      anchor.href = objectUrl
      anchor.download = name + (data.type === 'image/png' ? '.png' : data.type === 'image/webp' ? '.webp' : '.jpg')
      anchor.click()
      window.setTimeout(() => URL.revokeObjectURL(objectUrl), 1000)
    })
  }
  return <section>
    <div className="d-flex flex-wrap gap-3 justify-content-between align-items-center mb-4">
      <h1 className="h3 mb-0">Comprobante de entrega</h1><Link className="btn btn-outline-secondary" to="/delivery-history">Entregas completadas</Link>
    </div>
    {!current && <p role="status">Cargando comprobante…</p>}
    <Feedback error={current?.error || action.error} />
    {receipt && <div className="card border-0 shadow-sm"><div className="card-body">
      {receipt.delivery_status === 'anulada' && <p className="alert alert-warning" role="status">Entrega anulada. Se conserva el comprobante original.</p>}
      <dl className="row">
        <dt className="col-sm-4">Identificador</dt><dd className="col-sm-8 text-break">{receipt.receipt_uuid}</dd>
        <dt className="col-sm-4">Inscripción</dt><dd className="col-sm-8">{receipt.registration_code_snapshot}</dd>
        <dt className="col-sm-4">Niño</dt><dd className="col-sm-8">{receipt.child_name_snapshot}</dd>
        <dt className="col-sm-4">Receptor</dt><dd className="col-sm-8">{receipt.recipient_name_snapshot}</dd>
        <dt className="col-sm-4">Responsable</dt><dd className="col-sm-8">{receipt.staff_name_snapshot}</dd>
        {receipt.campaign && <><dt className="col-sm-4">Campaña</dt><dd className="col-sm-8">{receipt.campaign}</dd></>}
        {receipt.sector && <><dt className="col-sm-4">Territorio</dt><dd className="col-sm-8">{receipt.sector}</dd></>}
        {receipt.organization && <><dt className="col-sm-4">Organización</dt><dd className="col-sm-8">{receipt.organization}</dd></>}
        <dt className="col-sm-4">Punto</dt><dd className="col-sm-8">{receipt.delivery_point.name}</dd>
        <dt className="col-sm-4">Fecha de entrega</dt><dd className="col-sm-8">{localDate(receipt.delivered_at)}</dd>
        <dt className="col-sm-4">Verificación de identidad</dt><dd className="col-sm-8">{receipt.id_scan
          ? 'Cédula escaneada (' + (receipt.id_scan.format === 'qr' ? 'QR' : 'PDF417') + ') el ' + localDate(receipt.id_scan.scanned_at)
          : 'RUT digitado por el responsable'}</dd>
        {receipt.subsidiary && <>
          <dt className="col-sm-4">Tipo de retiro</dt><dd className="col-sm-8">Retiro subsidiario por la junta de vecinos</dd>
          <dt className="col-sm-4">Representante</dt><dd className="col-sm-8">{receipt.subsidiary.representative_name}{receipt.subsidiary.organization && ' · ' + receipt.subsidiary.organization}</dd>
          <dt className="col-sm-4">Firmado</dt><dd className="col-sm-8">{localDate(receipt.subsidiary.signed_at)}</dd>
          <dt className="col-sm-4">Justificación</dt><dd className="col-sm-8 text-break">{receipt.subsidiary.justification}</dd>
        </>}
      </dl>
      <ul>{receipt.items_snapshot.map((item) => <li key={item.sku}>{item.name} · {item.sku} × {item.quantity}</li>)}</ul>
      {canDownload && <>
        {receipt.signature_mime_type && <><SignaturePreview key={id} url={path + '/receipt/signature'} /><button type="button" className="btn btn-outline-success mb-3" disabled={action.busy}
          onClick={() => download(path + '/receipt/signature', 'firma-' + id)}>Descargar firma</button></>}
        <ReceiptPhotos key={id} path={path} busy={action.busy} download={download} />
      </>}
    </div></div>}
  </section>
}

function SignaturePreview({ url }: { url: string }) {
  const [open, setOpen] = useState(false)
  const [result, setResult] = useState<{ image?: string; error?: string }>()
  useEffect(() => {
    if (!open) return
    const controller = new AbortController()
    let objectUrl: string | undefined
    api.get<Blob>(url, { responseType: 'blob', signal: controller.signal })
      .then(({ data }) => {
        if (!controller.signal.aborted) {
          objectUrl = URL.createObjectURL(data)
          setResult({ image: objectUrl })
        }
      })
      .catch((error: unknown) => {
        if (!controller.signal.aborted) setResult({ error: responseMessage(error) })
      })
    return () => {
      controller.abort()
      if (objectUrl) URL.revokeObjectURL(objectUrl)
    }
  }, [open, url])

  return <div className="mb-2">
    <button type="button" className="btn btn-outline-success" aria-expanded={open} onClick={() => {
      setResult(undefined)
      setOpen(!open)
    }}>{open ? 'Ocultar firma' : 'Ver firma'}</button>
    {open && <div className="mt-2">
      {result?.image && <img className="img-fluid bg-white border rounded" alt="Firma registrada en el comprobante" src={result.image} />}
      {result?.error && <p role="alert">{result.error}</p>}
      {!result && <p role="status">Cargando firma…</p>}
    </div>}
  </div>
}

function ReceiptPhotos({ path, busy, download }: { path: string; busy: boolean; download: (url: string, name: string) => void }) {
  const [page, setPage] = useState(1)
  const result = useInventoryPage<{ id: number; created_at: string }>(path + '/evidence', { page }, 0)
  return <>
    <h2 className="h5">Fotografías</h2>
    <ResultsState result={result} />
    <div className="d-flex flex-wrap gap-2">
      {result?.page?.data.map((photo) => <button key={photo.id} type="button" className="btn btn-sm btn-outline-success" disabled={busy}
        onClick={() => download('/api/delivery-evidence/' + photo.id + '/download', 'evidencia-' + photo.id)}>Descargar · {localDate(photo.created_at)}</button>)}
    </div>
    <Pagination page={result?.page} change={setPage} />
  </>
}
