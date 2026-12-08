import { useRef, useState, type FormEvent } from 'react'
import { isAxiosError } from 'axios'
import { useAuth } from '../auth/useAuth'
import { api, operationError } from '../lib/api'
import { Feedback, Pagination, ResultsState } from './InventoryControls'
import { useInventoryOptions, useInventoryPage } from './inventoryApi'

type Toy = { id: number; name: string; sku: string }
type Stock = Toy & { available: number; central: number; status: 'Disponible' | 'Sin stock' }
type Action = { kind: 'create' } | { kind: 'replenish' | 'distribute'; toy: Toy }

export function OperationalStockPage() {
  const { hasPermission } = useAuth()
  const admin = hasPermission('toys.catalog.manage')
  const [page, setPage] = useState(1)
  const [revision, setRevision] = useState(0)
  const [action, setAction] = useState<Action>()
  const [duplicate, setDuplicate] = useState<Toy>()
  const [error, setError] = useState('')
  const [notice, setNotice] = useState('')
  const [busy, setBusy] = useState(false)
  const submitting = useRef(false)
  const form = useRef<HTMLFormElement>(null)
  const result = useInventoryPage<Stock>('/api/toys', { page }, revision)
  const points = useInventoryOptions(action?.kind === 'distribute' ? '/api/delivery-points' : null)

  function open(next?: Action) {
    setAction(next)
    setError('')
    setNotice('')
    setDuplicate(undefined)
    form.current?.reset()
  }

  async function save(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    if (submitting.current || !action) return
    const fields = new FormData(event.currentTarget)
    const quantity = Number(fields.get('quantity'))
    submitting.current = true
    setBusy(true)
    setError('')
    setDuplicate(undefined)
    try {
      let description: string
      if (action.kind === 'create') {
        const response = await api.post<{ data: Toy; page: number }>('/api/toys', { name: fields.get('name'), sku: fields.get('sku'), quantity })
        setPage(response.data.page ?? 1)
        description = 'Juguete agregado correctamente al stock. ' + response.data.data.name
      } else if (action.kind === 'replenish') {
        await api.post('/api/toys/' + action.toy.id + '/replenishments', { quantity })
        description = 'Reposición registrada correctamente. ' + action.toy.name
      } else {
        await api.post('/api/toys/' + action.toy.id + '/distributions', { quantity, delivery_point_id: Number(fields.get('point')) })
        description = 'Distribución registrada.'
      }
      open()
      setNotice(action.kind === 'distribute' ? description : description + ' · ' + quantity + ' en bodega central.')
      setRevision((value) => value + 1)
    } catch (failure) {
      const prefix = action.kind === 'create' ? 'No se pudo agregar el juguete al stock.'
        : action.kind === 'replenish' ? 'No se pudo reponer el juguete.' : 'No se pudo distribuir el juguete.'
      setError(prefix + ' ' + operationError(failure, 'Inténtalo nuevamente.'))
      if (action.kind === 'create' && isAxiosError<{ data: Toy }>(failure) && failure.response?.status === 409) {
        setDuplicate(failure.response.data.data)
      }
    } finally {
      submitting.current = false
      setBusy(false)
    }
  }

  return <section>
    <div className="d-flex flex-wrap gap-3 align-items-center justify-content-between mb-3">
      <h1 className="h3 mb-0">Abastecimiento</h1>
      {admin && <button className="btn btn-success" disabled={busy} onClick={() => open({ kind: 'create' })}>Agregar juguete</button>}
    </div>
    <Feedback notice={notice} error={error} dismissNotice={() => setNotice('')} dismissError={() => setError('')} />
    {busy && <p role="status"><span className="spinner-border spinner-border-sm me-2" aria-hidden="true" />Procesando operación…</p>}
    {duplicate && <button className="btn btn-outline-success mb-3" onClick={() => open({ kind: 'replenish', toy: duplicate })}>Reponer {duplicate.name}</button>}
    {action && <form ref={form} onSubmit={save} className="card card-body mb-3">
      <h2 className="h5">{action.kind === 'create' ? 'Agregar juguete' : (action.kind === 'replenish' ? 'Reponer ' : 'Distribuir ') + action.toy.name}</h2>
      <fieldset disabled={busy} className="row g-3">
        {action.kind === 'create' && <>
          <label className="col-md-5">Nombre del juguete<input name="name" required maxLength={180} className="form-control" /></label>
          <label className="col-md-4">Código SKU<input name="sku" required maxLength={64} className="form-control" /></label>
        </>}
        {action.kind === 'distribute' && <label className="col-md-5">Punto de entrega
          <select name="point" required defaultValue="" className="form-select">
            <option value="">Selecciona un punto</option>
            {points?.options.filter((point) => point.is_active !== false).map((point) => <option key={point.id} value={point.id}>{point.name}</option>)}
          </select>
          {points?.error && <span className="text-danger">{points.error}</span>}
        </label>}
        <label className="col-md-3">Cantidad<input name="quantity" type="number" required min={1} max={2147483647} step={1} className="form-control" /></label>
        <div className="col-12 d-flex gap-2">
          <button type="submit" className="btn btn-success">{busy ? 'Guardando…' : 'Guardar'}</button>
          <button type="button" className="btn btn-outline-secondary" onClick={() => open()}>Cancelar</button>
        </div>
      </fieldset>
    </form>}
    <div className="card card-body">
      <ResultsState result={result} />
      {!!result?.page?.data.length && <div className="table-responsive"><table className="table align-middle">
        <thead><tr><th>Juguete</th><th>SKU</th><th>Cantidad disponible</th><th>Bodega central</th><th>Estado</th>{admin && <th>Acciones</th>}</tr></thead>
        <tbody>{result.page.data.map((toy) => <tr key={toy.id}>
          <th scope="row">{toy.name}</th><td>{toy.sku}</td><td>{toy.available}</td><td>{toy.central}</td><td>{toy.status}</td>
          {admin && <td><div className="d-flex flex-wrap gap-2">
            <button className="btn btn-sm btn-outline-success" disabled={busy} onClick={() => open({ kind: 'replenish', toy })}>Reponer</button>
            <button className="btn btn-sm btn-outline-secondary" disabled={busy || toy.central === 0} onClick={() => open({ kind: 'distribute', toy })}>Distribuir</button>
          </div></td>}
        </tr>)}</tbody>
      </table></div>}
      <Pagination page={result?.page} change={setPage} />
    </div>
  </section>
}
