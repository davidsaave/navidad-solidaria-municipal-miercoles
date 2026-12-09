import { useEffect, useRef, useState, type FormEvent, type Dispatch, type SetStateAction } from 'react'
import { Link, Outlet } from 'react-router-dom'
import { ArrowRight, CheckCircle2, Circle, Clock3, Gift, PackageCheck, XCircle } from 'lucide-react'
import { RejectionStatus } from './rejectionRequests'
import { registrationActions } from './registrationActions'
import { isAxiosError } from 'axios'
import { useAuth } from '../auth/useAuth'

import { api, responseMessage } from '../lib/api'
import { PickupDetails } from './PickupDetails'
import { validationLabel } from './municipalValidation'
import { MIN_JUSTIFICATION, documentLabels, documentPayload, duplicateConflict, type DocumentType } from './childDocument'
import { DocumentField, DuplicateJustification } from './ChildDocumentFields'
import { ageForCampaign } from './campaignAge'
import { PointAvailability } from './pointAvailability'
import { pointLabel, scheduleForCampaign } from './pointSchedule'
import { pickupStatus, type Pickup, type Schedule } from './pickup'
import { PickupCertificate } from './PickupCertificate'

export function PortalLayout() {
  const { user, logout } = useAuth()
  return <div className="portal-shell">
    <header className="navbar navbar-dark app-navbar portal-header">
      <div className="container py-2 gap-2">
        <Link className="navbar-brand brand-lockup" to="/"><span className="brand-icon"><Gift size={20} aria-hidden="true" /></span>Navidad Solidaria Municipal</Link>
        <span className="text-white">{user?.name}</span>
        <div className="d-flex flex-wrap gap-2">
          <Link className="btn btn-outline-light" to="/">Volver al inicio</Link>
          <button type="button" className="btn btn-outline-light" onClick={() => void logout().catch(() => window.location.assign('/login'))}>Cerrar sesión</button>
        </div>
      </div>
    </header>
    <main className="container portal-main"><Outlet /></main>
  </div>
}

export function PortalHome() {
  const { user, hasPermission } = useAuth()
  const actions = registrationActions.filter((action) => hasPermission(action.permission))
  return <section>
    <div className="portal-hero mb-4">
      <h1 className="display-6 mb-2">Hola, {user?.name}</h1>
      <p className="text-secondary mb-0">Elige una acción para gestionar tus postulaciones.</p>
    </div>
    {actions.length === 0 && <p className="alert alert-info">Tu cuenta aún no tiene acciones disponibles.</p>}
    <div className="row g-3">
      {actions.map(({ title, path, Icon }) => <div className="col-12 col-md-6" key={path}>
        <Link to={path} className="portal-action">
          <span className="portal-action-icon"><Icon size={23} aria-hidden="true" /></span>
          <span className="portal-action-copy"><strong>{title}</strong><small>{path === '/portal/nueva' ? 'Ingresa los datos de una nueva postulación.' : path === '/portal/consulta' ? 'Revisa el estado de tus postulaciones.' : 'Envía una solicitud o revisa su resultado.'}</small></span>
          <ArrowRight size={17} aria-hidden="true" />
        </Link>
      </div>)}
    </div>
  </section>
}

type Person = { first_name: string; last_name: string; second_last_name: string; rut: string }
type Option = { id: number; name: string; disabled?: boolean }
type Options = { organization_required: boolean; organizations: (Option & { sector_id: number })[]; campaigns: (Option & { starts_on: string | null; ends_on: string | null })[]; sectors: Option[]; points: (Option & { sector_id: number; is_active: boolean; address?: string | null; schedules?: Schedule[] })[] }
type Candidate = Omit<Person, 'rut'> & { id: number; birth_date: string }
type Result = { pickup_qr?: string | null; validation_status?: string | null; possible_duplicate?: boolean; municipal_observation?: string | null; age?: number; age_group?: string | null; sex?: string | null; organization?: string | null; code: string; child_name: string; campaign: string; sector: string; point: string; status: string; pickup: Pickup; rejection_status?: string | null }
const blank = { first_name: '', last_name: '', second_last_name: '', rut: '' }
const states: Record<string, string> = { registrado: 'Registrada', juguete_asignado: 'Juguete asignado', entregado: 'Entregada', anulado: 'Anulada' }

