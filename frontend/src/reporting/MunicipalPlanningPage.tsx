import { useEffect, useState, type FormEvent } from 'react'
import { updatedAt, useAutoRefresh } from '../lib/useAutoRefresh'
import { Link, useSearchParams } from 'react-router-dom'
import { api, responseMessage } from '../lib/api'
import { useInventoryOptions } from '../inventory/inventoryApi'

const filters = {
  campaign_id: '', year: '', sector_id: '', organization_id: '', organization_type: '', point_id: '',
  sex: '', age_group: '', validation_status: '', status: '', registration_from: '', registration_to: '', delivery_from: '', delivery_to: '',
}
type Filters = typeof filters
type Option = { id: number; name: string; year?: number; sector_id?: number; type?: string }
type Row = {
  registered: number; unique_beneficiaries: number; preliminary: number; validated: number; needs_review: number;
  pending_validation: number; observed: number; historical: number; possible_duplicates: number; confirmed_duplicates: number;
  cancelled: number; validated_delivered: number; validated_pending: number; effective_deliveries: number; delivered_units: number;
  assigned: number; reserved: number; blocked_reserved: number; observed_reserved: number; undelivered: number;
  territory?: string; sector_id?: number; organization?: string; organization_id?: number; organization_type?: string; sex?: string; age_group?: string
}
type Supply = {
  physical: number; reserved: number; available: number; central_physical: number; points_physical: number; usable_available: number;
  unavailable_unreserved: number; validated: number; validated_delivered: number; validated_pending: number; covered_reservations: number;
  reserved_validated_pending: number; blocked_reserved: number; observed_reserved: number; other_campaign_reservations: number; deficit: number; surplus: number
}
type Series = { label: string; value: number }[]
type Snapshot = {
  annulments?: number; delivery_warnings?: number
  reconciliation?: { physical_difference: number; reserved_difference: number; inconsistent_lines: number; insufficient_history: number }
  campaign: { name: string; year: number }; generated_at: string; reference: { earliest?: string; latest?: string }; totals: Row;
  validation_progress: number; delivery_progress: number; inventory: Supply; groups: Record<string, Row[]>;
  registrations_by_date: Series; deliveries_by_date: Series;
  points: { id: number; label: string; pending: number; covered_reservations: number; usable_available: number; deficit: number }[]
}
const ageLabels: Record<string, string> = { '0-3': '0–3 años', '4-7': '4–7 años', '8-10': '8–10 años', unknown: 'Sin rango' }
const sexLabels: Record<string, string> = { F: 'Femenino', M: 'Masculino', unknown: 'Sin informar' }
const orgLabels: Record<string, string> = { junta_vecinos: 'Junta de Vecinos', jardin_infantil: 'Jardín infantil', otra: 'Otra organización' }
const validation = { pending: 'Pendiente de validación', validated: 'Validado', observed: 'Observado', matches: 'Posible duplicado', duplicate: 'Duplicado confirmado', legacy: 'Histórico sin decisión' }
const operational = { registrado: 'Registrado', juguete_asignado: 'Juguete asignado', entregado: 'Entregado', anulado: 'Anulado' }
const fmt = new Intl.NumberFormat('es-CL')

function Select({ label, value, options, onChange }: {
  label: string; value: string; options: [string, string][]; onChange: (value: string) => void
}) {
  return <label className="form-label mb-0">{label}
    <select className="form-select mt-1" value={value} onChange={(event) => onChange(event.target.value)}>
      <option value="">Todos</option>
      {options.map(([id, name]) => <option value={id} key={id}>{name}</option>)}
    </select>
  </label>
}

function Cards({ items }: { items: [string, number | string][] }) {
  return <dl className="row g-2">
    {items.map(([label, count]) => <div className="col-6 col-lg-3" key={label}>
      <div className="card border-0 shadow-sm h-100 metric-card"><div className="card-body">
        <dt className="small text-secondary">{label}</dt><dd className="h4 mb-0">{typeof count === 'number' ? fmt.format(count) : count}</dd>
      </div></div>
    </div>)}
  </dl>
}

