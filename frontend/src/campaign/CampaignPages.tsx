import { PickupDetails } from './PickupDetails'
import { validationLabel } from './municipalValidation'
import { MIN_JUSTIFICATION, documentPayload, duplicateConflict, type DocumentType } from './childDocument'
import { DocumentField, DuplicateJustification } from './ChildDocumentFields'
import { ageForCampaign } from './campaignAge'
import { PointAvailability } from './pointAvailability'
import { pointLabel, scheduleForCampaign } from './pointSchedule'
import type { Schedule } from './pickup'
import { useCallback, useEffect, useRef, useState, type FormEvent } from 'react'
import { api, responseMessage } from '../lib/api'
import { useAuth } from '../auth/useAuth'
import { useInventoryOptions } from '../inventory/inventoryApi'
import { LoadState } from '../lib/LoadState'
import { useDebouncedValue } from '../lib/useDebouncedValue'

type Page<T> = { data: T[]; meta: { current_page: number; last_page: number; total: number } }
type Campaign = { id: number; name: string; year: number; starts_on: string | null; ends_on: string | null; status: string; registrations_count?: number }
type Sector = { id: number; code: string; name: string; is_active: boolean; delivery_points_count?: number; organizations_count?: number; children_count?: number }
type Point = { id: number; sector_id: number; code: string; name: string; address: string | null; is_active: boolean; sector?: Sector; schedules?: Schedule[] }
type Candidate = { id: number; first_name: string; last_name: string; second_last_name: string | null; birth_date: string; duplicate_review_status: string; registered_in_campaign?: boolean }
type Registration = { validation_status?: string | null; duplicate_justification?: string | null; id: number; code: string; status: string; registered_at: string; campaign: Campaign; child: { id: number; first_name: string; last_name: string; second_last_name: string | null; birth_date: string; age_at_campaign_reference: number; age_group: string | null; sector: Sector; guardians: { id: number; name: string }[] }; delivery_point: { id: number; name: string; sector: Sector } }
const currentYear = new Date().getFullYear()

function ErrorMessage({ children }: { children: string }) {
  return children ? <div className="alert alert-danger" role="alert">{children}</div> : null
}

export function CampaignsPage() {
  const { hasPermission } = useAuth()
  const canManage = hasPermission('campaigns.manage')
  const [campaigns, setCampaigns] = useState<Campaign[]>([])
  const [selected, setSelected] = useState<Campaign | null>(null)
  const [name, setName] = useState('')
  const [year, setYear] = useState(currentYear)
  const [startsOn, setStartsOn] = useState('')
  const [endsOn, setEndsOn] = useState('')
  const [search, setSearch] = useState('')
  const [error, setError] = useState('')
  const [notice, setNotice] = useState('')
  const [busy, setBusy] = useState(false)
  const [settled, setSettled] = useState<{ key: string; error?: string }>()
  const [reload, setReload] = useState(0)
  const query = useDebouncedValue(search, 350)
  const requestKey = query + '|' + reload
  const listState = { loading: settled?.key !== requestKey, error: settled?.key === requestKey ? settled.error : undefined }

  const load = useCallback(async () => { setReload((value) => value + 1) }, [])
  useEffect(() => {
    const controller = new AbortController()
    api.get<Page<Campaign>>('/api/campaigns', { params: { search: query || undefined, per_page: 100 }, signal: controller.signal })
      .then((response) => { setCampaigns(response.data.data); setSettled({ key: requestKey }) })
      .catch((requestError) => { if (!controller.signal.aborted) setSettled({ key: requestKey, error: responseMessage(requestError) }) })
    return () => controller.abort()
  }, [query, requestKey])

  function edit(campaign: Campaign | null) {
    setSelected(campaign)
    setName(campaign?.name ?? '')
    setYear(campaign?.year ?? currentYear)
    setStartsOn(campaign?.starts_on?.slice(0, 10) ?? '')
    setEndsOn(campaign?.ends_on?.slice(0, 10) ?? '')
    setError('')
    setNotice('')
  }

  async function save(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    if (!canManage) return
    setBusy(true); setError(''); setNotice('')
    try {
      const body = { name, year, starts_on: startsOn || null, ends_on: endsOn || null }
      if (selected) await api.patch(`/api/campaigns/${selected.id}`, body)
      else await api.post('/api/campaigns', body)
      edit(null); setNotice(selected ? 'Campaña actualizada.' : 'Campaña creada en estado borrador.')
      await load()
    } catch (requestError) { setError(responseMessage(requestError)) }
    finally { setBusy(false) }
  }

  async function changeStatus(campaign: Campaign, status: string) {
    if (!canManage) return
    setError(''); setNotice('')
    try { await api.patch(`/api/campaigns/${campaign.id}/status`, { status }); setNotice('Estado de campaña actualizado.'); await load() }
    catch (requestError) { setError(responseMessage(requestError)) }
  }

  return <section className="campaign-page">
    <div className="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4"><div><p className="text-success fw-semibold mb-1">Gestión</p><h1 className="h3 mb-0">Campañas</h1></div>{canManage && <button className="btn btn-success" onClick={() => edit(null)} type="button">Nueva campaña</button>}</div>
    <ErrorMessage>{error}</ErrorMessage>{notice && <div className="alert alert-success" role="status">{notice}</div>}
    <div className="row g-4 align-items-start">
      <div className="col-12 col-xl-7"><div className="card border-0 shadow-sm"><div className="card-body"><label className="form-label" htmlFor="campaign-search">Buscar campaña</label><input className="form-control mb-3" id="campaign-search" onChange={(event) => setSearch(event.target.value)} value={search} />
        <LoadState loading={listState.loading} error={listState.error} retry={() => void load()} empty={campaigns.length === 0} emptyText="No hay campañas que mostrar."><div className="table-responsive"><table className="table align-middle"><thead><tr><th>Campaña</th><th>Fechas</th><th>Estado</th><th /></tr></thead><tbody>{campaigns.map((campaign) => <tr key={campaign.id}><td><strong>{campaign.name}</strong><div className="small text-secondary">{campaign.year} · {campaign.registrations_count ?? 0} inscripciones</div></td><td className="small">{campaign.starts_on?.slice(0, 10) ?? '—'} – {campaign.ends_on?.slice(0, 10) ?? '—'}</td><td><span className="badge text-bg-light">{campaign.status}</span></td><td>{canManage && <div className="d-flex gap-2"><button className="btn btn-sm btn-outline-success" onClick={() => edit(campaign)} type="button">Editar</button>{campaign.status === 'draft' && <button className="btn btn-sm btn-success" onClick={() => void changeStatus(campaign, 'open')} type="button">Abrir</button>}{campaign.status === 'open' && <button className="btn btn-sm btn-outline-secondary" onClick={() => void changeStatus(campaign, 'closed')} type="button">Finalizar</button>}{campaign.status === 'closed' && <button className="btn btn-sm btn-outline-secondary" onClick={() => void changeStatus(campaign, 'archived')} type="button">Archivar</button>}</div>}</td></tr>)}</tbody></table></div></LoadState></div></div></div>
      {canManage && <div className="col-12 col-xl-5"><form className="card border-0 shadow-sm" onSubmit={(event) => void save(event)}><div className="card-body"><h2 className="h5">{selected ? 'Editar campaña' : 'Crear campaña'}</h2><div className="mb-3"><label className="form-label" htmlFor="campaign-name">Nombre</label><input className="form-control" id="campaign-name" maxLength={120} onChange={(event) => setName(event.target.value)} required value={name} /></div><div className="mb-3"><label className="form-label" htmlFor="campaign-year">Año</label><input className="form-control" id="campaign-year" max={9999} min={2000} onChange={(event) => setYear(Number(event.target.value))} required type="number" value={year} /></div><div className="row"><div className="col-6 mb-3"><label className="form-label" htmlFor="starts-on">Inicio</label><input className="form-control" id="starts-on" onChange={(event) => setStartsOn(event.target.value)} type="date" value={startsOn} /></div><div className="col-6 mb-3"><label className="form-label" htmlFor="ends-on">Término</label><input className="form-control" id="ends-on" min={startsOn || undefined} onChange={(event) => setEndsOn(event.target.value)} type="date" value={endsOn} /></div></div><div className="d-flex gap-2"><button className="btn btn-success" disabled={busy} type="submit">{busy ? 'Guardando…' : 'Guardar'}</button>{selected && <button className="btn btn-outline-secondary" onClick={() => edit(null)} type="button">Cancelar</button>}</div></div></form></div>}
    </div>
  </section>
}