function RegistrationState({ value }: { value: string }) {
  const pending = value === 'pendiente'
  const negative = value === 'anulado' || value === 'denegada'
  const Icon = negative ? XCircle : pending ? Clock3 : value === 'juguete_asignado' ? PackageCheck : value === 'registrado' ? Circle : CheckCircle2
  return <span className="state-pill" data-tone={negative ? 'danger' : pending ? 'warning' : 'success'}>
    <Icon size={15} aria-hidden="true" />{states[value] ?? value}
  </span>
}

function Field({ label, value, change, required, type = 'text', max = 100 }: {
  label: string; value: string; change: (value: string) => void; required?: boolean; type?: string; max?: number
}) {
  return <label className="form-label d-block mb-3">{label}
    <input className="form-control form-control-lg mt-1" type={type} value={value} required={required} maxLength={max} onChange={(event) => change(event.target.value)} />
  </label>
}

function formatRut(value: string): string {
  const compact = value.toUpperCase().replace(/[^0-9K]/g, '')
  if (compact.length < 2) return compact

  const body = compact.slice(0, -1).replace(/\B(?=(\d{3})+(?!\d))/g, '.')
  return body + '-' + compact.slice(-1)
}

function PersonFields({ person, change, guardian, document, hideRut }: {
  person: Person; change: Dispatch<SetStateAction<Person>>; guardian?: boolean; hideRut?: boolean
  document?: { type: DocumentType; number: string; change: (type: DocumentType, number: string) => void }
}) {
  return <>
    <Field label="Nombres" required value={person.first_name} change={(first_name) => change((current) => ({ ...current, first_name }))} />
    <Field label="Apellido paterno" required value={person.last_name} change={(last_name) => change((current) => ({ ...current, last_name }))} />
    <Field label="Apellido materno (opcional)" value={person.second_last_name} change={(second_last_name) => change((current) => ({ ...current, second_last_name }))} />
    {document
      ? <div className="mb-3"><DocumentField idPrefix="portal-child" type={document.type} number={document.number} onChange={document.change} /></div>
      : hideRut ? null : <Field label={guardian ? 'RUT' : 'RUT (opcional)'} required={guardian} max={20} value={person.rut} change={(rut) => change((current) => ({ ...current, rut: formatRut(rut) }))} />}
  </>
}

function Choice({ label, value, change, options, disabled }: {
  label: string; value: string; change: (value: string) => void; options: Option[]; disabled?: boolean
}) {
  return <label className="form-label d-block mb-3">{label}
    <select className="form-select form-select-lg mt-1" required value={value} disabled={disabled} onChange={(event) => change(event.target.value)}>
      <option value="">Selecciona una opción</option>
      {options.map((option) => <option key={option.id} value={option.id} disabled={option.disabled}>{option.name}</option>)}
    </select>
  </label>
}

const steps = ['Datos del niño o niña', 'Datos del apoderado', 'Campaña y entrega', 'Revisar y confirmar']
type PortalToy = { toy_id: number; available_quantity: number; toy: { name: string; sku: string } }