function Groups({ title, rows, kind }: { title: string; rows: Row[]; kind: 'territory' | 'organization' | 'age' | 'sex' }) {
  const label = (row: Row) => {
    if (kind === 'age') return ageLabels[row.age_group ?? 'unknown']
    if (kind === 'sex') return sexLabels[row.sex ?? 'unknown']
    if (kind === 'territory') return row.territory ?? 'Sin territorio'
    return [row.organization ?? 'Sin organización', orgLabels[row.organization_type ?? ''], row.territory ?? 'Sin territorio'].filter(Boolean).join(' · ')
  }
  return <section className="card card-body border-0 shadow-sm mb-3">
    <h2 className="h5">{title}</h2>
    {!rows.length ? <p className="text-secondary mb-0">Sin datos para el filtro.</p> : <div className="table-responsive" role="region" tabIndex={0} aria-label={title}>
      <table className="table table-sm align-middle mb-0">
        <thead><tr><th scope="col">Grupo</th>{['Registros', 'Preliminar', 'Validados', 'Por revisar', 'Observados', 'Asignados', 'Entregas en periodo', 'Pendientes validados', 'Avance'].map((value) => <th scope="col" key={value}>{value}</th>)}</tr></thead>
        <tbody>{rows.map((row) => <tr key={[row.sector_id, row.organization_id, row.age_group, row.sex].join('/')}>
          <th scope="row">{label(row)}</th>
          {[row.registered, row.preliminary, row.validated, row.needs_review, row.observed, row.assigned, row.effective_deliveries, row.validated_pending].map((value, index) => <td key={index}>{fmt.format(value)}</td>)}
          <td>{row.validated ? fmt.format(Math.round(1000 * row.validated_delivered / row.validated) / 10) : '0'} %</td>
        </tr>)}</tbody>
      </table>
    </div>}
  </section>
}

function SeriesChart({ title, points }: { title: string; points: Series }) {
  const peak = points.reduce((max, entry) => Math.max(max, entry.value), 1)
  return <section className="col-12 col-xl-6">
    <div className="card card-body border-0 shadow-sm h-100"><h2 className="h5">{title}</h2>
      {!points.length && <p className="text-secondary mb-0">Sin datos para el filtro.</p>}
      <table className="table table-sm mb-0" aria-label={title}><tbody>{points.map(({ label, value }) => <tr key={label}>
        <th scope="row" className="fw-normal">{label}<div className="progress mt-1" style={{ height: 5 }} aria-hidden="true">
          <div className="progress-bar bg-success" style={{ width: 100 * value / peak + '%' }} /></div></th>
        <td className="text-end">{fmt.format(value)}</td>
      </tr>)}</tbody></table>
    </div>
  </section>
}

function DemographicMatrix({ snapshot }: { snapshot: Snapshot }) {
  const rows = snapshot.groups.demographic ?? []
  const groups = Object.keys(ageLabels).filter((age) => age !== 'unknown' || rows.some((row) => row.age_group === age))
  const cells = (age: string, sex: string) => rows.find((row) => row.age_group === age && row.sex === sex)
  const display = (row?: Row) => row ? [row.preliminary, row.validated, row.needs_review].map(fmt.format).join(' / ') : '0 / 0 / 0'
  return <section className="card card-body border-0 shadow-sm mb-3">
    <h2 className="h5">Matriz de demanda por edad y sexo</h2>
    <p className="small text-secondary">Cada celda muestra preliminar / validada / por revisar.</p>
    <div className="table-responsive" role="region" tabIndex={0} aria-label="Matriz de demanda por edad y sexo">
      <table className="table align-middle mb-0">
        <thead><tr><th scope="col">Rango</th>{Object.values(sexLabels).map((name) => <th scope="col" key={name}>{name}</th>)}<th scope="col">Total</th></tr></thead>
        <tbody>{groups.map((age) => <tr key={age}><th scope="row">{ageLabels[age]}</th>
          {Object.keys(sexLabels).map((sex) => <td key={sex}>{display(cells(age, sex))}</td>)}
          <td className="fw-semibold">{display(snapshot.groups.age?.find((row) => row.age_group === age))}</td>
        </tr>)}</tbody>
        <tfoot><tr><th scope="row">Total</th>{Object.keys(sexLabels).map((sex) => <td key={sex}>{display(snapshot.groups.sex?.find((row) => row.sex === sex))}</td>)}<td>{display(snapshot.totals)}</td></tr></tfoot>
      </table>
    </div>
  </section>
}

