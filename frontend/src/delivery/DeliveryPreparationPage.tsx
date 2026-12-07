import { useState, type FormEvent } from 'react'
import { api } from '../lib/api'
import { Feedback, Pagination, ResultsState } from '../inventory/InventoryControls'
import { useInventoryPage } from '../inventory/inventoryApi'
import { authorizationMethod, localDate, useDeliveryAction, type Assignment, type Authorization, type Person, type Registration } from './deliveryUi'

export function DeliveryPreparationPage({ authorizations = false }: { authorizations?: boolean }) {
  const [filters, setFilters] = useState({ search: '', page: 1 })
  const [registration, select] = useState<Registration>()
  const result = useInventoryPage<Registration>('/api/campaign-registrations', filters, 0)
  return <section>
    <h1 className="h3 mb-4">{authorizations ? 'Autorizaciones de terceros' : 'Asignación de juguetes'}</h1>
    <div className="card border-0 shadow-sm mb-4"><div className="card-body">
      <label className="form-label" htmlFor="preparation-search">Buscar inscripción por código o nombre</label>
      <input className="form-control mb-3" id="preparation-search" maxLength={200} value={filters.search}
        onChange={(event) => setFilters({ search: event.target.value, page: 1 })} />
      <ResultsState result={result} />
      {result?.page?.data.length ? <div className="table-responsive"><table className="table align-middle">
        <thead><tr><th>Código</th><th>Niño</th><th>Edad</th><th>Punto</th><th><span className="visually-hidden">Acción</span></th></tr></thead>
        <tbody>{result.page.data.map((entry) => <tr key={entry.id}>
          <td>{entry.code}</td><td>{entry.child.first_name} {entry.child.last_name}</td><td>{entry.child.age_at_campaign_reference}</td>
          <td>{entry.delivery_point.name}</td>
          <td><button className="btn btn-sm btn-outline-success" type="button" onClick={() => select(entry)}>Seleccionar</button></td>
        </tr>)}</tbody>
      </table></div> : null}
      <Pagination page={result?.page} change={(page) => setFilters({ ...filters, page })} />
    </div></div>
    {registration && (authorizations ? <AuthorizationPanel key={registration.id} registration={registration} />
      : <AssignmentPanel key={registration.id} registration={registration} />)}
  </section>
}

