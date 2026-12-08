import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import { Boxes, ClipboardCheck, ClipboardList, Gift, PackageCheck, Truck } from 'lucide-react'
import { api, responseMessage } from '../lib/api'
import { LoadState } from '../lib/LoadState'
import { useInventoryOptions } from '../inventory/inventoryApi'
import { useAuth } from '../auth/useAuth'
import { updatedAt, useAutoRefresh } from '../lib/useAutoRefresh'

type Summary = {
  campaign: { id: number; name: string; year: number; status: string }
  indicators: { enrolled: number; validated: number; available: number; assigned: number; delivered: number; pending: number }
}

const number = new Intl.NumberFormat('es-CL')
const cards = [
  ['enrolled', 'Beneficiarios inscritos', ClipboardList],
  ['validated', 'Inscripciones validadas', ClipboardCheck],
  ['available', 'Regalos disponibles', Boxes],
  ['assigned', 'Regalos asignados', Gift],
  ['delivered', 'Regalos entregados', PackageCheck],
  ['pending', 'Entregas pendientes', Truck],
] as const

export function HomeDashboard() {
  const { user, hasPermission } = useAuth()
  const campaigns = useInventoryOptions('/api/campaigns')
  const [campaign, setCampaign] = useState('')
  const [result, setResult] = useState<{ key: string; data?: Summary | null; error?: string; at?: Date }>()
  const [retry, setRetry] = useState(0)
  const key = campaign + '|' + retry
  // CR-08: los indicadores se recargan solos sin ocultar los valores actuales mientras llega la respuesta.
  const tick = useAutoRefresh()

  useEffect(() => {
    const controller = new AbortController()
    api.get<{ data: Summary | null }>('/api/dashboard/summary', { params: campaign ? { campaign_id: campaign } : {}, signal: controller.signal })
      .then(({ data }) => { if (!controller.signal.aborted) setResult({ key, data: data.data, at: new Date() }) })
      .catch((error: unknown) => { if (!controller.signal.aborted) setResult((previous) => previous?.key === key && previous.data ? previous : { key, error: responseMessage(error) }) })
    return () => controller.abort()
  }, [campaign, key, tick])

  const current = result?.key === key ? result : undefined
  const summary = current?.data

  return <section>
    <div className="dashboard-head d-flex flex-wrap justify-content-between gap-3 mb-3 align-items-end">
      <div>
        <p className="text-success fw-semibold mb-1">Resumen</p>
        <h1 className="h2 mb-0">Hola, {user?.name}</h1>
      </div>
      <label className="form-label mb-0" style={{ minWidth: 260 }}>Campaña
        <select className="form-select mt-1" value={campaign || String(summary?.campaign.id ?? '')} disabled={!campaigns}
          onChange={(event) => setCampaign(event.target.value)}>
          {!campaigns && <option value="">Cargando campañas…</option>}
          {campaigns?.options.map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}
        </select>
      </label>
    </div>
    <LoadState loading={!current} error={current?.error} empty={current?.data === null}
      emptyText="Todavía no hay campañas registradas. Crea una campaña para comenzar." retry={() => setRetry((value) => value + 1)}>
      {summary && <>
        <p className="text-secondary small">Indicadores de {summary.campaign.name}{summary.campaign.name.includes(String(summary.campaign.year)) ? '' : ' · ' + summary.campaign.year}. Los regalos disponibles corresponden al inventario actual sin reservas.</p>
        {current?.at && <p className="text-secondary small" role="status">{updatedAt(current.at)}</p>}
        <dl className="row g-3">
          {cards.map(([field, label, Icon]) => <div className="col-6 col-lg-4" key={field}>
            <div className="card metric-card border-0 shadow-sm h-100"><div className="card-body">
              <span className="metric-icon"><Icon size={17} aria-hidden="true" /></span>
              <dt className="small text-secondary">{label}</dt>
              <dd className="h3 mt-1 mb-0">{number.format(summary.indicators[field])}</dd>
            </div></div>
          </div>)}
        </dl>
      </>}
    </LoadState>
    <nav className="dashboard-shortcuts mt-4" aria-label="Accesos rápidos">
      {hasPermission('campaign_registrations.view') && <Link className="btn btn-outline-success" to="/registrations"><ClipboardList size={16} aria-hidden="true" />Inscripciones</Link>}
      {hasPermission('inventory.manage') && <Link className="btn btn-outline-success" to="/toys"><Boxes size={16} aria-hidden="true" />Abastecimiento</Link>}
      {hasPermission('inventory.manage') && <Link className="btn btn-outline-success" to="/toy-assignments"><Gift size={16} aria-hidden="true" />Asignaciones</Link>}
      {hasPermission('deliveries.register') && <Link className="btn btn-outline-success" to="/deliveries"><Truck size={16} aria-hidden="true" />Entregas</Link>}
      {hasPermission('reports.view') && <Link className="btn btn-outline-success" to="/reports"><PackageCheck size={16} aria-hidden="true" />Reportes</Link>}
    </nav>
  </section>
}