export function PortalWizard() {
  const [step, setStep] = useState(0)
  const [child, setChild] = useState(blank)
  const [guardian, setGuardian] = useState(blank)
  const [withoutRun, setWithoutRun] = useState(false)
  const [birth, setBirth] = useState('')
  const [sex, setSex] = useState('')
  const [relationship, setRelationship] = useState('')
  const [primary, setPrimary] = useState(true)
  const [authorized, setAuthorized] = useState(false)
  const [campaign, setCampaign] = useState('')
  const [sector, setSector] = useState('')
  const [organization, setOrganization] = useState('')
  const [point, setPoint] = useState('')
  const [toyChoice, setToyChoice] = useState<{ key: string; id: string }>()
  const [toyOptions, setToyOptions] = useState<{ key: string; items: PortalToy[]; error?: string }>()
  const [toyReload, setToyReload] = useState(0)
  const [options, setOptions] = useState<Options | null>(null)
  const [error, setError] = useState('')
  const [receipt, setReceipt] = useState<Result>()
  const [candidates, setCandidates] = useState<Candidate[]>([])
  const [resolution, setResolution] = useState('')
  const [docType, setDocType] = useState<DocumentType>('rut')
  const [docNumber, setDocNumber] = useState('')
  // CR-05: el backend avisó que el menor ya está registrado y exige una justificación.
  const [justificationRequired, setJustificationRequired] = useState(false)
  const [justification, setJustification] = useState('')
  const [busy, setBusy] = useState(false)
  const title = useRef<HTMLHeadingElement>(null)
  const pending = useRef(false)
  useEffect(() => { title.current?.focus() }, [step, receipt])
  useEffect(() => {
    let request: AbortController | undefined
    const load = () => {
      request?.abort()
      const controller = new AbortController()
      request = controller
      api.get<Options>('/api/portal/registration-options', { signal: controller.signal })
        .then(({ data }) => { if (!controller.signal.aborted) setOptions(data) })
        .catch((error) => { if (!controller.signal.aborted) setError(responseMessage(error)) })
    }
    load()
    window.addEventListener('focus', load)
    return () => {
      request?.abort()
      window.removeEventListener('focus', load)
    }
  }, [])

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    if (step >= 2 && options?.organization_required && !options.organizations.some((item) => String(item.id) === organization && String(item.sector_id) === sector)) { setError('Selecciona una organización autorizada.'); return }
    if (step >= 2 && !chosen) { setError('Selecciona un punto activo con fecha y horario para la campaña.'); return }
    if (step < 3) { setStep(step + 1); return }
    if (pending.current) return
    pending.current = true
    setBusy(true)
    setError('')
    const justified = resolution === 'justified'
    const review = justified ? { duplicate_resolution: 'justified', duplicate_justification: justification.trim() }
      : resolution === 'new' ? { duplicate_resolution: 'new_record', duplicate_candidates_reviewed: candidates.map((item) => item.id) }
        : resolution ? { duplicate_resolution: 'use_existing', canonical_child_id: Number(resolution) } : {}
    try {
      const childName = { first_name: child.first_name, last_name: child.last_name, second_last_name: child.second_last_name }
      const { data } = await api.post<{ data: Result }>('/api/portal/registrations', {
        campaign_id: Number(campaign), delivery_point_id: Number(point), organization_id: organization ? Number(organization) : undefined,
        toy_id: justified ? undefined : selectedToy?.toy_id,
        child: { ...childName, ...documentPayload(docType, docNumber), sex: sex || null, birth_date: birth, sector_id: Number(sector) },
        guardian: withoutRun ? { ...guardian, rut: '', without_run: true } : guardian, relationship, is_primary: primary, authorized_to_collect: authorized, ...review,
      })
      setReceipt(data.data)
    } catch (error) {
      const conflict = duplicateConflict(error)
      setCandidates(conflict?.code === 'DUPLICATE_REVIEW_REQUIRED' ? conflict.data as Candidate[] : [])
      setJustificationRequired(Boolean(conflict))
      setResolution(conflict?.code === 'DUPLICATE_JUSTIFICATION_REQUIRED' ? 'justified' : '')
      setError(conflict ? '' : responseMessage(error))
      if (selectedToy && isAxiosError(error) && (error.response?.data?.errors?.toy_id || error.response?.data?.errors?.quantity)) {
        setToyChoice(undefined)
        setToyReload((value) => value + 1)
        setStep(2)
      }
    } finally {
      pending.current = false
      setBusy(false)
    }
  }

  const selectedCampaign = options?.campaigns.find((item) => String(item.id) === campaign)
  const agePreview = selectedCampaign && ageForCampaign(birth, selectedCampaign.starts_on)
  const availablePoints = options?.points.filter((item) => String(item.sector_id) === sector) ?? []
  const chosen = availablePoints.find((item) => String(item.id) === point && item.is_active && scheduleForCampaign(item, selectedCampaign))
  const pickup = chosen && { name: chosen.name, address: chosen.address, schedule: scheduleForCampaign(chosen, selectedCampaign) }
  const age = agePreview?.group ? agePreview.age : undefined
  const validOrganization = !options?.organization_required
    || options.organizations.some((item) => String(item.id) === organization && String(item.sector_id) === sector)
  const toyKey = chosen && validOrganization && age !== undefined ? [campaign, point, organization, age, toyReload].join('|') : ''
  const currentToys = toyOptions?.key === toyKey ? toyOptions : undefined
  const selectedToy = toyChoice?.key === toyKey
    ? currentToys?.items.find((item) => String(item.toy_id) === toyChoice.id) : undefined

  useEffect(() => {
    if (!toyKey) return
    const controller = new AbortController()
    api.get<{ data: PortalToy[] }>('/api/portal/registration-toys', {
      params: { campaign_id: campaign, delivery_point_id: point, organization_id: organization || undefined, age },
      signal: controller.signal,
    })
      .then(({ data }) => { if (!controller.signal.aborted) setToyOptions({ key: toyKey, items: data.data }) })
      .catch((error) => { if (!controller.signal.aborted) setToyOptions({ key: toyKey, items: [], error: responseMessage(error) }) })
    return () => controller.abort()
  }, [age, campaign, organization, point, toyKey])

  // Vuelve a consultar el stock del punto sin perder el juguete elegido, si sigue disponible.
  const refreshToys = () => {
    const next = toyReload + 1
    setToyChoice((choice) => choice?.key === toyKey ? { ...choice, key: [campaign, point, organization, age, next].join('|') } : choice)
    setToyReload(next)
  }

  if (receipt) return <section>
    <h1 tabIndex={-1} ref={title}>Inscripción registrada correctamente.</h1>
    <div className="card card-body mb-3">
      <h2 className="h5">Información de retiro</h2>
      <p><strong>{receipt.child_name}</strong> · Código <strong>{receipt.code}</strong></p>
      <p>{pickupStatus(receipt.status)} · {validationLabel(receipt.validation_status)}</p>
      {receipt.validation_status === 'observed' && <p role="status" className="alert alert-warning">La postulación quedó observada con tu justificación. La municipalidad revisará la duplicidad antes de autorizar el retiro.</p>}
      {receipt.possible_duplicate && receipt.validation_status !== 'observed' && <p role="status" className="alert alert-warning">Hay una posible coincidencia en revisión municipal.</p>}
      <PickupDetails pickup={receipt.pickup} />
    </div>
    <div className="d-flex flex-wrap gap-2">
      <PickupCertificate details={receipt} />
      <Link className="btn btn-outline-success" to="/portal">Volver a postulaciones</Link>
    </div>
  </section>

  return <section className="content-narrow">
    <Link to="/portal">Volver a postulaciones</Link>
    <h1 className="mt-3">Nueva postulación</h1>
    {error && <p role="alert" className="alert alert-danger">{error}</p>}
    <form className="card card-body shadow-sm p-4" onSubmit={(event) => void submit(event)}>
      <div className="progress portal-progress mb-3" role="progressbar" aria-label="Progreso de postulación" aria-valuemin={0} aria-valuemax={4} aria-valuenow={step + 1}>
        <div className="progress-bar" style={{ width: (step + 1) * 25 + '%' }} />
      </div>
      <h2 tabIndex={-1} ref={title} className="h4 mb-3">Paso {step + 1} de 4 · {steps[step]}</h2>
      {step === 0 && <><PersonFields person={child} change={setChild} document={{ type: docType, number: docNumber, change: (type, number) => { setDocType(type); setDocNumber(number) } }} /><Field label="Fecha de nacimiento" required type="date" value={birth} change={setBirth} />
        <label className="form-label d-block">Sexo <select className="form-select form-select-lg mt-1" value={sex} onChange={(event) => setSex(event.target.value)}>
          <option value="">Sin informar</option><option value="F">Femenino</option><option value="M">Masculino</option>
        </select></label></>} 
      {step === 1 && <><label className="form-check mb-3"><input className="form-check-input" type="checkbox" checked={withoutRun} onChange={(event) => setWithoutRun(event.target.checked)} /> El adulto responsable no tiene RUN <span className="d-block small text-secondary">La entrega se hará como retiro subsidiario con firma de la junta de vecinos.</span></label>
        <PersonFields person={guardian} change={setGuardian} guardian hideRut={withoutRun} /><Field label="Parentesco" required max={40} value={relationship} change={setRelationship} />
        <label className="form-check mb-2"><input className="form-check-input" type="checkbox" checked={primary} onChange={(event) => setPrimary(event.target.checked)} /> Apoderado principal</label>
        <label className="form-check mb-3"><input className="form-check-input" type="checkbox" checked={authorized} onChange={(event) => setAuthorized(event.target.checked)} /> Autorizado para retirar</label>
      </>}
      {step === 2 && (options ? <>
        <Choice label="Campaña" value={campaign} change={(value) => { setCampaign(value); setPoint('') }} options={options.campaigns} />
        {options.organization_required && options.organizations.length === 0 && <p className="alert alert-warning" role="status">Tu cuenta no tiene organizaciones ni puntos autorizados para inscribir.</p>}
        <Choice label="Territorio" value={sector} change={(value) => { setSector(value); setPoint(''); setOrganization('') }} options={options.sectors} />
        {options.organization_required && <Choice label="Organización" value={organization} change={setOrganization} disabled={!sector}
          options={options.organizations.filter((item) => String(item.sector_id) === sector)} />}
        <Choice label="Punto de entrega" value={point} change={setPoint} options={availablePoints.map((item) => ({ ...item, name: pointLabel(item, selectedCampaign), disabled: !item.is_active || !scheduleForCampaign(item, selectedCampaign) }))} disabled={!sector || !campaign} />
        {campaign && sector && <PointAvailability status="ready" points={availablePoints} campaign={selectedCampaign} />}
        {pickup && <PickupDetails pickup={pickup} />}
        <div className="mb-3">
          <div className="d-flex align-items-center justify-content-between gap-2">
            <label className="form-label" htmlFor="portal-registration-toy">Juguete para reservar</label>
            <button className="btn btn-link btn-sm p-0 mb-2" type="button" onClick={refreshToys}
              disabled={!toyKey || !currentToys}>Actualizar</button>
          </div>
          <select className="form-select form-select-lg" id="portal-registration-toy" aria-describedby="portal-toy-status"
            disabled={!currentToys?.items.length} value={selectedToy?.toy_id ?? ''}
            onChange={(event) => setToyChoice({ key: toyKey, id: event.target.value })}>
            <option value="">Continuar sin juguete</option>
            {currentToys?.items.map((item) => <option key={item.toy_id} value={item.toy_id}>
              {item.toy.name} · {item.toy.sku} · {item.available_quantity} disponibles
            </option>)}
          </select>
          <div className="form-text" id="portal-toy-status" role="status">
            {!toyKey && 'Completa los datos de campaña y entrega para consultar el stock.'}
            {toyKey && !currentToys && 'Consultando stock del punto de entrega…'}
            {currentToys?.error && <>{currentToys.error} <button className="btn btn-sm btn-link p-0" type="button" onClick={refreshToys}>Reintentar</button></>}
            {currentToys && !currentToys.error && (currentToys.items.length
              ? 'Al confirmar la postulación, se reservará una unidad.'
              : 'No hay juguetes compatibles con stock disponible en este punto.')}
          </div>
        </div>
      </> : !error && <p role="status">Cargando opciones…</p>)}
      {step === 3 && <>
        <dl>
          {selectedToy && <><dt>Juguete para reservar</dt><dd>{selectedToy.toy.name}</dd></>}
          <dt>Niño o niña</dt><dd>{child.first_name} {child.last_name} {child.second_last_name} · {birth}{docNumber.trim() && ` · ${documentLabels[docType]} ${docNumber.trim()}`}</dd>
          {agePreview && <><dt>Edad a la fecha de campaña</dt><dd>{agePreview.age} años · {agePreview.group ?? 'Fuera de rango'}</dd></>}
          <dt>Sexo</dt><dd>{sex === 'F' ? 'Femenino' : sex === 'M' ? 'Masculino' : 'Sin informar'}</dd>
          <dt>Apoderado</dt><dd>{guardian.first_name} {guardian.last_name} {guardian.second_last_name} · {withoutRun ? 'Sin RUN' : 'RUT ' + guardian.rut} · {relationship}{primary && ' · Principal'}{authorized && ' · Autorizado para retirar'}</dd>
          {organization && <><dt>Organización</dt><dd>{options?.organizations.find((item) => String(item.id) === organization)?.name}</dd></>}
          <dt>Campaña y entrega</dt><dd>{options?.campaigns.find((item) => String(item.id) === campaign)?.name} · {options?.sectors.find((item) => String(item.id) === sector)?.name} · {options?.points.find((item) => String(item.id) === point)?.name}</dd>
        </dl>
        {candidates.length > 0 && <fieldset className="alert alert-warning">
          <legend className="h6">Revisa las coincidencias</legend>
          {candidates.map((item) => <label className="d-block mb-2" key={item.id}>
            <input className="me-2" type="radio" name="duplicate" checked={resolution === String(item.id)} onChange={() => setResolution(String(item.id))} />
            Usar el registro de {item.first_name} {item.last_name} {item.second_last_name} · {item.birth_date}
          </label>)}
          <label className="d-block"><input className="me-2" type="radio" name="duplicate" checked={resolution === 'new'} onChange={() => setResolution('new')} />Son personas distintas. Revisé todas las coincidencias.</label>
          <label className="d-block mt-2"><input className="me-2" type="radio" name="duplicate" checked={resolution === 'justified'} onChange={() => setResolution('justified')} />Inscribir de todas formas con una justificación.</label>
          {resolution === 'justified' && <DuplicateJustification id="portal-justification" value={justification} onChange={setJustification} />}
        </fieldset>}
        {justificationRequired && candidates.length === 0 && <div className="alert alert-warning" role="alert">
          <h3 className="h6">El niño o niña ya registra una inscripción</h3>
          <p className="mb-1">Para continuar escribe por qué se inscribe nuevamente. La postulación quedará observada hasta que la municipalidad revise la duplicidad.</p>
          <DuplicateJustification id="portal-justification" value={justification} onChange={setJustification} />
        </div>}
      </>}
      <div className="d-flex flex-wrap gap-2">
        {step > 0 && <button type="button" className="btn btn-outline-secondary btn-lg" disabled={busy}
          onClick={() => { setStep(step - 1); setCandidates([]); setResolution(''); setJustificationRequired(false); setError('') }}>Volver</button>}
        <button type="submit" className="btn btn-success btn-lg" disabled={busy || ((step === 2 || step === 3) && !chosen) || (candidates.length > 0 && !resolution)
          || (resolution === 'justified' && justification.trim().length < MIN_JUSTIFICATION)}>
          {busy ? 'Registrando…' : step === 3 ? 'Confirmar postulación' : 'Continuar'}
        </button>
      </div>
    </form>
  </section>
}

