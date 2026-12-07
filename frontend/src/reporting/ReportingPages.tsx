import { useEffect, useMemo, useState } from 'react'
import type { FormEvent } from 'react'
import { api, initializeCsrf, responseMessage } from '../lib/api'
import { useAuth } from '../auth/useAuth'

type Option = { id: number; name: string; year?: number; sector_id?: number }
type Page<T> = { data: T[]; last_page: number; current_page: number; total: number }
type Cell = string | number | null
type Row = Record<string, Cell>
type Report = {
  key: string
  label: string
  columns: Record<string, string>
  filters: { campaign: boolean; sector: boolean; point: boolean; date: boolean; statuses: string[] }
}
const number = new Intl.NumberFormat('es-CL')
const pesos = new Intl.NumberFormat('es-CL', { style: 'currency', currency: 'CLP', maximumFractionDigits: 0 })

function display(key: string, value: Cell) {
  if (value == null) return '—'
  if (key.endsWith('_clp')) return pesos.format(BigInt(value))
  if (key === 'status') return String(value).replaceAll('_', ' ')
  return typeof value === 'number' && !key.endsWith('id') ? number.format(value) : String(value)
}

function useResource<T>(load: ((signal: AbortSignal) => Promise<T>) | null) {
  const [result, setResult] = useState<{ load: typeof load; data?: T; error?: string }>()
  useEffect(() => {
    if (!load) return
    const control = new AbortController()
    void load(control.signal).then(
      (data) => { if (!control.signal.aborted) setResult({ load, data }) },
      (error: unknown) => { if (!control.signal.aborted) setResult({ load, error: responseMessage(error) }) },
    )
    return () => control.abort()
  }, [load])
  return { data: result?.load === load ? result?.data : undefined, error: result?.load === load ? result?.error : undefined,
    loading: Boolean(load && result?.load !== load) }
}

async function allOptions(path: string, signal: AbortSignal) {
  const items: Option[] = []
  let last = 1
  for (let page = 1; page <= last; page++) {
    const { data } = await api.get<Page<Option>>(path, { params: { page, per_page: 100 }, signal })
    last = data.last_page
    items.push(...data.data)
  }
  return items
}

const loadCampaigns = (signal: AbortSignal) => allOptions('/api/campaigns', signal)
const loadSectors = (signal: AbortSignal) => allOptions('/api/sectors', signal)
const loadPoints = (signal: AbortSignal) => allOptions('/api/delivery-points', signal)
const loadReports = async (signal: AbortSignal) => (await api.get<{ data: Report[] }>('/api/reports', { signal })).data.data

function OptionSelect({ label, value, options, placeholder, onChange }: {
  label: string; value: string; options: Option[]; placeholder?: string; onChange: (value: string) => void
}) {
  return <label className="form-label d-block">{label}
    <select className="form-select mt-1" value={value} onChange={(event) => onChange(event.target.value)}>
      {placeholder !== undefined && <option value="">{placeholder}</option>}
      {options.map((option) => <option key={option.id} value={option.id}>{option.name}{option.year ? ` · ${option.year}` : ''}</option>)}
    </select>
  </label>
}

function Feedback({ loading, error }: { loading?: boolean; error?: string }) {
  if (error) return <p className="alert alert-danger" role="alert">{error}</p>
  if (loading) return <p className="text-secondary" role="status">Cargando…</p>
  return null
}

type Filters = Record<string, string>

