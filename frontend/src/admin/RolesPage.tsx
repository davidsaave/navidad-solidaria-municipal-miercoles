import { useEffect, useState, type FormEvent } from 'react'
import { ShieldCheck, Trash2 } from 'lucide-react'
import { api, operationError } from '../lib/api'
import { LoadState } from '../lib/LoadState'
import { Feedback } from '../inventory/InventoryControls'

type Role = { id: number; name: string; permissions: string[]; users_count: number; system: boolean; protected: boolean; assignable: boolean }

// Nombres legibles de los permisos del catálogo del backend, agrupados por área.
const PERMISSION_GROUPS: { title: string; items: [string, string][] }[] = [
  { title: 'Alcance de la cuenta', items: [
    ['scope.organization', 'Limitada a sus organizaciones (JJVV, jardín u otra)'], ['scope.delivery_point', 'Limitada a su punto de entrega'],
  ] },
  { title: 'Usuarios y permisos', items: [
    ['users.view', 'Ver usuarios'], ['users.create', 'Crear usuarios'], ['users.update', 'Editar usuarios'],
    ['users.deactivate', 'Activar, desactivar y eliminar usuarios'], ['users.assign_roles', 'Asignar roles'],
    ['permissions.manage', 'Administrar roles y permisos'], ['audit.view', 'Ver auditoría'],
    ['organizations.manage', 'Administrar organizaciones y asociarlas a cuentas'],
  ] },
  { title: 'Campañas y territorio', items: [
    ['campaigns.view', 'Ver campañas'], ['campaigns.manage', 'Administrar campañas'],
    ['sectors.view', 'Ver territorios'], ['sectors.manage', 'Administrar territorios y organizaciones'],
    ['delivery_points.view', 'Ver puntos de entrega'], ['delivery_points.manage', 'Administrar puntos de entrega'],
  ] },
  { title: 'Beneficiarios e inscripciones', items: [
    ['children.view', 'Ver datos de niños'], ['children.directory.view', 'Consultar directorio de niños'],
    ['children.create', 'Registrar niños'], ['children.update', 'Editar niños'],
    ['campaign_registrations.view', 'Consultar inscripciones'], ['campaign_registrations.create', 'Registrar inscripciones'],
    ['campaign_registrations.rejection.request', 'Solicitar rechazo de inscripciones'],
    ['campaign_registrations.rejection.review', 'Revisar solicitudes de rechazo'],
    ['campaign_registrations.review', 'Validación municipal de inscripciones y duplicidades'],
  ] },
  { title: 'Abastecimiento y entregas', items: [
    ['inventory.manage', 'Administrar inventario'], ['purchases.manage', 'Administrar compras'],
    ['deliveries.register', 'Registrar entregas'], ['deliveries.receipts.view', 'Ver todos los comprobantes'],
    ['deliveries.receipts.view_own', 'Ver comprobantes propios'], ['deliveries.evidence.upload', 'Subir evidencia de cualquier entrega'],
    ['deliveries.evidence.upload_own', 'Subir evidencia de entregas propias'], ['deliveries.evidence.download', 'Descargar toda la evidencia'],
    ['deliveries.evidence.download_own', 'Descargar evidencia propia'],
    ['deliveries.void', 'Solicitar y aprobar anulaciones de entregas'], ['toys.catalog.manage', 'Administrar catálogo de juguetes'],
  ] },
  { title: 'Informes', items: [['reports.view', 'Ver panel y reportes'], ['reports.municipal', 'Reportes municipales y proyección de compras']] },
]

const LABELS = Object.fromEntries(PERMISSION_GROUPS.flatMap((group) => group.items))
// Debe coincidir con PermissionCatalog::ineffectiveFor del backend.
const PORTAL = ['campaign_registrations.create', 'campaign_registrations.view', 'campaign_registrations.rejection.request']
const POINT = ['deliveries.register', 'deliveries.receipts.view_own', 'deliveries.evidence.download_own', 'deliveries.evidence.upload_own']