export function PortalLookup() {
  const [type, setType] = useState('code')
  const [value, setValue] = useState('')
  const [results, setResults] = useState<Result[] | null>(null)
  const [error, setError] = useState('')
  const [busy, setBusy] = useState(false)

  async function search(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    setBusy(true)
    setError('')
    setResults(null)
    try {
      const { data } = await api.post<{ data: Result[] }>('/api/portal/registration-search', { type, value: value.trim() })
      setResults(data.data)
    } catch (error) {
      setError(responseMessage(error))
    } finally {
      setBusy(false)
    }
  }

  return <section className="content-narrow">
    <Link to="/portal">Volver a postulaciones</Link>
    <h1 className="mt-3">Consultar postulación</h1>
    {error && <p role="alert" className="alert alert-danger">{error}</p>}
    <form className="card card-body mb-4" onSubmit={(event) => void search(event)}>
      <fieldset disabled={busy}>
        <label className="form-label d-block">Buscar por
          <select className="form-select form-select-lg mt-1" value={type} onChange={(event) => { setType(event.target.value); setResults(null); setValue('') }}>
            <option value="code">Código de inscripción</option><option value="child_rut">RUT del niño o niña</option><option value="child_ipe">IPE del niño o niña</option>
            <option value="guardian_rut">RUT del apoderado</option><option value="name">Nombre del niño o niña</option>
          </select>
        </label>
        <Field label="Dato de búsqueda" value={value} change={setValue} required />
        <button type="submit" className="btn btn-success btn-lg" disabled={value.trim().length < 3}>Buscar</button>
      </fieldset>
    </form>
    {results && <div aria-live="polite">
      {!results.length && <p>No se encontraron postulaciones dentro de tu alcance.</p>}
      {results.map((item) => <article className="card card-body mb-3" key={item.code}>
        <h2 className="h5">{item.child_name}</h2>
        <dl className="mb-0">
          <dt>Código</dt><dd>{item.code}</dd><dt>Estado</dt><dd>{<RegistrationState value={item.status} />}</dd>
          {item.rejection_status && <><dt>Solicitud de rechazo</dt><dd><RejectionStatus status={item.rejection_status} /></dd></>}
          <dt>Validación municipal</dt><dd>{validationLabel(item.validation_status)}</dd>
          {item.possible_duplicate && <><dt>Revisión</dt><dd>Posible coincidencia en revisión municipal.</dd></>}
          {item.municipal_observation && <><dt>Observación</dt><dd>{item.municipal_observation}</dd></>}
          {item.age !== undefined && <><dt>Edad y rango</dt><dd>{item.age} años · {item.age_group ?? 'Sin rango'}</dd></>}
          {item.organization && <><dt>Organización</dt><dd>{item.organization}</dd></>}
          <dt>Campaña</dt><dd>{item.campaign}</dd><dt>Sector y punto de entrega</dt><dd>{item.sector} · {item.point}</dd>
          <dt>Información de retiro</dt><dd><PickupDetails pickup={item.pickup} /></dd>
        </dl>
        <div className="mt-2"><PickupCertificate details={item} /></div>
      </article>)}
    </div>}
  </section>
}