function ReportPanel({ report }: { report: Report }) {
  const { hasPermission } = useAuth()
  const campaigns = useResource(report.filters.campaign ? loadCampaigns : null)
  const sectors = useResource(report.filters.sector && hasPermission('sectors.view') ? loadSectors : null)
  const points = useResource(report.filters.point && hasPermission('delivery_points.view') ? loadPoints : null)
  const [draft, setDraft] = useState<Filters>({})
  const [applied, setApplied] = useState<Filters | null>(null)
  const [page, setPage] = useState(1)
  const [exporting, setExporting] = useState('')
  const [exportError, setExportError] = useState<string>()
  const defaultCampaign = String(campaigns.data?.[0]?.id ?? '')
  const allowNoCampaign = report.key === 'movements'
  const campaign = draft.campaign_id ?? defaultCampaign
  const load = useMemo(() => applied ? async (signal: AbortSignal) =>
    (await api.get<Page<Row>>(`/api/reports/${report.key}`, { params: { ...applied, page }, signal })).data : null,
  [applied, page, report.key])
  const result = useResource(load)
  const columns = Object.entries(report.columns)

  function apply(event: FormEvent) {
    event.preventDefault()
    setExportError(undefined)
    setPage(1)
    setApplied(Object.fromEntries(Object.entries({ ...draft, campaign_id: report.filters.campaign ? campaign : '' }).filter(([, value]) => value)))
  }

  async function download(format: 'csv' | 'xlsx') {
    if (!applied) return
    setExporting(format)
    setExportError(undefined)
    try {
      await initializeCsrf()
      const { data } = await api.post<Blob>(`/api/reports/${report.key}/export`, { ...applied, format }, { responseType: 'blob' })
      const url = URL.createObjectURL(data)
      const link = document.createElement('a')
      link.href = url
      link.download = `${report.key}.${format}`
      link.click()
      window.setTimeout(() => URL.revokeObjectURL(url), 1000)
    } catch (error) {
      const blob = (error as { response?: { data?: unknown } }).response?.data
      const detail = blob instanceof Blob ? await blob.text().then((text: string) => {
        try {
          const body = JSON.parse(text) as { message?: string; errors?: Record<string, string[]> }
          return Object.values(body.errors ?? {})[0]?.[0] ?? body.message
        } catch { return undefined }
      }, () => undefined) : undefined
      setExportError(detail ?? responseMessage(error))
    } finally {
      setExporting('')
    }
  }

  const optionLoading = campaigns.loading || sectors.loading || points.loading
  return <>
    <form onSubmit={apply} className="card border-0 shadow-sm mb-3"><div className="card-body row g-2 align-items-end">
      {report.filters.campaign && <div className="col-12 col-md-6 col-xl-4">
        <OptionSelect label="Campaña" value={campaign} options={campaigns.data ?? []}
          placeholder={allowNoCampaign ? 'Movimientos sin campaña' : defaultCampaign ? undefined : 'Sin campañas disponibles'}
          onChange={(value) => setDraft({ ...draft, campaign_id: value })} />
      </div>}
      {report.filters.sector && hasPermission('sectors.view') && <div className="col-12 col-md-6 col-xl-4">
        <OptionSelect label="Sector" value={draft.sector_id ?? ''} options={sectors.data ?? []} placeholder="Todos"
          onChange={(value) => setDraft({ ...draft, sector_id: value, point_id: '' })} />
      </div>}
      {report.filters.point && hasPermission('delivery_points.view') && <div className="col-12 col-md-6 col-xl-4">
        <OptionSelect label="Punto de entrega" value={draft.point_id ?? ''} placeholder="Todos"
          options={(points.data ?? []).filter((point) => !draft.sector_id || String(point.sector_id) === draft.sector_id)}
          onChange={(value) => setDraft({ ...draft, point_id: value })} />
      </div>}
      {report.filters.date && (['from', 'to'] as const).map((field) => <label key={field} className="col-6 col-xl-3 form-label">
        {field === 'from' ? 'Desde' : 'Hasta'} (UTC)
        <input className="form-control mt-1" type="date" value={draft[field] ?? ''}
          onChange={(event) => setDraft({ ...draft, [field]: event.target.value })} />
      </label>)}
      {report.filters.statuses.length > 0 && <label className="col-12 col-sm-6 col-xl-3 form-label">
        Estado<select className="form-select mt-1" value={draft.status ?? ''} onChange={(event) => setDraft({ ...draft, status: event.target.value })}>
          <option value="">Todos</option>
          {report.filters.statuses.map((state) => <option key={state} value={state}>{display('status', state)}</option>)}
        </select>
      </label>}
      <div className="col-auto mb-2"><button type="submit" className="btn btn-success"
        disabled={optionLoading || (report.filters.campaign && !allowNoCampaign && !campaign)}>Aplicar filtros</button></div>
    </div></form>
    <Feedback loading={optionLoading || result.loading} error={campaigns.error ?? sectors.error ?? points.error ?? result.error} />
    <Feedback error={exportError} />
    {exporting && <p role="status">Preparando {exporting.toUpperCase()}…</p>}
    {result.data && <>
      <div className="d-flex flex-wrap align-items-center gap-2 mb-3">
        <span className="text-secondary me-auto">{number.format(result.data.total)} filas</span>
        <button type="button" className="btn btn-outline-success" disabled={Boolean(exporting)} onClick={() => void download('csv')}>Exportar CSV</button>
        <button type="button" className="btn btn-outline-success" disabled={Boolean(exporting)} onClick={() => void download('xlsx')}>Exportar Excel</button>
      </div>
      {result.data.data.length === 0 ? <p className="text-secondary">Sin resultados para los filtros aplicados.</p> :
        <div className="table-responsive"><table className="table table-striped bg-white" aria-label={report.label}>
          <thead><tr>{columns.map(([key, label]) => <th key={key} scope="col">{label}</th>)}</tr></thead>
          <tbody>{result.data.data.map((row, index) => <tr key={index}>
            {columns.map(([key]) => <td key={key}>{display(key, row[key])}</td>)}
          </tr>)}</tbody>
        </table></div>}
      <nav className="d-flex align-items-center gap-2 flex-wrap" aria-label="Páginas del reporte">
        <button type="button" className="btn btn-outline-secondary" disabled={page <= 1} onClick={() => setPage(page - 1)}>Anterior</button>
        <span>Página {page} de {result.data.last_page}</span>
        <button type="button" className="btn btn-outline-secondary" disabled={page >= result.data.last_page} onClick={() => setPage(page + 1)}>Siguiente</button>
      </nav>
    </>}
  </>
}

export function ReportsPage({ embedded = false }: { embedded?: boolean }) {
  const [selected, setSelected] = useState('')
  const catalog = useResource(loadReports)
  const report = catalog.data?.find((item) => item.key === selected) ?? catalog.data?.[0]
  return <section>
    {embedded ? <h2 className="h4 mb-3">Reportes y exportación</h2> : <h1 className="h2 mb-3">Reportes</h1>}
    <Feedback loading={catalog.loading} error={catalog.error} />
    {catalog.data?.length === 0 && <p className="text-secondary">No hay reportes disponibles para tus permisos.</p>}
    {report && <>
      <label className="form-label mb-3">Tipo de reporte
        <select className="form-select mt-1" value={report.key} onChange={(event) => setSelected(event.target.value)}>
          {catalog.data?.map((item) => <option key={item.key} value={item.key}>{item.label}</option>)}
        </select>
      </label>
      <ReportPanel key={report.key} report={report} />
    </>}
  </section>
}