export function LocationsPage() {
  const { hasPermission } = useAuth()
  const canManage = hasPermission('sectors.manage') && hasPermission('delivery_points.manage')
  const [sectors, setSectors] = useState<Sector[]>([])
  const [points, setPoints] = useState<Point[]>([])
  const [sector, setSector] = useState<Sector | null>(null)
  const [point, setPoint] = useState<Point | null>(null)
  const [scheduleCampaigns, setScheduleCampaigns] = useState<Campaign[]>([])
  const [scheduleCampaign, setScheduleCampaign] = useState('')
  const [date, setDate] = useState('')
  const [starts, setStarts] = useState('')
  const [ends, setEnds] = useState('')
  const campaign = scheduleCampaigns.find((entry) => String(entry.id) === scheduleCampaign)
  const [error, setError] = useState(''); const [notice, setNotice] = useState(''); const [busy, setBusy] = useState(false)
  useEffect(() => {
    if (!canManage) return
    const controller = new AbortController()
    api.get<Page<Campaign>>('/api/campaigns', { params: { per_page: 100 }, signal: controller.signal })
      .then(({ data }) => setScheduleCampaigns(data.data.filter((item) => item.status !== 'archived')))
      .catch((failure) => { if (!controller.signal.aborted) setError(responseMessage(failure)) })
    return () => controller.abort()
  }, [canManage])

  function chooseSchedule(value: string, target = point) {
    const schedule = target?.schedules?.find((entry) => String(entry.campaign_id) === value)
    setScheduleCampaign(value)
    setDate(schedule?.delivery_date ?? '')
    setStarts(schedule?.starts_at.slice(0, 5) ?? '')
    setEnds(schedule?.ends_at.slice(0, 5) ?? '')
  }
  const [sectorCode, setSectorCode] = useState(''); const [sectorName, setSectorName] = useState('')
  const [pointSector, setPointSector] = useState(''); const [pointCode, setPointCode] = useState(''); const [pointName, setPointName] = useState(''); const [pointAddress, setPointAddress] = useState('')

  const [settled, setSettled] = useState<{ key: number; error?: string }>()
  const [reload, setReload] = useState(0)
  const listState = { loading: settled?.key !== reload, error: settled?.key === reload ? settled.error : undefined }
  const load = useCallback(async () => { setReload((value) => value + 1) }, [])
  useEffect(() => {
    const controller = new AbortController()
    Promise.all([api.get<Page<Sector>>('/api/sectors', { params: { per_page: 100 }, signal: controller.signal }), api.get<Page<Point>>('/api/delivery-points', { params: { per_page: 100 }, signal: controller.signal })])
      .then(([sectorResponse, pointResponse]) => { setSectors(sectorResponse.data.data); setPoints(pointResponse.data.data); setSettled({ key: reload }) })
      .catch((requestError) => { if (!controller.signal.aborted) setSettled({ key: reload, error: responseMessage(requestError) }) })
    return () => controller.abort()
  }, [reload])
  function editSector(value: Sector | null) { setSector(value); setSectorCode(value?.code ?? ''); setSectorName(value?.name ?? '') }
  function editPoint(value: Point | null) { setPoint(value); setPointSector(value ? String(value.sector_id) : ''); setPointCode(value?.code ?? ''); setPointName(value?.name ?? ''); setPointAddress(value?.address ?? ''); chooseSchedule('', value) }
  async function saveSector(event: FormEvent<HTMLFormElement>) {
    event.preventDefault(); if (!canManage) return; setBusy(true); setError(''); setNotice('')
    try { const body = { code: sectorCode, name: sectorName }; if (sector) await api.patch(`/api/sectors/${sector.id}`, body); else await api.post('/api/sectors', body); editSector(null); setNotice('Sector guardado.'); await load() }
    catch (requestError) { setError(responseMessage(requestError)) } finally { setBusy(false) }
  }
  async function savePoint(event: FormEvent<HTMLFormElement>) {
    event.preventDefault(); if (!canManage) return; setBusy(true); setError(''); setNotice('')
    try {
      let pending: number | undefined
      if (scheduleCampaign && ends <= starts) { setError('La hora de término debe ser posterior a la hora de inicio.'); return }
      const previous = point?.schedules?.find((item) => String(item.campaign_id) === scheduleCampaign)
      if (point && scheduleCampaign && (previous?.delivery_date !== date || previous?.starts_at.slice(0, 5) !== starts || previous?.ends_at.slice(0, 5) !== ends)) {
        const { data } = await api.get<{ data: { pending_count: number } }>('/api/delivery-points/' + point.id + '/campaigns/' + scheduleCampaign + '/schedule-impact')
        pending = data.data.pending_count
        if (!window.confirm('Inscripciones pendientes afectadas: ' + pending + '. Comunica el cambio a los beneficiarios afectados. ¿Deseas guardar la programación?')) return
      }
      const body = { sector_id: Number(pointSector), code: pointCode, name: pointName, address: pointAddress || null,
        ...(scheduleCampaign ? { schedule: { campaign_id: Number(scheduleCampaign), delivery_date: date, starts_at: starts, ends_at: ends, confirmed_pending_count: pending } } : {}),
      }
      if (point) await api.patch('/api/delivery-points/' + point.id, body)
      else await api.post('/api/delivery-points', body)
      editPoint(null)
      setNotice('Punto de entrega guardado.')
      await load()
    }
    catch (requestError) { setError(responseMessage(requestError)) } finally { setBusy(false) }
  }
  async function toggleActive(url: string, value: { id: number; is_active: boolean }) {
    if (!canManage) return
    setError(''); setNotice('')
    try { await api.patch(`${url}/${value.id}`, { is_active: !value.is_active }); setNotice(value.is_active ? 'Elemento desactivado.' : 'Elemento activado.'); await load() }
    catch (requestError) { setError(responseMessage(requestError)) }
  }

  return <section className="campaign-page"><div className="mb-4"><p className="text-success fw-semibold mb-1">Territorio</p><h1 className="h3 mb-0">Territorios y puntos de entrega</h1></div><ErrorMessage>{error}</ErrorMessage>{notice && <div className="alert alert-success" role="status">{notice}</div>}
    <div className="row g-4"><div className="col-12 col-xl-6"><div className="card border-0 shadow-sm mb-4"><div className="card-body"><h2 className="h5">Sectores</h2><LoadState loading={listState.loading} error={listState.error} retry={() => void load()} empty={sectors.length === 0} emptyText="No hay sectores registrados."><div className="table-responsive"><table className="table align-middle"><thead><tr><th>Código</th><th>Territorio</th><th>Estado</th><th>Resumen</th><th /></tr></thead><tbody>{sectors.map((item) => <tr key={item.id}><td>{item.code}</td><td>{item.name}</td><td>{item.is_active ? 'Activo' : 'Inactivo'}</td><td>{item.organizations_count ?? 0} organizaciones · {item.delivery_points_count ?? 0} puntos · {item.children_count ?? 0} beneficiarios</td><td className="text-nowrap">{canManage && <><button className="btn btn-sm btn-outline-success me-2" onClick={() => editSector(item)} type="button">Editar</button><button className="btn btn-sm btn-outline-secondary" onClick={() => void toggleActive('/api/sectors', item)} type="button">{item.is_active ? 'Desactivar' : 'Activar'}</button></>}</td></tr>)}</tbody></table></div></LoadState></div></div>{canManage && <form className="card border-0 shadow-sm" onSubmit={(event) => void saveSector(event)}><div className="card-body"><h3 className="h6">{sector ? 'Editar sector' : 'Nuevo sector'}</h3><div className="mb-3"><label className="form-label" htmlFor="sector-code">Código</label><input className="form-control" id="sector-code" maxLength={40} onChange={(event) => setSectorCode(event.target.value)} required value={sectorCode} /></div><div className="mb-3"><label className="form-label" htmlFor="sector-name">Nombre</label><input className="form-control" id="sector-name" maxLength={120} onChange={(event) => setSectorName(event.target.value)} required value={sectorName} /></div><button className="btn btn-success" disabled={busy} type="submit">Guardar sector</button>{sector && <button className="btn btn-outline-secondary ms-2" onClick={() => editSector(null)} type="button">Cancelar</button>}</div></form>}</div>
      <div className="col-12 col-xl-6"><div className="card border-0 shadow-sm mb-4"><div className="card-body"><h2 className="h5">Puntos de entrega</h2><LoadState loading={listState.loading} error={listState.error} retry={() => void load()} empty={points.length === 0} emptyText="No hay puntos registrados."><div className="table-responsive"><table className="table align-middle"><thead><tr><th>Punto</th><th>Sector</th><th>Estado</th><th /></tr></thead><tbody>{points.map((item) => <tr key={item.id}><td><strong>{item.name}</strong><div className="small text-secondary">{item.code}</div></td><td>{item.sector?.name}
  {item.schedules?.length ? item.schedules.map((schedule) => <div key={schedule.campaign_id} className="mt-1">
    <strong className="small">{scheduleCampaigns.find((campaign) => campaign.id === schedule.campaign_id)?.name ?? 'Campaña'}</strong>
    <PickupDetails pickup={{ name: item.name, address: item.address, schedule }} />
  </div>) : <div className="small text-secondary">Fecha y horario por definir</div>}
</td><td>{item.is_active ? 'Activo' : 'Inactivo'}</td><td className="text-nowrap">{canManage && <><button className="btn btn-sm btn-outline-success me-2" onClick={() => editPoint(item)} type="button">Editar</button><button className="btn btn-sm btn-outline-secondary" onClick={() => void toggleActive('/api/delivery-points', item)} type="button">{item.is_active ? 'Desactivar' : 'Activar'}</button></>}</td></tr>)}</tbody></table></div></LoadState></div></div>{canManage && <form className="card border-0 shadow-sm" onSubmit={(event) => void savePoint(event)}><div className="card-body"><h3 className="h6">{point ? 'Editar punto' : 'Nuevo punto'}</h3><div className="mb-3"><label className="form-label" htmlFor="point-sector">Sector</label><select className="form-select" id="point-sector" onChange={(event) => setPointSector(event.target.value)} required value={pointSector}><option value="">Selecciona un sector activo</option>{sectors.filter((item) => item.is_active).map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}</select></div><div className="mb-3"><label className="form-label" htmlFor="point-code">Código</label><input className="form-control" id="point-code" maxLength={40} onChange={(event) => setPointCode(event.target.value)} required value={pointCode} /></div><div className="mb-3"><label className="form-label" htmlFor="point-name">Nombre</label><input className="form-control" id="point-name" maxLength={160} onChange={(event) => setPointName(event.target.value)} required value={pointName} /></div><div className="mb-3"><label className="form-label" htmlFor="point-address">Dirección</label><input className="form-control" id="point-address" maxLength={255} onChange={(event) => setPointAddress(event.target.value)} value={pointAddress} /></div><fieldset className="border rounded p-3 mb-3">
  <legend className="h6">Programación</legend>
  <label htmlFor="schedule-campaign" className="form-label">Campaña</label>
  <select id="schedule-campaign" className="form-select mb-2" required={!point} value={scheduleCampaign} onChange={(event) => chooseSchedule(event.target.value)}>
    <option value="">{point ? 'Selecciona una campaña para programar' : 'Selecciona la campaña'}</option>
    {scheduleCampaigns.map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}
  </select>
  {scheduleCampaign && <div className="row g-2">
    <label className="col-12">Fecha de entrega<input id="schedule-date" type="date" className="form-control" required value={date} min={campaign?.starts_on?.slice(0, 10)} max={campaign?.ends_on?.slice(0, 10)} onChange={(event) => setDate(event.target.value)} /></label>
    <label className="col-6">Hora de inicio<input id="schedule-start" type="time" className="form-control" required value={starts} onChange={(event) => setStarts(event.target.value)} /></label>
    <label className="col-6">Hora de término<input id="schedule-end" type="time" className="form-control" required value={ends} onChange={(event) => setEnds(event.target.value)} /></label>
  </div>}
</fieldset><button className="btn btn-success" disabled={busy} type="submit">Guardar punto</button>{point && <button className="btn btn-outline-secondary ms-2" onClick={() => editPoint(null)} type="button">Cancelar</button>}</div></form>}</div>
    </div>
  </section>
}