export function MunicipalPlanningPage({ mode = 'planning', embedded = false }: { mode?: 'dashboard' | 'statistics' | 'planning' | 'accountability'; embedded?: boolean }) {
  const campaigns = useInventoryOptions('/api/campaigns')
  const territories = useInventoryOptions('/api/sectors')
  const organizations = useInventoryOptions('/api/organizations')
  const points = useInventoryOptions('/api/delivery-points')
  const [incoming] = useSearchParams()
  const initial = { ...filters, ...Object.fromEntries([...incoming].filter(([name]) => Object.hasOwn(filters, name))) }
  const [draft, setDraft] = useState<Filters>(initial)
  const [applied, setApplied] = useState<Filters | undefined>(initial.campaign_id ? initial : undefined)
  const [result, setResult] = useState<{ key: string; data?: Snapshot; error?: string; at?: Date }>()
  const accountability = mode === 'accountability'
  const endpoint = accountability ? '/api/municipal-accountability' : '/api/municipal-planning'
  const [exportNotice, setExportNotice] = useState('')
  const [exporting, setExporting] = useState(false)
  const [exportError, setExportError] = useState('')
  const catalog: Option[] = campaigns?.options ?? []
  const defaultCampaign = String(catalog[0]?.id ?? '')
  const current = applied ?? { ...filters, campaign_id: defaultCampaign }
  const draftCampaign = draft.campaign_id || (!applied && !draft.year ? defaultCampaign : '')
  const key = current.campaign_id ? new URLSearchParams(Object.entries(current).filter(([, value]) => value !== '')).toString() : ''
  const data = result?.key === key ? result.data : undefined
  const error = result?.key === key ? result.error : undefined
  const choices = (items: Option[]): [string, string][] => items.map((item) => [String(item.id), item.name])

  // CR-08: las estadísticas se recargan solas cada 30 segundos mientras la pestaña está visible.
  const tick = useAutoRefresh()
  useEffect(() => {
    if (!key) return
    const abort = new AbortController()
    api.get<{ data: Snapshot }>(endpoint + '?' + key, { signal: abort.signal })
      .then(({ data }) => { if (!abort.signal.aborted) setResult({ key, data: data.data, at: new Date() }) })
      .catch((error) => { if (!abort.signal.aborted) setResult((previous) => previous?.key === key && previous.data ? previous : { key, error: responseMessage(error) }) })
    return () => abort.abort()
  }, [endpoint, key, tick])

  function change(name: keyof Filters, value: string) {
    setDraft((previous) => {
      if (name === 'year') return { ...filters, year: value }
      if (name === 'campaign_id') return { ...filters, year: previous.year, campaign_id: value }
      const next = { ...previous, [name]: value }
      if (name === 'sector_id') { next.organization_id = ''; next.point_id = '' }
      if (name === 'organization_type') next.organization_id = ''
      if (name === 'organization_id') next.point_id = ''
      return next
    })
  }

  function apply(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    if (!draftCampaign) return
    setExportError('')
    setApplied({ ...draft, campaign_id: draftCampaign })
    setDraft((value) => ({ ...value, campaign_id: draftCampaign }))
  }

  async function download() {
    if (exporting || !data) return
    setExporting(true)
    setExportNotice('')
    setExportError('')
    try {
      const response = await api.post<Blob>(endpoint + '/export', Object.fromEntries(new URLSearchParams(key)), { responseType: 'blob' })
      const url = URL.createObjectURL(response.data)
      const link = document.createElement('a')
      link.href = url
      link.download = (accountability ? 'rendicion-' : 'planificacion-') + data.campaign.year + '.xlsx'
      link.click()
      setExportNotice('Archivo Excel generado.')
      window.setTimeout(() => URL.revokeObjectURL(url), 1000)
    } catch (error) {
      const blob = (error as { response?: { data?: unknown } }).response?.data
      const detail = blob instanceof Blob ? await blob.text().then((input) => {
        try {
          const body = JSON.parse(input) as { message?: string; errors?: Record<string, string[]> }
          return Object.values(body.errors ?? {})[0]?.[0] ?? body.message
        } catch { return undefined }
      }, () => undefined) : undefined
      setExportError(detail ?? responseMessage(error))
    } finally {
      setExporting(false)
    }
  }

  const title = accountability ? 'Rendición municipal' : mode === 'planning' ? 'Planificación de regalos' : mode === 'statistics' ? 'Estadísticas por campaña' : 'Dashboard administrativo'
  const total = data?.totals
  const supply = data?.inventory
  const allowedOrganizations = (organizations?.options ?? []).filter((item: Option) => (!draft.sector_id || String(item.sector_id) === draft.sector_id)
    && (!draft.organization_type || item.type === draft.organization_type))
  const organization = allowedOrganizations.find((item) => String(item.id) === draft.organization_id) as Option | undefined
  const pointSector = draft.sector_id || String(organization?.sector_id ?? '')
  const list = (items: Record<string, string>) => Object.entries(items)
  const select = (label: string, field: keyof Filters, values: [string, string][]) => <Select label={label} value={draft[field]} options={values} onChange={(value) => change(field, value)} />
  const catalogError = campaigns?.error || territories?.error || organizations?.error || points?.error

  return <section>
    <div className="dashboard-head d-flex flex-wrap gap-3 justify-content-between align-items-center mb-3">
      {embedded ? <h2 className="h4 mb-0">{title}</h2> : <h1 className="h2 mb-0">{title}</h1>}
      <button className="btn btn-success" disabled={!data || exporting} onClick={() => void download()}>{exporting ? 'Generando Excel…' : accountability ? 'Exportar rendición Excel' : 'Exportar planificación Excel'}</button>
    </div>
    {data && result?.at && <p className="small text-secondary" role="status">{updatedAt(result.at)}</p>}
    <form className="card card-body shadow-sm border-0 mb-3" onSubmit={apply}>
      <div className="row g-2 align-items-end">
        <div className="col-6 col-md-3">{select('Año', 'year', [...new Set(catalog.map((item) => item.year).filter(Boolean))].map((year) => [String(year), String(year)]))}</div>
        <div className="col-6 col-md-3"><label className="form-label mb-0">Campaña<select className="form-select mt-1" required value={draftCampaign}
          onChange={(event) => change('campaign_id', event.target.value)}><option value="">Selecciona</option>
          {catalog.filter((item) => !draft.year || String(item.year) === draft.year).map((item) => <option key={item.id} value={item.id}>{item.name} · {item.year}</option>)}
        </select></label></div>
        <div className="col-6 col-md-3">{select('Territorio', 'sector_id', choices(territories?.options ?? []))}</div>
        <div className="col-6 col-md-3">{select('Organización', 'organization_id', choices(allowedOrganizations))}</div>
      </div>
      <details className="mt-3"><summary>Más filtros</summary>
        <div className="row g-2 my-2">
          <div className="col-6 col-md-4">{select('Tipo de organización', 'organization_type', list(orgLabels))}</div>
          <div className="col-6 col-md-4">{select('Punto de entrega', 'point_id', choices((points?.options ?? []).filter((item: Option) => !pointSector || String(item.sector_id) === pointSector)))}</div>
          <div className="col-6 col-md-4">{select('Sexo', 'sex', list(sexLabels))}</div>
          <div className="col-6 col-md-4">{select('Rango de edad', 'age_group', list(ageLabels))}</div>
          <div className="col-6 col-md-4">{select('Validación municipal', 'validation_status', list(validation))}</div>
          <div className="col-6 col-md-4">{select('Estado operativo', 'status', list(operational))}</div>
          {([['registration_from', 'Registro desde'], ['registration_to', 'Registro hasta'], ['delivery_from', 'Entrega desde'], ['delivery_to', 'Entrega hasta']] as const)
            .map(([name, label]) => <label className="col-6 col-md-3 form-label" key={name}>{label}<input className="form-control" type="date" value={draft[name]} onChange={(event) => change(name, event.target.value)} /></label>)}
        </div>
      </details>
      <div className="d-flex gap-2 mt-3"><button className="btn btn-outline-success" disabled={!draftCampaign}>Aplicar filtros</button>
        <button className="btn btn-outline-secondary" type="button" onClick={() => { setDraft(filters); setApplied(undefined); setExportError('') }}>Limpiar filtros</button></div>
    </form>
    {exportNotice && <p className="alert alert-success" role="status">{exportNotice}</p>}
    {(catalogError || error || exportError) && <p className="alert alert-danger" role="alert">{catalogError || error || exportError}</p>}
    {key && !data && !error && <p role="status">Cargando datos de la campaña…</p>}
    {campaigns && !catalog.length && !campaigns.error && <p>No hay campañas disponibles.</p>}
    {data && total && supply && <>
      <p className="small text-secondary">{data.campaign.name} · {data.campaign.year}
        {data.reference.earliest && ' · Referencia de edad: ' + data.reference.earliest + (data.reference.latest !== data.reference.earliest ? ' a ' + data.reference.latest : '')}</p>
      {total.registered === 0 && <p className="alert alert-info">No hay inscripciones para los filtros aplicados.</p>}
      {total.possible_duplicates > 0 && <p className="alert alert-warning">La demanda preliminar incluye identidades todavía en revisión. Usa la demanda validada para planificar.</p>}
      <div className="d-flex flex-wrap justify-content-between gap-2 align-items-center mb-2">
        <h2 className="h5 mb-0">Inscripciones y demanda del filtro</h2>
        <Link className="btn btn-sm btn-outline-success" to={'/admin/validacion?planning=1&' + key}>Consultar inscripciones del filtro</Link>
      </div>
      <Cards items={[
        ['Inscripciones registradas', total.registered], ['Beneficiarios únicos identificados', total.unique_beneficiaries],
        ['Demanda preliminar', total.preliminary], ['Regalos requeridos validados', total.validated],
        ['Pendientes de validación', total.pending_validation], ['Observados', total.observed],
        ['Posibles duplicados', total.possible_duplicates], ['Duplicados confirmados', total.confirmed_duplicates],
        ['Históricos sin decisión', total.historical], ['Anuladas', total.cancelled], ['Regalos asignados', total.assigned], ['Regalos reservados', total.reserved],
        ['Entregas efectivas en periodo', total.effective_deliveries], ['Regalos entregados en periodo', total.delivered_units], ['Inscripciones vigentes sin entrega', total.undelivered],
        ['Demanda validada pendiente', total.validated_pending],
        ['Avance de validación', fmt.format(data.validation_progress) + ' %'], ['Avance de entrega validada', fmt.format(data.delivery_progress) + ' %'],
      ]} />
      {accountability && data.reconciliation && <section className="mb-3">
        <h2 className="h5">Verificación de inventario y entregas</h2>
        <Cards items={[
          ['Entregas anuladas', data.annulments ?? 0], ['Diferencia física', data.reconciliation.physical_difference],
          ['Diferencia reservada', data.reconciliation.reserved_difference], ['Saldos con inconsistencias', data.reconciliation.inconsistent_lines],
          ['Saldos sin historial', data.reconciliation.insufficient_history], ['Entregas con información faltante', data.delivery_warnings ?? 0],
        ]} />
        {(data.reconciliation.inconsistent_lines > 0 || data.reconciliation.insufficient_history > 0 || (data.delivery_warnings ?? 0) > 0) &&
          <p className="alert alert-warning">La rendición contiene diferencias o información histórica insuficiente. Consulta las hojas de conciliación e inventario.</p>}
      </section>}
      {mode !== 'dashboard' && <DemographicMatrix snapshot={data} />}
      <h2 className="h5">Conciliación de toda la campaña y stock compartido</h2>
      <p className="small text-secondary">El déficit estima cobertura global por cantidad. No se acredita compatibilidad por edad o sexo. El stock es actual. El periodo de entrega limita sus eventos, mientras la demanda pendiente considera cualquier entrega efectiva de la campaña.</p>
      <Cards items={[
        ['Demanda validada total', supply.validated], ['Validados con entrega efectiva', supply.validated_delivered], ['Demanda validada pendiente', supply.validated_pending],
        ['Stock físico', supply.physical], ['Stock reservado', supply.reserved], ['Stock disponible sin reserva', supply.available],
        ['Bodega central · stock físico', supply.central_physical], ['Puntos · stock físico', supply.points_physical],
        ['Disponible utilizable', supply.usable_available], ['Disponible no utilizable', supply.unavailable_unreserved],
        ['Reservas para validados pendientes', supply.reserved_validated_pending], ['Beneficiarios pendientes con reserva utilizable', supply.covered_reservations],
        ['Reservas bloqueadas de la campaña', supply.blocked_reserved], ['Reservas de observados de la campaña', supply.observed_reserved],
        ['Reservas de otras campañas', supply.other_campaign_reservations], ['Déficit global estimado', supply.deficit], ['Excedente global estimado', supply.surplus],
      ]} />
      {mode !== 'dashboard' && <>
        <Groups title="Estadísticas por territorio" rows={data.groups.territory ?? []} kind="territory" />
        <Groups title="Estadísticas por organización" rows={data.groups.organization ?? []} kind="organization" />
        <section className="card card-body border-0 shadow-sm mb-3">
          <h2 className="h5">Déficit operativo por punto</h2>
          <p className="small text-secondary">Considera las existencias del punto sin trasladar stock desde bodega u otros puntos.</p>
          {data.points.length === 0 ? <p className="mb-0">Sin puntos para este filtro.</p> : <div className="table-responsive" tabIndex={0} role="region" aria-label="Déficit por punto"><table className="table mb-0">
            <thead><tr><th>Punto</th><th>Validados pendientes</th><th>Con reserva utilizable</th><th>Disponible utilizable</th><th>Déficit</th></tr></thead>
            <tbody>{data.points.map((row) => <tr key={row.id}><th scope="row">{row.label}</th><td>{row.pending}</td><td>{row.covered_reservations}</td><td>{row.usable_available}</td><td>{row.deficit}</td></tr>)}</tbody>
          </table></div>}
        </section>
      </>}
      {mode === 'statistics' && <div className="row g-3">
        <SeriesChart title="Demanda preliminar por territorio" points={(data.groups.territory ?? []).map((row) => ({ label: row.territory ?? 'Sin territorio', value: row.preliminary }))} />
        <SeriesChart title="Demanda validada por organización" points={(data.groups.organization ?? []).map((row) => ({ label: [row.organization ?? 'Sin organización', orgLabels[row.organization_type ?? ''], row.territory ?? 'Sin territorio'].filter(Boolean).join(' · '), value: row.validated }))} />
        <SeriesChart title="Inscripciones por fecha de registro" points={data.registrations_by_date} />
        <SeriesChart title="Entregas efectivas por fecha" points={data.deliveries_by_date} />
        <SeriesChart title="Distribución por edad" points={(data.groups.age ?? []).map((row) => ({ label: ageLabels[row.age_group ?? 'unknown'], value: row.preliminary }))} />
        <SeriesChart title="Distribución por sexo" points={(data.groups.sex ?? []).map((row) => ({ label: sexLabels[row.sex ?? 'unknown'], value: row.preliminary }))} />
        <SeriesChart title="Avance de validación" points={[{ label: 'Preliminares', value: total.preliminary }, { label: 'Validadas', value: total.validated }]} />
        <SeriesChart title="Avance de entrega" points={[{ label: 'Validadas', value: total.validated }, { label: 'Validadas con entrega', value: total.validated_delivered }]} />
        <SeriesChart title="Demanda pendiente y existencias utilizables" points={[
          { label: 'Demanda validada pendiente', value: supply.validated_pending }, { label: 'Reservas utilizables y stock libre', value: supply.covered_reservations + supply.usable_available },
        ]} />
      </div>}
    </>}
  </section>
}
