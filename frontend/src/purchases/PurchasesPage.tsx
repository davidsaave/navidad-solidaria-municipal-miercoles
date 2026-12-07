import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import { Feedback, OptionSelect, Pagination, ResultsState } from '../inventory/InventoryControls'
import { useInventoryOptions, useInventoryPage } from '../inventory/inventoryApi'
import { api, responseMessage } from '../lib/api'
import { clp, purchaseStatuses, type Purchase, type PurchaseStatus, type Totals } from './purchaseTypes'

export function PurchasesPage() {
  const [filters, setFilters] = useState({ search: '', campaign_id: '', supplier_id: '', status: '', page: 1 })
  const campaigns = useInventoryOptions('/api/campaigns')
  const suppliers = useInventoryOptions('/api/suppliers', 'legal_name')
  const result = useInventoryPage<Purchase>('/api/purchases', filters, 0)
  return <section>
    <div className="d-flex flex-wrap gap-3 align-items-center justify-content-between mb-4">
      <h1 className="h3 mb-0">Compras</h1><Link className="btn btn-success" to="/purchases/new">Nueva compra</Link>
    </div>
    <Feedback error={campaigns?.error || suppliers?.error} />
    <div className="card border-0 shadow-sm"><div className="card-body">
      <div className="row g-3 mb-3">
        <div className="col-12 col-md-6"><label htmlFor="purchase-search" className="form-label">Buscar por referencia o proveedor</label>
          <input id="purchase-search" className="form-control" maxLength={180} value={filters.search} onChange={(event) => setFilters({ ...filters, search: event.target.value, page: 1 })} /></div>
        <div className="col-12 col-md-6"><OptionSelect id="purchase-campaign-filter" label="Campaña" value={filters.campaign_id} options={campaigns?.options} change={(value) => setFilters({ ...filters, campaign_id: value, page: 1 })} /></div>
        <div className="col-12 col-md-6"><OptionSelect id="purchase-supplier-filter" label="Proveedor" value={filters.supplier_id} options={suppliers?.options} change={(value) => setFilters({ ...filters, supplier_id: value, page: 1 })} /></div>
        <div className="col-12 col-md-6"><label htmlFor="purchase-status-filter" className="form-label">Estado</label>
          <select id="purchase-status-filter" className="form-select" value={filters.status} onChange={(event) => setFilters({ ...filters, status: event.target.value, page: 1 })}>
            <option value="">Todos</option>{Object.entries(purchaseStatuses).map(([status, label]) => <option key={status} value={status}>{label}</option>)}
          </select></div>
      </div>
      <ResultsState result={result} />
      {result?.page?.data.length ? <div className="table-responsive"><table className="table align-middle">
        <thead><tr><th>Compra</th><th>Campaña</th><th>Proveedor</th><th>Estado</th><th>Total CLP</th></tr></thead>
        <tbody>{result.page.data.map((item) => <tr key={item.id}>
          <td><Link to={'/purchases/' + item.id}>{item.document_reference || 'Compra ' + item.id}</Link></td>
          <td>{item.campaign.name} · {item.campaign.year}</td><td>{item.supplier.legal_name}</td>
          <td>{purchaseStatuses[item.status]}</td><td>{clp(item.total_clp)}</td>
        </tr>)}</tbody>
      </table></div> : null}
      <Pagination page={result?.page} change={(page) => setFilters({ ...filters, page })} />
    </div></div>
  </section>
}

type CostGroup = Totals & { status: PurchaseStatus; received_total_clp: string }
export function PurchaseCostsPage() {
  const campaigns = useInventoryOptions('/api/campaigns')
  const [campaign, setCampaign] = useState('')
  const [result, setResult] = useState<{ campaign: string; groups?: CostGroup[]; error?: string }>()
  const current = result?.campaign === campaign ? result : undefined
  useEffect(() => {
    if (!campaign) return
    const controller = new AbortController()
    api.get<{ data: { groups: CostGroup[] } }>('/api/campaigns/' + campaign + '/purchase-costs', { signal: controller.signal })
      .then(({ data }) => { if (!controller.signal.aborted) setResult({ campaign, groups: data.data.groups }) })
      .catch((error: unknown) => { if (!controller.signal.aborted) setResult({ campaign, error: responseMessage(error) }) })
    return () => controller.abort()
  }, [campaign])

  return <section>
    <h1 className="h3 mb-4">Costos por campaña</h1>
    <div className="card border-0 shadow-sm"><div className="card-body">
      <div className="mb-3"><OptionSelect id="cost-campaign" label="Campaña" value={campaign} options={campaigns?.options} change={setCampaign} /></div>
      <Feedback error={campaigns?.error || current?.error} />
      {!campaign && <p>Selecciona una campaña para consultar sus costos.</p>}
      {campaign && !current && <p role="status">Cargando costos…</p>}
      {current?.groups?.length === 0 && <p>No hay compras vigentes para esta campaña.</p>}
      {current?.groups?.length ? <div className="table-responsive"><table className="table align-middle">
        <thead><tr><th>Estado</th><th>Subtotal</th><th>IVA 19 %</th><th>Total</th><th>Total recibido</th></tr></thead>
        <tbody>{current.groups.map((row) => <tr key={row.status}><td>{purchaseStatuses[row.status]}</td>
          <td>{clp(row.subtotal_clp)}</td><td>{clp(row.vat_clp)}</td><td>{clp(row.total_clp)}</td><td>{clp(row.received_total_clp)}</td></tr>)}</tbody>
      </table></div> : null}
    </div></div>
  </section>
}