type BalanceOption = { id: number; toy: Person & { sku: string }; available_quantity: number }
function AssignmentPanel({ registration }: { registration: Registration }) {
  const root = '/api/campaign-registrations/' + registration.id
  const [options, setOptions] = useState({ search: '', page: 1 })
  const [historyPage, setHistoryPage] = useState(1)
  const [revision, setRevision] = useState(0)
  const [cancelId, setCancelId] = useState<number>()
  const toys = useInventoryPage<BalanceOption>(root + '/assignment-options', options, revision)
  const history = useInventoryPage<Assignment>(root + '/assignments', { page: historyPage }, revision)
  const action = useDeliveryAction()
  return <div className="card border-0 shadow-sm"><div className="card-body">
    <h2 className="h5">{registration.code} · {registration.delivery_point.name}</h2>
    <p>Juguetes compatibles con la edad de {registration.child.age_at_campaign_reference} años.</p>
    <Feedback error={action.error} notice={action.notice} />
    {action.busy && <p role="status">Procesando…</p>}
    <label htmlFor="assignment-toy-search" className="form-label">Buscar juguete por nombre o SKU</label>
    <input id="assignment-toy-search" className="form-control mb-3" maxLength={180} value={options.search} onChange={(event) => setOptions({ search: event.target.value, page: 1 })} />
    <ResultsState result={toys} />
    {toys?.page?.data.length ? <div className="table-responsive"><table className="table align-middle">
      <thead><tr><th>Juguete</th><th>Disponible</th><th><span className="visually-hidden">Acción</span></th></tr></thead>
      <tbody>{toys.page.data.map((entry) => <tr key={entry.id}>
        <td>{entry.toy.name} <span className="text-secondary small">{entry.toy.sku}</span></td><td>{entry.available_quantity}</td>
        <td><button className="btn btn-sm btn-success" disabled={action.busy} type="button" onClick={() => {
          if (!window.confirm('¿Reservar una unidad de «' + entry.toy.name + '» en ' + registration.delivery_point.name + '?')) return
          void action.execute(async () => {
            await api.post(root + '/assignments', { toy_id: entry.toy.id, delivery_point_id: registration.delivery_point.id })
            setRevision((value) => value + 1)
            setHistoryPage(1)
          }, 'Juguete asignado. Se reservó una unidad.')
        }}>Reservar unidad</button></td>
      </tr>)}</tbody>
    </table></div> : null}
    <Pagination page={toys?.page} change={(page) => setOptions({ ...options, page })} />
    <h3 className="h6 mt-4">Historial de asignaciones</h3>
    <ResultsState result={history} />
    {history?.page?.data.length ? <div className="table-responsive"><table className="table align-middle">
      <thead><tr><th>Juguete</th><th>Estado</th><th>Responsable</th><th>Reserva</th><th>Motivo</th><th><span className="visually-hidden">Acción</span></th></tr></thead>
      <tbody>{history.page.data.map((entry) => <tr key={entry.id}>
        <td>{entry.inventory_balance.toy.name} × {entry.quantity}</td><td>{entry.status}</td>
        <td>{entry.assigner.name}</td><td>{localDate(entry.reserved_at)}</td><td>{entry.cancellation_reason ?? '—'}</td>
        <td>{entry.status === 'reservado' && <button className="btn btn-sm btn-outline-danger" type="button" disabled={action.busy} onClick={() => setCancelId(entry.id)}>Liberar reserva</button>}</td>
      </tr>)}</tbody>
    </table></div> : null}
    <Pagination page={history?.page} change={setHistoryPage} />
    {cancelId && <form className="mt-3" onSubmit={(event) => {
      event.preventDefault()
      const reason = new FormData(event.currentTarget).get('reason')
      void action.execute(async () => {
        await api.post(root + '/assignments/' + cancelId + '/cancel', { reason })
        setCancelId(undefined)
        setRevision((value) => value + 1)
      }, 'Reserva liberada.')
    }}>
      <fieldset disabled={action.busy}><label className="form-label" htmlFor="release-reason">Motivo de la liberación</label>
        <input className="form-control mb-2" id="release-reason" name="reason" required maxLength={500} />
        <button className="btn btn-danger me-2" type="submit">Confirmar liberación</button>
        <button className="btn btn-outline-secondary" type="button" onClick={() => setCancelId(undefined)}>Volver</button>
      </fieldset>
    </form>}
  </div></div>
}