/** CR-03: permisos que no tendrán efecto porque el alcance del rol los limita. */
function ineffective(permissions: string[]) {
  const effective = permissions.includes('scope.delivery_point') ? POINT : permissions.includes('scope.organization') ? PORTAL : null
  return effective ? permissions.filter((item) => !item.startsWith('scope.') && !effective.includes(item)) : []
}

export function RolesPage() {
  const [roles, setRoles] = useState<Role[]>()
  const [loadError, setLoadError] = useState('')
  const [revision, setRevision] = useState(0)
  const [selectedId, setSelectedId] = useState<number | null>(null)
  const [name, setName] = useState('')
  const [permissions, setPermissions] = useState<string[]>([])
  const [error, setError] = useState('')
  const [notice, setNotice] = useState('')
  const [busy, setBusy] = useState(false)
  const selected = roles?.find((role) => role.id === selectedId) ?? null
  const readOnly = Boolean(selected?.protected)

  useEffect(() => {
    const controller = new AbortController()
    api.get<{ data: Role[] }>('/api/roles', { signal: controller.signal })
      .then(({ data }) => { if (!controller.signal.aborted) { setRoles(data.data); setLoadError('') } })
      .catch((reason: unknown) => { if (!controller.signal.aborted) setLoadError(operationError(reason, 'No se pudieron cargar los roles.')) })
    return () => controller.abort()
  }, [revision])

  function select(role: Role | null) {
    setSelectedId(role?.id ?? null)
    setName(role?.name ?? '')
    setPermissions(role?.permissions ?? [])
    setError('')
  }

  function toggle(permission: string) {
    setPermissions((current) => current.includes(permission) ? current.filter((item) => item !== permission) : [...current, permission])
  }

  async function run(action: () => Promise<string>, fallback: string) {
    setBusy(true)
    setError('')
    setNotice('')
    try {
      setNotice(await action())
      setRevision((value) => value + 1)
    } catch (reason) {
      setError(operationError(reason, fallback))
    } finally {
      setBusy(false)
    }
  }

  function save(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    if (!selected) {
      void run(async () => {
        const { data } = await api.post<{ data: Role }>('/api/roles', { name: name.trim(), permissions })
        select(data.data)
        return `Se creó el rol ${data.data.name}. Ya puedes asignarlo desde Usuarios.`
      }, 'No se pudo crear el rol.')
      return
    }
    void run(async () => {
      if (!selected.system && name.trim() !== selected.name) {
        await api.patch(`/api/roles/${selected.id}`, { name: name.trim() })
      }
      await api.put(`/api/roles/${selected.id}/permissions`, { permissions })
      return `Se guardaron los cambios del rol ${name.trim()}.`
    }, 'No se pudo guardar el rol.')
  }

  function remove(role: Role) {
    if (!window.confirm(`¿Eliminar el rol ${role.name}? Esta acción no se puede deshacer.`)) return
    void run(async () => {
      await api.delete(`/api/roles/${role.id}`)
      select(null)
      return `Se eliminó el rol ${role.name}.`
    }, 'No se pudo eliminar el rol.')
  }

  return (
    <section>
      <div className="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div><p className="text-success fw-semibold mb-1">Administración</p><h1 className="h3 mb-0">Roles y permisos</h1></div>
        <button className="btn btn-success" disabled={busy} onClick={() => select(null)} type="button">Crear rol</button>
      </div>
      <Feedback error={error} notice={notice} dismissError={() => setError('')} dismissNotice={() => setNotice('')} />
      <div className="row g-4 align-items-start">
        <div className="col-12 col-xl-5">
          <div className="card border-0 shadow-sm"><div className="card-body">
            <p className="small text-secondary">Los roles base sostienen reglas del sistema y solo admiten cambios de permisos. Los roles personalizados permiten incorporar nuevas organizaciones, como jardines infantiles.</p>
            <LoadState loading={!roles && !loadError} error={loadError} retry={() => setRevision((value) => value + 1)} empty={roles?.length === 0} emptyText="No hay roles registrados.">
              <div className="list-group">
                {roles?.map((role) => (
                  <button className={'list-group-item list-group-item-action d-flex justify-content-between align-items-center gap-2' + (role.id === selectedId ? ' active' : '')}
                    key={role.id} onClick={() => select(role)} type="button" aria-current={role.id === selectedId}>
                    <span>
                      <strong>{role.name}</strong>
                      <span className="d-block small">{role.permissions.length} permisos · {role.users_count} {role.users_count === 1 ? 'cuenta' : 'cuentas'}</span>
                    </span>
                    <span className="d-flex gap-1">
                      {role.protected && <span className="badge text-bg-dark"><ShieldCheck size={12} aria-hidden="true" /> Protegido</span>}
                      {role.system && !role.protected && <span className="badge text-bg-secondary">Base</span>}
                      {!role.assignable && <span className="badge text-bg-warning">Histórico</span>}
                      {!role.system && <span className="badge text-bg-success">Personalizado</span>}
                    </span>
                  </button>
                ))}
              </div>
            </LoadState>
          </div></div>
        </div>
        <div className="col-12 col-xl-7">
          <div className="card border-0 shadow-sm"><div className="card-body">
            <h2 className="h5">{selected ? `Editar rol ${selected.name}` : 'Nuevo rol'}</h2>
            {readOnly && <div className="alert alert-info small">El rol Administrador conserva siempre todos los permisos para que el sistema no quede sin administración.</div>}
            <form onSubmit={save}>
              <label className="form-label" htmlFor="role-name">Nombre del rol <span aria-hidden="true">*</span></label>
              <input className="form-control mb-1" id="role-name" maxLength={60} minLength={3} required value={name}
                disabled={busy || Boolean(selected?.system)} onChange={(event) => setName(event.target.value)} />
              <p className="form-text">{selected?.system ? 'Los roles base no se pueden renombrar.' : 'Entre 3 y 60 caracteres: letras, números, espacios, puntos o guiones.'}</p>
              {PERMISSION_GROUPS.map((group) => (
                <fieldset className="mb-3" key={group.title} disabled={busy || readOnly}>
                  <legend className="h6">{group.title}</legend>
                  <div className="row">
                    {group.items.map(([permission, label]) => (
                      <div className="col-12 col-md-6" key={permission}>
                        <div className="form-check">
                          <input checked={permissions.includes(permission)} className="form-check-input" id={`perm-${permission}`} onChange={() => toggle(permission)} type="checkbox" />
                          <label className="form-check-label" htmlFor={`perm-${permission}`}>{label}</label>
                        </div>
                      </div>
                    ))}
                  </div>
                </fieldset>
              ))}
              {ineffective(permissions).length > 0 && <div className="alert alert-warning small" role="status">
                <strong>Estos permisos no tendrán efecto</strong> porque el rol está {permissions.includes('scope.delivery_point') ? 'limitado a su punto de entrega, que solo permite registrar entregas y ver su evidencia' : 'limitado a sus organizaciones, que solo permite inscribir, consultar y pedir el rechazo de inscripciones'}:
                {' '}{ineffective(permissions).map((item) => LABELS[item] ?? item).join(', ')}.
              </div>}
              {!readOnly && <div className="d-flex flex-wrap gap-2">
                <button className="btn btn-success" disabled={busy || name.trim().length < 3} type="submit">{busy ? 'Guardando…' : selected ? 'Guardar cambios' : 'Crear rol'}</button>
                {selected && !selected.system && <button className="btn btn-outline-danger" disabled={busy || selected.users_count > 0} onClick={() => remove(selected)} type="button"
                  title={selected.users_count > 0 ? 'Reasigna sus cuentas antes de eliminarlo' : undefined}><Trash2 size={16} aria-hidden="true" /> Eliminar rol</button>}
              </div>}
              {selected && !selected.system && selected.users_count > 0 && <p className="form-text">Para eliminar este rol primero reasigna sus {selected.users_count} cuentas.</p>}
            </form>
          </div></div>
        </div>
      </div>
    </section>
  )
}
