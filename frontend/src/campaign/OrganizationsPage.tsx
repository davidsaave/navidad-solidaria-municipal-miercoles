import { useEffect, useState, type FormEvent } from 'react'
import { api, responseMessage } from '../lib/api'
import { useInventoryOptions } from '../inventory/inventoryApi'

const types = { junta_vecinos: 'Junta de Vecinos', jardin_infantil: 'Jardín Infantil', otra: 'Otra organización participante' }
type Organization = { id: number; name: string; type: keyof typeof types; sector_id: number; sector: { name: string }; is_active: boolean; registrations_count: number }
type Page = { data: Organization[]; current_page: number; last_page: number }

export function OrganizationsPage() {
  const territories = useInventoryOptions('/api/sectors')
  const [filter, setFilter] = useState('')
  const [page, setPage] = useState(1)
  const [result, setResult] = useState<Page>()
  const [editing, setEditing] = useState<Organization>()
  const [name, setName] = useState('')
  const [type, setType] = useState<keyof typeof types>('junta_vecinos')
  const [sector, setSector] = useState('')
  const [active, setActive] = useState(true)
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')
  const [notice, setNotice] = useState('')
  const [revision, setRevision] = useState(0)

  useEffect(() => {
    const controller = new AbortController()
    api.get<Page>('/api/organizations', { params: { page, sector_id: filter || undefined }, signal: controller.signal })
      .then(({ data }) => { if (!controller.signal.aborted) setResult(data) })
      .catch((reason) => { if (!controller.signal.aborted) setError(responseMessage(reason)) })
    return () => controller.abort()
  }, [filter, page, revision])

  function edit(item?: Organization) {
    setEditing(item)
    setName(item?.name ?? '')
    setType(item?.type ?? 'junta_vecinos')
    setSector(item ? String(item.sector_id) : filter)
    setActive(item?.is_active ?? true)
  }

  async function save(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    if (busy) return
    setBusy(true)
    setError('')
    setNotice('')
    const data = { name, type, sector_id: Number(sector), is_active: active }
    try {
      if (editing) await api.patch('/api/organizations/' + editing.id, data)
      else await api.post('/api/organizations', data)
      setNotice(editing ? 'Organización actualizada.' : 'Organización creada.')
      edit()
      setRevision((value) => value + 1)
    } catch (reason) {
      setError(responseMessage(reason))
    } finally {
      setBusy(false)
    }
  }

  return <section>
    <h1 className="h3 mb-4">Organizaciones participantes</h1>
    {error && <p className="alert alert-danger" role="alert">{error}</p>}
    {notice && <p className="alert alert-success" role="status">{notice}</p>}
    {territories?.error && <p className="alert alert-danger" role="alert">{territories.error}</p>}
    <div className="row g-4">
      <div className="col-12 col-lg-7">
        <label className="form-label w-100">Filtrar por territorio
          <select className="form-select mt-1" value={filter} onChange={(event) => { setFilter(event.target.value); setPage(1); setResult(undefined) }}>
            <option value="">Todos los territorios</option>
            {territories?.options.map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}
          </select>
        </label>
        <div className="table-responsive">
          <table className="table align-middle">
            <thead><tr><th>Organización</th><th>Territorio</th><th>Estado</th><th>Inscripciones</th><th>Acción</th></tr></thead>
            <tbody>{result?.data.map((item) => <tr key={item.id}>
              <td>{item.name}<div className="small text-secondary">{types[item.type]}</div></td><td>{item.sector.name}</td>
              <td>{item.is_active ? 'Activa' : 'Inactiva'}</td><td>{item.registrations_count}</td>
              <td><button type="button" className="btn btn-outline-success" onClick={() => edit(item)}>Editar</button></td>
            </tr>)}</tbody>
          </table>
        </div>
        {!result && !error && <p role="status">Cargando organizaciones…</p>}
        {result?.data.length === 0 && <p>No hay organizaciones para este filtro.</p>}
        {result && result.last_page > 1 && <nav aria-label="Páginas de organizaciones" className="d-flex gap-2">
          <button className="btn btn-outline-secondary" disabled={page <= 1} onClick={() => setPage(page - 1)}>Anterior</button>
          <button className="btn btn-outline-secondary" disabled={page >= result.last_page} onClick={() => setPage(page + 1)}>Siguiente</button>
        </nav>}
      </div>
      <div className="col-12 col-lg-5">
        <form className="card card-body border-0 shadow-sm" onSubmit={(event) => void save(event)}>
          <h2 className="h5">{editing ? 'Editar organización' : 'Nueva organización'}</h2>
          <label className="form-label">Nombre<input className="form-control mt-1" required maxLength={160} value={name} onChange={(event) => setName(event.target.value)} /></label>
          <label className="form-label">Tipo<select className="form-select mt-1" value={type} onChange={(event) => setType(event.target.value as keyof typeof types)}>
            {Object.entries(types).map(([id, label]) => <option value={id} key={id}>{label}</option>)}
          </select></label>
          <label className="form-label">Territorio<select className="form-select mt-1" required value={sector} onChange={(event) => setSector(event.target.value)}>
            <option value="">Selecciona un territorio</option>
            {territories?.options.map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}
          </select></label>
          <label className="form-check mb-3"><input type="checkbox" className="form-check-input" checked={active} onChange={(event) => setActive(event.target.checked)} /> Activa</label>
          <div className="d-flex gap-2">
            <button className="btn btn-success" disabled={busy} type="submit">{busy ? 'Guardando…' : 'Guardar organización'}</button>
            {editing && <button className="btn btn-outline-secondary" type="button" onClick={() => edit()}>Cancelar</button>}
          </div>
        </form>
      </div>
    </div>
  </section>
}
