import { useRef, useState, type FormEvent } from 'react'
import { Link } from 'react-router-dom'
import { api, responseMessage } from '../lib/api'
import { Feedback, OptionSelect, Pagination, ResultsState } from './InventoryControls'
import { useInventoryOptions, useInventoryPage, type Option } from './inventoryApi'

type View = 'balances' | 'movements' | 'alerts'
type Balance = {
  id: number; toy: Option; delivery_point: Option; on_hand_quantity: number; reserved_quantity: number
  available_quantity: number; minimum_quantity: number; stock_status: 'ok' | 'low' | 'out'
}
type Movement = {
  id: number; inventory_balance: { toy: Option; delivery_point: Option }
  movement_type: string; on_hand_delta: number; reserved_delta: number; on_hand_after: number; reserved_after: number
  occurred_at: string; actor: { name: string }; reason: string | null
}

const movementLabels: Record<string, string> = {
  ajuste: 'Ajuste manual', recepcion: 'Recepción', reserva: 'Reserva',
  liberacion_reserva: 'Liberación de reserva', entrega: 'Entrega', reversion_entrega: 'Reversión de entrega',
}
const stockLabels = { out: 'Agotado', low: 'Bajo', ok: 'Disponible' }

export function InventoryPage({ view }: { view: View }) {
  const [filters, setFilters] = useState({ toy_id: '', delivery_point_id: '', status: '', movement_type: '', page: 1 })
  const [selection, setSelection] = useState({ toy_id: '', delivery_point_id: '' })
  const [operation, setOperation] = useState('entry')
  const [minimum, setMinimum] = useState('')
  const [revision, setRevision] = useState(0)
  const [busy, setBusy] = useState(false)
  const pending = useRef(false)
  const [error, setError] = useState('')
  const [notice, setNotice] = useState('')
  const listing = useInventoryPage<Balance | Movement>('/api/inventory/' + view, filters, revision)
  const toys = useInventoryOptions('/api/toys')
  const points = useInventoryOptions('/api/delivery-points')
  const history = view === 'movements'
  const alerts = view === 'alerts'

  async function save(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    if (pending.current) return
    const element = event.currentTarget
    const form = new FormData(element)
    const pair = { toy_id: Number(selection.toy_id), delivery_point_id: Number(selection.delivery_point_id) }
    pending.current = true
    setBusy(true)
    setError('')
    setNotice('')
    try {
      if (history) {
        await api.post('/api/inventory/movements', { ...pair, operation, quantity: Number(form.get('quantity')), reason: form.get('reason') })
        element.reset()
      } else {
        await api.put('/api/inventory/minimum', { ...pair, minimum_quantity: Number(minimum) })
      }
      setNotice(history ? 'Movimiento registrado.' : 'Stock mínimo guardado.')
      setFilters((value) => ({ ...value, page: 1 }))
      setRevision((value) => value + 1)
    } catch (requestError) {
      setError(responseMessage(requestError))
    } finally {
      pending.current = false
      setBusy(false)
    }
  }

  return <section>
    <h1 className="h3">{history ? 'Movimientos de inventario' : alerts ? 'Alertas de inventario' : 'Inventario por punto de entrega'}</h1>
    <nav className="d-flex flex-wrap gap-2 mb-4" aria-label="Inventario">
      <Link className="btn btn-outline-success btn-sm" to="/inventory">Existencias</Link>
      <Link className="btn btn-outline-success btn-sm" to="/inventory/movements">Movimientos e historial</Link>
      <Link className="btn btn-outline-success btn-sm" to="/inventory/alerts">Alertas</Link>
    </nav>
    <Feedback error={error || toys?.error || points?.error} notice={notice} />
    {!alerts && <form className="card border-0 shadow-sm mb-4" onSubmit={save}><div className="card-body">
      <h2 className="h5 mb-3">{history ? 'Registrar movimiento' : 'Configurar stock mínimo'}</h2>
      <fieldset className="row g-3" disabled={busy}>
        <div className="col-12 col-md-6"><OptionSelect required id="movement-toy" label="Juguete" value={selection.toy_id} options={toys?.options}
          change={(value) => setSelection({ ...selection, toy_id: value })} /></div>
        <div className="col-12 col-md-6"><OptionSelect required id="movement-point" label="Punto de entrega" value={selection.delivery_point_id} options={points?.options}
          change={(value) => setSelection({ ...selection, delivery_point_id: value })} /></div>
        {history ? <>
          <div className="col-12 col-md-6">
            <label className="form-label" htmlFor="movement-operation">Operación</label>
            <select className="form-select" id="movement-operation" value={operation} onChange={(event) => setOperation(event.target.value)}>
              <option value="entry">Entrada</option><option value="exit">Salida</option><option value="adjustment">Ajuste con signo</option>
            </select>
          </div>
          <div className="col-12 col-md-6">
            <label className="form-label" htmlFor="movement-quantity">Cantidad {operation === 'adjustment' ? '(positiva o negativa)' : ''}</label>
            <input className="form-control" id="movement-quantity" name="quantity" required type="number" min={operation === 'adjustment' ? -2147483647 : 1} max={2147483647} />
          </div>
          <div className="col-12"><label className="form-label" htmlFor="movement-reason">Motivo</label><textarea className="form-control" id="movement-reason" name="reason" required maxLength={1000} /></div>
        </> : <div className="col-12 col-md-6">
          <label className="form-label" htmlFor="minimum-stock">Unidades mínimas disponibles</label>
          <input className="form-control" id="minimum-stock" required type="number" min={0} max={2147483647} value={minimum} onChange={(event) => setMinimum(event.target.value)} />
        </div>}
        <div className="col-12"><button type="submit" className="btn btn-success" disabled={!selection.toy_id || !selection.delivery_point_id}>{busy ? 'Guardando…' : history ? 'Registrar movimiento' : 'Guardar mínimo'}</button></div>
      </fieldset>
    </div></form>}
    <div className="card border-0 shadow-sm"><div className="card-body">
      <h2 className="h5 mb-3">{history ? 'Historial' : alerts ? 'Stock bajo o agotado' : 'Existencias'}</h2>
      <div className="row g-3 mb-3">
        <div className="col-12 col-md"><OptionSelect id="inventory-toy" label="Juguete" value={filters.toy_id} options={toys?.options} change={(value) => setFilters({ ...filters, toy_id: value, page: 1 })} /></div>
        <div className="col-12 col-md"><OptionSelect id="inventory-point" label="Punto de entrega" value={filters.delivery_point_id} options={points?.options} change={(value) => setFilters({ ...filters, delivery_point_id: value, page: 1 })} /></div>
        {history && <div className="col-12 col-md"><label className="form-label" htmlFor="movement-type">Tipo de historial</label>
          <select className="form-select" id="movement-type" value={filters.movement_type} onChange={(event) => setFilters({ ...filters, movement_type: event.target.value, page: 1 })}>
            <option value="">Todos</option>{Object.entries(movementLabels).map(([value, label]) => <option key={value} value={value}>{label}</option>)}
          </select></div>}
        {alerts && <div className="col-12 col-md"><label className="form-label" htmlFor="alert-status">Nivel</label>
          <select className="form-select" id="alert-status" value={filters.status} onChange={(event) => setFilters({ ...filters, status: event.target.value, page: 1 })}>
            <option value="">Todos</option><option value="out">Agotado</option><option value="low">Bajo</option>
          </select></div>}
      </div>
      <ResultsState result={listing} />
      {listing?.page?.data.length ? <div className="table-responsive"><table className="table align-middle">
        <thead><tr><th>Juguete</th><th>Punto</th>{history
          ? <><th>Tipo</th><th>Variación física</th><th>Variación reservada</th><th>Físico resultante</th><th>Reservado resultante</th><th>Usuario</th><th>Fecha</th><th>Motivo</th></>
          : <><th>Físico</th><th>Reservado</th><th>Disponible</th><th>Mínimo</th><th>Estado</th></>}</tr></thead>
        <tbody>{listing.page.data.map((item) => 'inventory_balance' in item
          ? <tr key={item.id}>
            <td>{item.inventory_balance.toy.name}</td><td>{item.inventory_balance.delivery_point.name}</td><td>{movementLabels[item.movement_type]}</td>
            <td>{item.on_hand_delta}</td><td>{item.reserved_delta}</td><td>{item.on_hand_after}</td><td>{item.reserved_after}</td>
            <td>{item.actor.name}</td><td>{new Date(item.occurred_at).toLocaleString('es')}</td><td>{item.reason ?? '—'}</td>
          </tr>
          : <tr key={item.id}>
            <td>{item.toy.name}</td><td>{item.delivery_point.name}</td><td>{item.on_hand_quantity}</td><td>{item.reserved_quantity}</td>
            <td>{item.available_quantity}</td><td>{item.minimum_quantity}</td>
            <td><span className={'badge ' + (item.stock_status === 'out' ? 'text-bg-danger' : item.stock_status === 'low' ? 'text-bg-warning' : 'text-bg-success')}>{stockLabels[item.stock_status]}</span></td>
          </tr>)}</tbody>
      </table></div> : null}
      <Pagination page={listing?.page} change={(page) => setFilters({ ...filters, page })} />
    </div></div>
  </section>
}
