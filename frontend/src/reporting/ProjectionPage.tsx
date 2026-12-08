import { useEffect, useState, type FormEvent } from 'react'
import { api, initializeCsrf, responseMessage } from '../lib/api'
import { useInventoryOptions } from '../inventory/inventoryApi'

type Summary = {
  historical_registered: number; historical_delivered: number; share_pct: number; delivery_rate: number
  projected_demand: number; projected_deliveries: number; purchase: number
}
type Group = Summary & { territory?: string; sector_id?: number | null; age_group?: string; sex?: string }
type Projection = {
  campaign: { id: number; name: string; year: number }
  assumptions: { history_campaigns: number; baseline_registered: number; observed_growth_pct: number; growth_pct: number; growth_source: 'historical' | 'manual'; margin_pct: number }
  history: { id: number; name: string; year: number; registered: number; delivered: number; delivery_rate: number }[]
  current_registered: number; totals: Summary
  territory: Group[]; age: Group[]; sex: Group[]; matrix: Group[]
}
type CampaignOption = { id: number; name: string; year?: number }
type Params = { campaign_id: string; history_ids: string[]; margin_pct: string; growth_pct: string }

const ageLabels: Record<string, string> = { '0-3': '0–3 años', '4-7': '4–7 años', '8-10': '8–10 años', unknown: 'Sin rango' }
const sexLabels: Record<string, string> = { F: 'Femenino', M: 'Masculino', unknown: 'Sin informar' }
const fmt = new Intl.NumberFormat('es-CL')
const pct = (value: number) => fmt.format(value) + ' %'

function Bars({ title, rows, note }: { title: string; rows: { label: string; values: [string, number, string][] }[]; note?: string }) {
  const peak = Math.max(1, ...rows.flatMap((row) => row.values.map(([, value]) => value)))
  return <section className="col-12 col-xl-6">
    <div className="card card-body border-0 shadow-sm h-100">
      <h3 className="h6">{title}</h3>
      {note && <p className="small text-secondary">{note}</p>}
      {!rows.length && <p className="text-secondary mb-0">Sin datos históricos.</p>}
      <table className="table table-sm mb-0" aria-label={title}><tbody>{rows.map((row) => <tr key={row.label}>
        <th scope="row" className="fw-normal w-50">{row.label}
          {row.values.map(([name, value, color]) => <div key={name} className="progress mt-1" style={{ height: 6 }} title={name} aria-hidden="true">
            <div className={'progress-bar ' + color} style={{ width: 100 * value / peak + '%' }} /></div>)}
        </th>
        <td className="text-end small">{row.values.map(([name, value]) => <div key={name}>{name}: <strong>{fmt.format(value)}</strong></div>)}</td>
      </tr>)}</tbody></table>
    </div>
  </section>
}

function GroupTable({ title, rows, label }: { title: string; rows: Group[]; label: (row: Group) => string }) {
  return <section className="card card-body border-0 shadow-sm mb-3">
    <h3 className="h6">{title}</h3>
    <div className="table-responsive" role="region" tabIndex={0} aria-label={title}>
      <table className="table table-sm align-middle mb-0">
        <thead><tr><th scope="col">Grupo</th><th scope="col">Beneficiarios históricos</th><th scope="col">Participación</th><th scope="col">Tasa real de entrega</th>
          <th scope="col">Demanda proyectada</th><th scope="col">Entregas proyectadas</th><th scope="col">Juguetes a licitar</th></tr></thead>
        <tbody>{rows.map((row) => <tr key={label(row)}>
          <th scope="row">{label(row)}</th><td>{fmt.format(row.historical_registered)}</td><td>{pct(row.share_pct)}</td><td>{pct(row.delivery_rate)}</td>
          <td>{fmt.format(row.projected_demand)}</td><td>{fmt.format(row.projected_deliveries)}</td><td className="fw-semibold">{fmt.format(row.purchase)}</td>
        </tr>)}</tbody>
      </table>
    </div>
  </section>
}