function AuthorizationPanel({ registration }: { registration: Registration }) {
  const path = '/api/campaign-registrations/' + registration.id + '/delivery-authorizations'
  const [revision, setRevision] = useState(0)
  const [page, setPage] = useState(1)
  const [method, setMethod] = useState<Authorization['method']>('codigo_unico')
  const [code, setCode] = useState<{ value: string; expires: string | null }>()
  const result = useInventoryPage<Authorization>(path, { page }, revision)
  const action = useDeliveryAction()
  function issue(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    const form = event.currentTarget
    const data = new FormData(form)
    setCode(undefined)
    void action.execute(async () => {
      const response = await api.post<{ data: { authorization: Authorization; code?: string } }>(path, {
        method, guardian_id: Number(data.get('guardian_id')), authorized_person_name: data.get('authorized_person_name'),
        authorized_person_rut: data.get('authorized_person_rut'), documentation_reference: data.get('documentation_reference') || null,
      })
      form.reset()
      if (response.data.data.code) setCode({ value: response.data.data.code, expires: response.data.data.authorization.expires_at })
      setPage(1)
      setRevision((value) => value + 1)
    }, 'Autorización registrada.')
  }
  return <div className="card border-0 shadow-sm"><div className="card-body">
    <h2 className="h5">Inscripción {registration.code}</h2>
    <Feedback error={action.error} notice={action.notice} />
    {action.busy && <p role="status">Procesando…</p>}
    {code && <div className="alert alert-warning" role="status">
      <p className="mb-2">Código de un solo uso <strong>{code.value}</strong>. {code.expires && <>Vence el {localDate(code.expires)}.</>} Compártelo por un canal privado autorizado.</p>
      <button type="button" className="btn btn-sm btn-outline-secondary" onClick={() => setCode(undefined)}>Ocultar código</button>
    </div>}
    <form onSubmit={issue}>
      <fieldset className="row g-3" disabled={action.busy}>
        <div className="col-12 col-md-6"><label className="form-label" htmlFor="authorization-method">Modalidad</label>
          <select className="form-select" id="authorization-method" value={method} onChange={(event) => setMethod(event.target.value === 'presencial' ? 'presencial' : 'codigo_unico')}>
            {Object.entries(authorizationMethod).map(([value, label]) => <option value={value} key={value}>{label}</option>)}
          </select></div>
        <div className="col-12 col-md-6"><label className="form-label" htmlFor="authorization-guardian">Apoderado que autoriza</label>
          <select className="form-select" id="authorization-guardian" name="guardian_id" required defaultValue="">
            <option value="">Selecciona un apoderado</option>
            {registration.child.guardians.map((guardian) => <option key={guardian.id} value={guardian.id}>{guardian.name}</option>)}
          </select></div>
        <div className="col-12 col-md-6"><label className="form-label" htmlFor="authorized-name">Nombre del tercero</label>
          <input className="form-control" id="authorized-name" name="authorized_person_name" required maxLength={200} /></div>
        <div className="col-12 col-md-6"><label className="form-label" htmlFor="authorized-rut">RUT del tercero</label>
          <input className="form-control" id="authorized-rut" name="authorized_person_rut" required maxLength={20} autoComplete="off" /></div>
        {method === 'presencial' && <div className="col-12"><label className="form-label" htmlFor="authorization-document">Referencia del respaldo verificado</label>
          <input className="form-control" id="authorization-document" name="documentation_reference" required maxLength={500} /></div>}
        <div className="col-12"><button type="submit" className="btn btn-success">Registrar autorización</button></div>
      </fieldset>
    </form>
    <h3 className="h6 mt-4">Historial de autorizaciones</h3>
    <ResultsState result={result} />
    {result?.page?.data.length ? <div className="table-responsive"><table className="table align-middle">
      <thead><tr><th>Tercero</th><th>Modalidad</th><th>Estado</th><th>Respaldo</th><th><span className="visually-hidden">Acción</span></th></tr></thead>
      <tbody>{result.page.data.map((entry) => {
        return <tr key={entry.id}><td>{entry.authorized_person_name}</td><td>{authorizationMethod[entry.method]}</td>
          <td>{entry.consumed_at ? 'Usada' : entry.revoked_at ? 'Revocada' : entry.locked_at ? 'Bloqueada' : entry.expired ? 'Vencida' : 'Vigente'}</td>
          <td>{entry.documentation_reference ?? (entry.expires_at ? localDate(entry.expires_at) : '—')}
            {entry.documented_by && entry.documented_at && <div className="small">Verificó usuario {entry.documented_by} · {localDate(entry.documented_at)}</div>}</td>
          <td>{!entry.revoked_at && !entry.consumed_at && <button className="btn btn-sm btn-outline-danger" type="button" disabled={action.busy} onClick={() => {
            if (!window.confirm('¿Revocar esta autorización?')) return
            setCode(undefined)
            void action.execute(async () => { await api.post(path + '/' + entry.id + '/revoke'); setRevision((value) => value + 1) }, 'Autorización revocada.')
          }}>Revocar</button>}</td></tr>
      })}</tbody>
    </table></div> : null}
    <Pagination page={result?.page} change={setPage} />
  </div></div>
}
