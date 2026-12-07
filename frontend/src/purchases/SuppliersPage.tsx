import { useRef, useState, type FormEvent } from 'react'
import { api, responseMessage } from '../lib/api'
import { Feedback, Pagination, ResultsState } from '../inventory/InventoryControls'
import { useInventoryPage } from '../inventory/inventoryApi'

type Supplier = { id: number; legal_name: string; is_active: boolean; purchases_count: number }
type SupplierDetail = Supplier & { contact_email: string | null; contact_phone: string | null; has_rut: boolean }

export function SuppliersPage() {
  const [filters, setFilters] = useState({ search: '', is_active: '', page: 1 })
  const [revision, setRevision] = useState(0)
  const [selected, setSelected] = useState<SupplierDetail>()
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')
  const [notice, setNotice] = useState('')
  const pending = useRef(false)
  const result = useInventoryPage<Supplier>('/api/suppliers', filters, revision)

  async function execute(operation: () => Promise<void>) {
    if (pending.current) return
    pending.current = true
    setBusy(true)
    setError('')
    setNotice('')
    try { await operation() }
    catch (failure) { setError(responseMessage(failure)) }
    finally { pending.current = false; setBusy(false) }
  }

  function edit(id: number) {
    void execute(async () => {
      const { data } = await api.get<{ data: SupplierDetail }>('/api/suppliers/' + id)
      setSelected(data.data)
    })
  }

  function save(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    const form = new FormData(event.currentTarget)
    const rut = String(form.get('rut') ?? '').trim()
    const payload = {
      legal_name: form.get('legal_name'), is_active: form.get('is_active') === '1',
      contact_email: form.get('contact_email') || null, contact_phone: form.get('contact_phone') || null,
      ...(rut ? { rut } : form.has('clear_rut') ? { rut: null } : {}),
    }
    void execute(async () => {
      const { data } = selected
        ? await api.patch<{ data: SupplierDetail }>('/api/suppliers/' + selected.id, payload)
        : await api.post<{ data: SupplierDetail }>('/api/suppliers', payload)
      setSelected(data.data)
      setRevision((value) => value + 1)
      setNotice('Proveedor guardado.')
    })
  }

  function remove() {
    if (!selected || !window.confirm('¿Eliminar a «' + selected.legal_name + '»? Esta acción es permanente.')) return
    void execute(async () => {
      await api.delete('/api/suppliers/' + selected.id)
      setSelected(undefined)
      setFilters((value) => ({ ...value, page: 1 }))
      setRevision((value) => value + 1)
      setNotice('Proveedor eliminado.')
    })
  }

  return <section>
    <h1 className="h3 mb-4">Proveedores</h1>
    <Feedback error={error} notice={notice} />
    {busy && <p role="status">Procesando…</p>}
    <div className="row g-4">
      <div className="col-12 col-xl-7"><div className="card border-0 shadow-sm"><div className="card-body">
        <div className="row g-3 mb-3">
          <div className="col-12 col-md-7"><label htmlFor="supplier-search" className="form-label">Buscar por razón social</label>
            <input id="supplier-search" className="form-control" maxLength={180} value={filters.search} onChange={(event) => setFilters({ ...filters, search: event.target.value, page: 1 })} /></div>
          <div className="col-12 col-md-5"><label htmlFor="supplier-active" className="form-label">Estado</label>
            <select id="supplier-active" className="form-select" value={filters.is_active} onChange={(event) => setFilters({ ...filters, is_active: event.target.value, page: 1 })}>
              <option value="">Todos</option><option value="1">Activo</option><option value="0">Inactivo</option>
            </select></div>
        </div>
        <ResultsState result={result} />
        {result?.page?.data.length ? <div className="table-responsive"><table className="table align-middle">
          <thead><tr><th>Razón social</th><th>Estado</th><th>Compras</th><th><span className="visually-hidden">Acciones</span></th></tr></thead>
          <tbody>{result.page.data.map((supplier) => <tr key={supplier.id}>
            <td>{supplier.legal_name}</td><td>{supplier.is_active ? 'Activo' : 'Inactivo'}</td><td>{supplier.purchases_count}</td>
            <td><button type="button" className="btn btn-sm btn-outline-success" disabled={busy} onClick={() => edit(supplier.id)}>Ver y editar</button></td>
          </tr>)}</tbody>
        </table></div> : null}
        <Pagination page={result?.page} change={(page) => setFilters({ ...filters, page })} />
      </div></div></div>
      <div className="col-12 col-xl-5"><form className="card border-0 shadow-sm" key={(selected?.id ?? 'new') + '-' + revision} onSubmit={save}>
        <div className="card-body">
          <h2 className="h5">{selected ? 'Editar proveedor' : 'Crear proveedor'}</h2>
          <fieldset disabled={busy}>
            <div className="mb-3"><label htmlFor="legal-name" className="form-label">Nombre o razón social</label><input id="legal-name" name="legal_name" className="form-control" required maxLength={180} defaultValue={selected?.legal_name} /></div>
            <div className="mb-3"><label htmlFor="supplier-rut" className="form-label">{selected?.has_rut ? 'Reemplazar RUT' : 'RUT opcional'}</label><input id="supplier-rut" name="rut" className="form-control" maxLength={20} autoComplete="off" />
              {selected?.has_rut && <label className="form-check mt-2"><input name="clear_rut" type="checkbox" className="form-check-input" /> Quitar el RUT guardado si no se ingresa uno nuevo</label>}
            </div>
            <div className="mb-3"><label htmlFor="supplier-email" className="form-label">Correo de contacto</label><input id="supplier-email" name="contact_email" type="email" className="form-control" maxLength={254} defaultValue={selected?.contact_email ?? ''} /></div>
            <div className="mb-3"><label htmlFor="supplier-phone" className="form-label">Teléfono de contacto</label><input id="supplier-phone" name="contact_phone" type="tel" className="form-control" maxLength={40} defaultValue={selected?.contact_phone ?? ''} /></div>
            <div className="mb-3"><label htmlFor="supplier-status" className="form-label">Estado</label><select id="supplier-status" name="is_active" className="form-select" defaultValue={selected?.is_active === false ? '0' : '1'}>
              <option value="1">Activo</option><option value="0">Inactivo</option>
            </select></div>
            <div className="d-flex gap-2 flex-wrap">
              <button className="btn btn-success" type="submit">Guardar</button>
              {selected && <><button type="button" className="btn btn-outline-secondary" onClick={() => { setSelected(undefined); setError(''); setNotice('') }}>Nuevo</button>
                <button type="button" className="btn btn-outline-danger" onClick={remove}>Eliminar proveedor</button></>}
            </div>
          </fieldset>
        </div>
      </form></div>
    </div>
  </section>
}