/** CR-09: proyección de compras para licitaciones a partir de campañas históricas y tasas reales de entrega. */
export function ProjectionPage() {
  const campaigns = useInventoryOptions('/api/campaigns')
  const options = ((campaigns?.options ?? []) as CampaignOption[]).slice().sort((a, b) => (b.year ?? 0) - (a.year ?? 0))
  const [draft, setDraft] = useState<Params>()
  const [applied, setApplied] = useState<Params>()
  const [result, setResult] = useState<{ params: Params; data?: Projection; error?: string }>()
  const [exporting, setExporting] = useState(false)
  const [exportError, setExportError] = useState('')

  // Por defecto se proyecta la campaña más reciente usando todas las anteriores como histórico.
  const defaults = (target?: CampaignOption): Params | undefined => target && {
    campaign_id: String(target.id), margin_pct: '5', growth_pct: '',
    history_ids: options.filter((item) => (item.year ?? 0) < (target.year ?? 0)).map((item) => String(item.id)),
  }
  const form = draft ?? defaults(options[0])
  const params = applied ?? defaults(options[0])
  const target = options.find((item) => String(item.id) === form?.campaign_id)
  const paramsKey = params ? JSON.stringify(params) : ''

  useEffect(() => {
    if (!paramsKey) return
    const params = JSON.parse(paramsKey) as Params
    const controller = new AbortController()
    api.get<{ data: Projection }>('/api/municipal-projection', { params: query(params), signal: controller.signal })
      .then(({ data }) => { if (!controller.signal.aborted) setResult({ params, data: data.data }) })
      .catch((error: unknown) => { if (!controller.signal.aborted) setResult({ params, error: responseMessage(error) }) })
    return () => controller.abort()
    // La consulta depende solo del contenido de los parámetros aplicados, no de la identidad del objeto.
  }, [paramsKey])

  function query(value: Params) {
    return {
      campaign_id: value.campaign_id, margin_pct: value.margin_pct || undefined, growth_pct: value.growth_pct || undefined,
      history_ids: value.history_ids.length ? value.history_ids : undefined,
    }
  }

  function apply(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    if (form) setApplied(form)
  }

  async function download() {
    if (!params || exporting) return
    setExporting(true)
    setExportError('')
    try {
      await initializeCsrf()
      const { data } = await api.post<Blob>('/api/municipal-projection/export', {
        campaign_id: params.campaign_id, margin_pct: params.margin_pct || null, growth_pct: params.growth_pct || null,
        history_ids: params.history_ids.length ? params.history_ids.map(Number) : undefined,
      }, { responseType: 'blob' })
      const url = URL.createObjectURL(data)
      const link = document.createElement('a')
      link.href = url
      link.download = 'proyeccion-compras.xlsx'
      link.click()
      window.setTimeout(() => URL.revokeObjectURL(url), 1000)
    } catch (error) {
      setExportError(responseMessage(error))
    } finally {
      setExporting(false)
    }
  }

  const current = result && JSON.stringify(result.params) === JSON.stringify(params) ? result : undefined
  const data = current?.data

  return <section>
    <div className="dashboard-head d-flex flex-wrap gap-3 justify-content-between align-items-center mb-3">
      <h2 className="h4 mb-0">Proyección de compras para licitación</h2>
      <button type="button" className="btn btn-success" disabled={!data || exporting} onClick={() => void download()}>{exporting ? 'Generando Excel…' : 'Exportar proyección Excel'}</button>
    </div>
    {campaigns?.error && <p className="alert alert-danger" role="alert">{campaigns.error}</p>}
    {form && <form className="card card-body border-0 shadow-sm mb-3" onSubmit={apply}>
      <div className="row g-2 align-items-end">
        <label className="col-12 col-md-4 form-label mb-0">Campaña a proyectar
          <select className="form-select mt-1" value={form.campaign_id} onChange={(event) => setDraft(defaults(options.find((item) => String(item.id) === event.target.value)))}>
            {options.map((item) => <option key={item.id} value={item.id}>{item.name}{item.year ? ' · ' + item.year : ''}</option>)}
          </select></label>
        <label className="col-6 col-md-2 form-label mb-0">Margen de seguridad (%)
          <input type="number" min={0} max={50} step={0.5} className="form-control mt-1" value={form.margin_pct} onChange={(event) => setDraft({ ...form, margin_pct: event.target.value })} /></label>
        <label className="col-6 col-md-3 form-label mb-0">Crecimiento esperado (%)
          <input type="number" min={-90} max={300} step={0.5} className="form-control mt-1" placeholder="Promedio histórico" value={form.growth_pct} onChange={(event) => setDraft({ ...form, growth_pct: event.target.value })} /></label>
        <div className="col-auto"><button className="btn btn-outline-success">Calcular proyección</button></div>
        <fieldset className="col-12 mt-2">
          <legend className="form-label fs-6 mb-1">Campañas históricas</legend>
          {options.filter((item) => item.id !== target?.id).map((item) => <div className="form-check form-check-inline" key={item.id}>
            <input className="form-check-input" type="checkbox" id={'history-' + item.id} checked={form.history_ids.includes(String(item.id))}
              onChange={(event) => setDraft({ ...form, history_ids: event.target.checked ? [...form.history_ids, String(item.id)] : form.history_ids.filter((id) => id !== String(item.id)) })} />
            <label className="form-check-label" htmlFor={'history-' + item.id}>{item.name}{item.year ? ' · ' + item.year : ''}</label>
          </div>)}
          {options.length <= 1 && <p className="small text-secondary mb-0">No hay otras campañas registradas para usar como histórico.</p>}
        </fieldset>
      </div>
    </form>}
    {exportError && <p className="alert alert-danger" role="alert">{exportError}</p>}
    {current?.error && <p className="alert alert-danger" role="alert">{current.error}</p>}
    {params && !current && <p className="text-secondary" role="status">Calculando proyección…</p>}
    {!campaigns && <p className="text-secondary" role="status">Cargando campañas…</p>}
    {data && (data.assumptions.history_campaigns === 0
      ? <p className="alert alert-info">Selecciona al menos una campaña histórica para proyectar la compra.</p>
      : <>
        <p className="small text-secondary">
          Proyección para {data.campaign.name}. Base: {fmt.format(data.assumptions.baseline_registered)} beneficiarios en la última campaña histórica,
          crecimiento {pct(data.assumptions.growth_pct)} ({data.assumptions.growth_source === 'manual' ? 'indicado manualmente' : 'promedio histórico'}) y margen de seguridad {pct(data.assumptions.margin_pct)}.
          La campaña proyectada ya tiene {fmt.format(data.current_registered)} inscripciones vigentes.
        </p>
        <dl className="row g-2">
          {([['Juguetes a licitar', fmt.format(data.totals.purchase)], ['Entregas proyectadas', fmt.format(data.totals.projected_deliveries)],
            ['Demanda proyectada', fmt.format(data.totals.projected_demand)], ['Tasa real de entrega histórica', pct(data.totals.delivery_rate)]] as const)
            .map(([label, value]) => <div className="col-6 col-lg-3" key={label}><div className="card border-0 shadow-sm h-100 metric-card"><div className="card-body">
              <dt className="small text-secondary">{label}</dt><dd className="h4 mb-0">{value}</dd></div></div></div>)}
        </dl>
        <div className="row g-3 mb-3">
          <Bars title="Campañas históricas: beneficiarios y entregas" rows={data.history.map((item) => ({
            label: item.name + ' · ' + item.year + ' (' + pct(item.delivery_rate) + ')',
            values: [['Beneficiarios', item.registered, 'bg-secondary'], ['Entregas', item.delivered, 'bg-success']],
          }))} />
          <Bars title="Juguetes a licitar por territorio" rows={data.territory.map((row) => ({
            label: (row.territory ?? 'Sin territorio') + ' (' + pct(row.delivery_rate) + ' entregado)', values: [['Juguetes', row.purchase, 'bg-success']],
          }))} />
          <Bars title="Juguetes a licitar por edad" rows={data.age.map((row) => ({ label: ageLabels[row.age_group ?? 'unknown'], values: [['Juguetes', row.purchase, 'bg-success']] }))} />
          <Bars title="Juguetes a licitar por sexo" rows={data.sex.map((row) => ({ label: sexLabels[row.sex ?? 'unknown'], values: [['Juguetes', row.purchase, 'bg-success']] }))} />
        </div>
        <section className="card card-body border-0 shadow-sm mb-3">
          <h3 className="h6">Juguetes a licitar por edad y sexo</h3>
          <div className="table-responsive" role="region" tabIndex={0} aria-label="Juguetes a licitar por edad y sexo">
            <table className="table align-middle mb-0">
              <thead><tr><th scope="col">Rango</th>{Object.values(sexLabels).map((name) => <th scope="col" key={name}>{name}</th>)}<th scope="col">Total</th></tr></thead>
              <tbody>{data.age.map((age) => <tr key={age.age_group}><th scope="row">{ageLabels[age.age_group ?? 'unknown']}</th>
                {Object.keys(sexLabels).map((sex) => <td key={sex}>{fmt.format(data.matrix.find((row) => row.age_group === age.age_group && row.sex === sex)?.purchase ?? 0)}</td>)}
                <td className="fw-semibold">{fmt.format(age.purchase)}</td></tr>)}</tbody>
            </table>
          </div>
          <p className="small text-secondary mt-2 mb-0">Cada cifra se redondea hacia arriba por separado, por eso la suma de las celdas puede superar levemente al total.</p>
        </section>
        <GroupTable title="Detalle por territorio" rows={data.territory} label={(row) => row.territory ?? 'Sin territorio'} />
        <GroupTable title="Detalle por edad" rows={data.age} label={(row) => ageLabels[row.age_group ?? 'unknown']} />
        <GroupTable title="Detalle por sexo" rows={data.sex} label={(row) => sexLabels[row.sex ?? 'unknown']} />
      </>)}
  </section>
}