const initialChild = { first_name: '', last_name: '', second_last_name: '', birth_date: '', document_type: 'rut' as DocumentType, document_number: '', sex: '', address: '', sector_id: '', observations: '' }
const initialGuardian = { first_name: '', last_name: '', second_last_name: '', rut: '', phone: '', email: '', without_run: false }

type RegistrationToy = { toy_id: number; available_quantity: number; toy: { name: string; sku: string } }

export function CampaignRegistrationsPage() {
  const [campaigns, setCampaigns] = useState<Campaign[]>([]); const [sectors, setSectors] = useState<Sector[]>([]); const [points, setPoints] = useState<Point[]>([])
  const [registrations, setRegistrations] = useState<Registration[]>([]); const [campaignId, setCampaignId] = useState(''); const [pointId, setPointId] = useState('')
  const [child, setChild] = useState(initialChild); const [guardian, setGuardian] = useState(initialGuardian); const [relationship, setRelationship] = useState('madre'); const [primary, setPrimary] = useState(true); const [authorized, setAuthorized] = useState(true)
  const [candidates, setCandidates] = useState<Candidate[]>([]); const [duplicateChoice, setDuplicateChoice] = useState(''); const [canonicalId, setCanonicalId] = useState('')
  const [justification, setJustification] = useState('')
  const alreadyRegistered = candidates.some((candidate) => candidate.registered_in_campaign)
  const [search, setSearch] = useState(''); const [error, setError] = useState(''); const [notice, setNotice] = useState(''); const [busy, setBusy] = useState(false); const [checked, setChecked] = useState(false)
  const { hasPermission } = useAuth()
  const [organization, setOrganization] = useState('')
  const [toyChoice, setToyChoice] = useState<{ key: string; id: string }>()
  const [toyOptions, setToyOptions] = useState<{ key: string; items: RegistrationToy[]; error?: string }>()
  const [toyReload, setToyReload] = useState(0)
  const canSelectOrganization = hasPermission('organizations.manage')
  const organizations = useInventoryOptions(canSelectOrganization && child.sector_id ? '/api/organizations?is_active=1&sector_id=' + child.sector_id : null)
  const requestPending = useRef(false)
  const selectedPoint = points.find((item) => String(item.id) === pointId)
  const campaign = campaigns.find((item) => String(item.id) === campaignId)
  const agePreview = campaign && ageForCampaign(child.birth_date, campaign.starts_on)
  const selectedSchedule = selectedPoint && scheduleForCampaign(selectedPoint, campaign)
  const canAssign = hasPermission('inventory.manage')
  const toyAge = duplicateChoice === 'existing'
    ? ageForCampaign(candidates.find((candidate) => String(candidate.id) === canonicalId)?.birth_date ?? '', campaign?.starts_on ?? null)
    : agePreview
  const age = toyAge?.group ? toyAge.age : undefined
  const toyKey = canAssign && selectedPoint?.is_active && selectedSchedule && age !== undefined
    ? [campaignId, pointId, age, toyReload].join('|') : ''
  const currentToys = toyOptions?.key === toyKey ? toyOptions : undefined
  const toyId = toyChoice?.key === toyKey && currentToys?.items.some((item) => String(item.toy_id) === toyChoice.id)
    ? toyChoice.id : ''
  const [pointStatus, setPointStatus] = useState<'loading' | 'ready' | 'error'>('loading')

  useEffect(() => {
    if (!toyKey) return
    const controller = new AbortController()
    api.get<{ data: RegistrationToy[] }>('/api/campaign-registrations/available-toys', {
      params: { delivery_point_id: pointId, age }, signal: controller.signal,
    })
      .then(({ data }) => { if (!controller.signal.aborted) setToyOptions({ key: toyKey, items: data.data }) })
      .catch((requestError) => {
        if (!controller.signal.aborted) setToyOptions({ key: toyKey, items: [], error: responseMessage(requestError) })
      })
    return () => controller.abort()
  }, [age, pointId, toyKey])

  // Vuelve a consultar el stock del punto sin perder el juguete elegido, si sigue disponible.
  const refreshToys = () => {
    const next = toyReload + 1
    setToyChoice((choice) => choice?.key === toyKey ? { ...choice, key: [campaignId, pointId, age, next].join('|') } : choice)
    setToyReload(next)
  }

  useEffect(() => {
    if (!campaignId || !child.sector_id) return
    const controller = new AbortController()
    api.get<Page<Point>>('/api/delivery-points', { params: { campaign_id: campaignId, sector_id: child.sector_id, include_unscheduled: 1, per_page: 100 }, signal: controller.signal })
      .then(({ data }) => { if (!controller.signal.aborted) { setPoints(data.data); setPointStatus('ready') } })
      .catch(() => { if (!controller.signal.aborted) setPointStatus('error') })
    return () => controller.abort()
  }, [campaignId, child.sector_id])
  const [optionsSettled, setOptionsSettled] = useState<{ key: number; error?: string }>()
  const [listSettled, setListSettled] = useState<{ key: string; error?: string }>()
  const [optionsReload, setOptionsReload] = useState(0)
  const [reload, setReload] = useState(0)
  const query = useDebouncedValue(search, 350)
  const listKey = campaignId + '|' + query + '|' + reload
  const optionsState = { loading: optionsSettled?.key !== optionsReload, error: optionsSettled?.key === optionsReload ? optionsSettled.error : undefined }
  const listState = { loading: listSettled?.key !== listKey, error: listSettled?.key === listKey ? listSettled.error : undefined }
  const loadRegistrations = useCallback(async () => { setReload((value) => value + 1) }, [])
  useEffect(() => {
    const controller = new AbortController()
    Promise.all([api.get<Page<Campaign>>('/api/campaigns', { params: { status: 'open', per_page: 100 }, signal: controller.signal }), api.get<Page<Sector>>('/api/sectors', { params: { is_active: 1, per_page: 100 }, signal: controller.signal })])
      .then(([campaignResponse, sectorResponse]) => { setCampaigns(campaignResponse.data.data); setSectors(sectorResponse.data.data); setOptionsSettled({ key: optionsReload }) })
      .catch((requestError) => { if (!controller.signal.aborted) setOptionsSettled({ key: optionsReload, error: responseMessage(requestError) }) })
    return () => controller.abort()
  }, [optionsReload])
  useEffect(() => {
    if (!campaignId) return
    const controller = new AbortController()
    api.get<Page<Registration>>('/api/campaign-registrations', { params: { campaign_id: campaignId, search: query || undefined, per_page: 100 }, signal: controller.signal })
      .then((response) => { setRegistrations(response.data.data); setListSettled({ key: listKey }) })
      .catch((requestError) => { if (!controller.signal.aborted) setListSettled({ key: listKey, error: responseMessage(requestError) }) })
    return () => controller.abort()
  }, [campaignId, query, listKey])

  async function checkDuplicates() {
    if (requestPending.current) return
    requestPending.current = true
    setBusy(true); setError(''); setNotice(''); setCandidates([]); setDuplicateChoice(''); setCanonicalId(''); setJustification('')
    try {
      const response = await api.post<{ data: Candidate[] }>('/api/children/possible-duplicates', { ...child, ...documentPayload(child.document_type, child.document_number), campaign_id: campaignId ? Number(campaignId) : undefined })
      setCandidates(response.data.data); setChecked(true)
      setNotice(response.data.data.length ? 'Revisa cada posible coincidencia antes de confirmar.' : 'No se encontraron coincidencias con los datos ingresados.')
    } catch (requestError) { setError(responseMessage(requestError)); setChecked(false) }
    finally { requestPending.current = false; setBusy(false) }
  }

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    if (requestPending.current) return
    setError(''); setNotice('')
    if (!selectedPoint?.is_active || !selectedSchedule) { setError('Selecciona un punto activo con fecha y horario para la campaña.'); return }
    if (!checked) { setError('Busca posibles duplicados antes de confirmar la inscripción.'); return }
    if (candidates.length && (!duplicateChoice || (duplicateChoice === 'existing' && !canonicalId))) { setError('Selecciona cómo resolver las coincidencias.'); return }
    if (duplicateChoice === 'justified' && justification.trim().length < MIN_JUSTIFICATION) { setError(`Escribe una justificación de al menos ${MIN_JUSTIFICATION} caracteres.`); return }
    requestPending.current = true
    setBusy(true)
    try {
      const body: Record<string, unknown> = { campaign_id: Number(campaignId), delivery_point_id: Number(pointId), organization_id: organization ? Number(organization) : undefined, child: { ...child, ...documentPayload(child.document_type, child.document_number), sector_id: Number(child.sector_id), sex: child.sex || null, second_last_name: child.second_last_name || null, address: child.address || null, observations: child.observations || null }, guardian: { ...guardian, second_last_name: guardian.second_last_name || null, phone: guardian.phone || null, email: guardian.email || null }, relationship, is_primary: primary, authorized_to_collect: authorized }
      if (toyId && duplicateChoice !== 'justified') body.toy_id = Number(toyId)
      if (candidates.length && duplicateChoice === 'new') { body.duplicate_resolution = 'new_record'; body.duplicate_candidates_reviewed = candidates.map((candidate) => candidate.id) }
      if (candidates.length && duplicateChoice === 'existing') { body.duplicate_resolution = 'use_existing'; body.canonical_child_id = Number(canonicalId) }
      if (duplicateChoice === 'justified') { body.duplicate_resolution = 'justified'; body.duplicate_justification = justification.trim() }
      const response = await api.post<{ data: Registration }>('/api/campaign-registrations', body)
      setNotice(`Inscripción confirmada: ${response.data.data.code}`); setChild(initialChild); setOrganization(''); setGuardian(initialGuardian); setCandidates([]); setDuplicateChoice(''); setCanonicalId(''); setJustification(''); setChecked(false)
      if (response.data.data.validation_status === 'observed') setNotice(`Inscripción ${response.data.data.code} registrada como observada: la municipalidad revisará la duplicidad antes de cualquier entrega.`)
      else if (toyId) setNotice(`Inscripción confirmada: ${response.data.data.code}. Juguete reservado.`)
      setToyChoice(undefined); setToyReload((value) => value + 1); setPointId('')
      setPoints([])
      await loadRegistrations()
    } catch (requestError) {
      // CR-05: si el menor ya está registrado se muestran las coincidencias y se pide justificar.
      const conflict = duplicateConflict(requestError)
      if (conflict?.data?.length) {
        setCandidates(conflict.data as Candidate[]); setDuplicateChoice(''); setCanonicalId(''); setChecked(true)
        setNotice(conflict.message)
      } else {
        setError(responseMessage(requestError)); setChecked(false)
      }
      if (toyId) setToyReload((value) => value + 1)
    }
    finally { requestPending.current = false; setBusy(false) }
  }

  return <section className="campaign-page"><div className="mb-4"><p className="text-success fw-semibold mb-1">Atención municipal</p><h1 className="h3 mb-0">Inscripciones</h1></div><ErrorMessage>{error}</ErrorMessage>{notice && <div className="alert alert-success" role="status">{notice}</div>}
    {optionsState.loading || optionsState.error ? <LoadState loading={optionsState.loading} error={optionsState.error} retry={() => setOptionsReload((value) => value + 1)} /> : campaigns.length === 0 && <div className="alert alert-warning">No hay campañas abiertas disponibles para inscribir.</div>}
    <form className="card border-0 shadow-sm mb-4" onSubmit={(event) => void submit(event)}><div className="card-body"><h2 className="h5 mb-3">Registrar niño y apoderado</h2><div className="row g-3"><div className="col-12 col-md-6"><label className="form-label" htmlFor="registration-campaign">Campaña</label><select className="form-select" id="registration-campaign" onChange={(event) => { setCampaignId(event.target.value); setPointId(''); setPoints([]); setPointStatus('loading') }} required value={campaignId}><option value="">Selecciona una campaña</option>{campaigns.map((item) => <option key={item.id} value={item.id}>{item.name} · {item.year}</option>)}</select></div><div className="col-12 col-md-6"><label className="form-label" htmlFor="registration-sector">Sector</label><select className="form-select" id="registration-sector" onChange={(event) => { setChild({ ...child, sector_id: event.target.value }); setOrganization(''); setPointId(''); setPoints([]); setPointStatus('loading') }} required value={child.sector_id}><option value="">Selecciona un sector activo</option>{sectors.map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}</select></div>{canSelectOrganization && child.sector_id && <div className="col-12 col-md-6">
      <label className="form-label" htmlFor="registration-organization">Organización</label>
      <select className="form-select" id="registration-organization" value={organization} onChange={(event) => setOrganization(event.target.value)}>
        <option value="">Sin organización registrada</option>
        {organizations?.options.map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}
      </select>
      {organizations?.error && <p role="alert" className="text-danger">{organizations.error}</p>}
    </div>}<div className="col-12 col-md-6"><label className="form-label" htmlFor="registration-point">Punto de entrega</label><select className="form-select" id="registration-point" onChange={(event) => setPointId(event.target.value)} required value={pointId} disabled={!campaignId || !child.sector_id || pointStatus !== 'ready'}><option value="">Selecciona un punto de entrega</option>{points.map((item) => <option key={item.id} value={item.id} disabled={!item.is_active || !scheduleForCampaign(item, campaign)}>{pointLabel(item, campaign)}</option>)}</select>{campaignId && child.sector_id && <PointAvailability status={pointStatus} points={points} campaign={campaign} />}{selectedPoint && <div className="mt-2"><PickupDetails pickup={{ name: selectedPoint.name, address: selectedPoint.address, schedule: selectedSchedule }} /></div>}</div></div>
      <hr /><h3 className="h6">Datos del niño</h3>{agePreview && <p className="small text-secondary">Edad a la fecha de campaña: {agePreview.age} años · {agePreview.group ?? 'Fuera de rango'}</p>}<div className="row g-3"><div className="col-12 col-md-4"><label className="form-label" htmlFor="child-first">Nombres</label><input className="form-control" id="child-first" maxLength={100} onChange={(event) => setChild({ ...child, first_name: event.target.value })} required value={child.first_name} /></div><div className="col-12 col-md-4"><label className="form-label" htmlFor="child-last">Apellido paterno</label><input className="form-control" id="child-last" maxLength={100} onChange={(event) => setChild({ ...child, last_name: event.target.value })} required value={child.last_name} /></div><div className="col-12 col-md-4"><label className="form-label" htmlFor="child-second">Apellido materno</label><input className="form-control" id="child-second" maxLength={100} onChange={(event) => setChild({ ...child, second_last_name: event.target.value })} value={child.second_last_name} /></div><div className="col-12 col-md-4"><label className="form-label" htmlFor="child-birth">Fecha de nacimiento</label><input className="form-control" id="child-birth" onChange={(event) => setChild({ ...child, birth_date: event.target.value })} required type="date" value={child.birth_date} /></div><div className="col-12 col-md-4"><DocumentField idPrefix="child" type={child.document_type} number={child.document_number} onChange={(document_type, document_number) => { setChild({ ...child, document_type, document_number }); setChecked(false) }} /></div><div className="col-12 col-md-4"><label className="form-label" htmlFor="child-sex">Sexo (opcional)</label><select className="form-select" id="child-sex" onChange={(event) => setChild({ ...child, sex: event.target.value })} value={child.sex}><option value="">Sin informar</option><option value="F">Femenino</option><option value="M">Masculino</option></select></div><div className="col-12"><label className="form-label" htmlFor="child-address">Dirección</label><input className="form-control" id="child-address" maxLength={255} onChange={(event) => setChild({ ...child, address: event.target.value })} value={child.address} /></div><div className="col-12"><label className="form-label" htmlFor="child-observations">Observaciones</label><textarea className="form-control" id="child-observations" maxLength={2000} onChange={(event) => setChild({ ...child, observations: event.target.value })} rows={2} value={child.observations} /></div></div>
      <hr /><h3 className="h6">Datos del apoderado</h3><div className="row g-3"><div className="col-12 col-md-4"><label className="form-label" htmlFor="guardian-first">Nombres</label><input className="form-control" id="guardian-first" maxLength={100} onChange={(event) => setGuardian({ ...guardian, first_name: event.target.value })} required value={guardian.first_name} /></div><div className="col-12 col-md-4"><label className="form-label" htmlFor="guardian-last">Apellido paterno</label><input className="form-control" id="guardian-last" maxLength={100} onChange={(event) => setGuardian({ ...guardian, last_name: event.target.value })} required value={guardian.last_name} /></div><div className="col-12 col-md-4"><label className="form-label" htmlFor="guardian-second">Apellido materno</label><input className="form-control" id="guardian-second" maxLength={100} onChange={(event) => setGuardian({ ...guardian, second_last_name: event.target.value })} value={guardian.second_last_name} /></div><div className="col-12 col-md-4">{guardian.without_run ? <p className="form-text mt-4 mb-0">Sin RUN: la entrega será por retiro subsidiario.</p> : <><label className="form-label" htmlFor="guardian-rut">RUT</label><input className="form-control" id="guardian-rut" onChange={(event) => setGuardian({ ...guardian, rut: event.target.value })} required value={guardian.rut} /></>}<div className="form-check mt-1"><input checked={guardian.without_run} className="form-check-input" id="guardian-without-run" onChange={(event) => setGuardian({ ...guardian, without_run: event.target.checked, rut: '' })} type="checkbox" /><label className="form-check-label small" htmlFor="guardian-without-run">No tiene RUN</label></div></div><div className="col-12 col-md-4"><label className="form-label" htmlFor="guardian-phone">Teléfono</label><input className="form-control" id="guardian-phone" maxLength={40} onChange={(event) => setGuardian({ ...guardian, phone: event.target.value })} value={guardian.phone} /></div><div className="col-12 col-md-4"><label className="form-label" htmlFor="guardian-email">Correo</label><input className="form-control" id="guardian-email" maxLength={254} onChange={(event) => setGuardian({ ...guardian, email: event.target.value })} type="email" value={guardian.email} /></div><div className="col-12 col-md-4"><label className="form-label" htmlFor="guardian-relationship">Parentesco</label><input className="form-control" id="guardian-relationship" maxLength={40} onChange={(event) => setRelationship(event.target.value)} required value={relationship} /></div><div className="col-12 col-md-4 form-check mt-5 ms-3"><input checked={primary} className="form-check-input" id="guardian-primary" onChange={(event) => setPrimary(event.target.checked)} type="checkbox" /><label className="form-check-label" htmlFor="guardian-primary">Apoderado principal</label></div><div className="col-12 col-md-4 form-check mt-5 ms-3"><input checked={authorized} className="form-check-input" id="guardian-authorized" onChange={(event) => setAuthorized(event.target.checked)} type="checkbox" /><label className="form-check-label" htmlFor="guardian-authorized">Autorizado para retirar</label></div></div>
      {candidates.length > 0 && <div className="alert alert-warning mt-4">
        <h3 className="h6">{alreadyRegistered ? 'El menor ya está inscrito en esta campaña' : 'Posibles coincidencias'}</h3>
        <ul className="mb-3">{candidates.map((candidate) => <li key={candidate.id}>{candidate.first_name} {candidate.last_name} {candidate.second_last_name} · {candidate.birth_date}{candidate.registered_in_campaign && <span className="badge text-bg-danger ms-2">Ya inscrito en esta campaña</span>}</li>)}</ul>
        {!alreadyRegistered && <div className="form-check"><input checked={duplicateChoice === 'new'} className="form-check-input" id="duplicate-new" onChange={() => setDuplicateChoice('new')} type="radio" /><label className="form-check-label" htmlFor="duplicate-new">Confirmo que es un niño distinto; conservar ambos registros.</label></div>}
        {candidates.filter((candidate) => !candidate.registered_in_campaign).map((candidate) => <div className="form-check" key={candidate.id}><input checked={duplicateChoice === 'existing' && canonicalId === String(candidate.id)} className="form-check-input" id={`duplicate-${candidate.id}`} onChange={() => { setDuplicateChoice('existing'); setCanonicalId(String(candidate.id)) }} type="radio" /><label className="form-check-label" htmlFor={`duplicate-${candidate.id}`}>Usar el registro existente de {candidate.first_name} {candidate.last_name}.</label></div>)}
        <div className="form-check"><input checked={duplicateChoice === 'justified'} className="form-check-input" id="duplicate-justified" onChange={() => setDuplicateChoice('justified')} type="radio" /><label className="form-check-label" htmlFor="duplicate-justified">Inscribir de todas formas con una justificación (quedará observada para revisión municipal).</label></div>
        {duplicateChoice === 'justified' && <DuplicateJustification id="registration-justification" value={justification} onChange={setJustification} />}
      </div>}
      {canAssign && <div className="mt-4">
        <div className="d-flex align-items-center justify-content-between gap-2">
          <label className="form-label" htmlFor="registration-toy">Juguete para reservar</label>
          <button className="btn btn-link btn-sm p-0 mb-2" type="button" onClick={refreshToys}
            disabled={busy || !toyKey || !currentToys}>Actualizar</button>
        </div>
        <select className="form-select" id="registration-toy" value={toyId}
          onChange={(event) => setToyChoice({ key: toyKey, id: event.target.value })}
          disabled={busy || !currentToys?.items.length} aria-describedby="registration-toy-help">
          <option value="">Continuar sin juguete</option>
          {currentToys?.items.map((item) => <option key={item.toy_id} value={item.toy_id}>
            {item.toy.name} · {item.toy.sku} · {item.available_quantity} disponibles
          </option>)}
        </select>
        <div className="form-text" id="registration-toy-help" role="status">
          {!toyKey && 'Selecciona el punto de entrega e indica una fecha de nacimiento válida.'}
          {toyKey && !currentToys && 'Consultando stock del punto de entrega…'}
          {currentToys?.error && <>{currentToys.error} <button className="btn btn-link btn-sm p-0" type="button" onClick={refreshToys}>Reintentar</button></>}
          {currentToys && !currentToys.error && (currentToys.items.length
            ? 'Al confirmar, se reservará una unidad del juguete seleccionado. La entrega requiere validación municipal.'
            : 'No hay juguetes compatibles con stock disponible en este punto de entrega.')}
        </div>
      </div>}
      <div className="d-flex flex-wrap gap-2 mt-4"><button className="btn btn-outline-success" disabled={busy || !child.first_name || !child.last_name || !child.birth_date} onClick={() => void checkDuplicates()} type="button">{busy ? 'Buscando…' : 'Buscar posibles duplicados'}</button><button className="btn btn-success" disabled={busy || !campaignId || !pointId || !selectedSchedule || !checked || (!guardian.rut && !guardian.without_run)} type="submit">{busy ? 'Guardando…' : 'Confirmar inscripción'}</button></div>
    </div></form>
    <div className="card border-0 shadow-sm"><div className="card-body"><div className="d-flex flex-wrap align-items-end justify-content-between gap-3 mb-3"><div><h2 className="h5 mb-1">Niños inscritos</h2><p className="text-secondary small mb-0">El código es único y se puede usar como base para un QR posterior.</p></div><div className="d-flex gap-2"><select aria-label="Filtrar por campaña" className="form-select" onChange={(event) => { const value = event.target.value; setCampaignId(value); if (!value) setRegistrations([]) }} value={campaignId}><option value="">Selecciona campaña</option>{campaigns.map((item) => <option key={item.id} value={item.id}>{item.name} · {item.year}</option>)}</select><input aria-label="Buscar inscripción" className="form-control" onChange={(event) => setSearch(event.target.value)} placeholder="Nombre, código, RUT o IPE" value={search} /></div></div>{!campaignId ? <p className="text-secondary mb-0">Selecciona una campaña para consultar inscripciones.</p> : <LoadState loading={listState.loading} error={listState.error} retry={() => void loadRegistrations()} empty={registrations.length === 0} emptyText="No hay inscripciones para mostrar."><div className="table-responsive"><table className="table align-middle"><thead><tr><th>Código</th><th>Niño</th><th>Edad</th><th>Sector / punto</th><th>Apoderado</th><th>Estado</th></tr></thead><tbody>{registrations.map((item) => <tr key={item.id}><td><code>{item.code}</code></td><td>{item.child.first_name} {item.child.last_name} {item.child.second_last_name}</td><td>{item.child.age_at_campaign_reference} · {item.child.age_group ?? 'Sin rango'}</td><td>{item.child.sector?.name}<div className="small text-secondary">{item.delivery_point.name}</div></td><td>{item.child.guardians.map((guardian) => guardian.name).join(', ') || '—'}</td><td>{item.status}<div className="small text-secondary">{validationLabel(item.validation_status)}</div>{item.duplicate_justification && <div className="small text-warning-emphasis" title={item.duplicate_justification}>Duplicidad justificada</div>}</td></tr>)}</tbody></table></div></LoadState>}</div></div>
  </section>
}
