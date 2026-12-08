import { useEffect, useRef, useState, type FormEvent } from 'react'
import { Eye, EyeOff, Trash2 } from 'lucide-react'
import type { AuthUser } from '../auth/authContextValue'
import { useAuth } from '../auth/useAuth'
import { api, operationError } from '../lib/api'
import { useDebouncedValue } from '../lib/useDebouncedValue'
import { LoadState } from '../lib/LoadState'
import { OrganizationMemberships } from './OrganizationMemberships'
import { PasswordResetPanel } from './PasswordResetPanel'
import { useInventoryOptions } from '../inventory/inventoryApi'
import { Feedback } from '../inventory/InventoryControls'

type UserRecord = Omit<AuthUser, 'permissions'> & { delivery_point_id?: number | null; can_sign_in: boolean; created_at: string; updated_at: string }
type Paginated<T> = { data: T[]; meta: { current_page: number; last_page: number; total: number } }
type RoleOption = { name: string; system: boolean; scopes: string[]; permissions_count: number }

// Descripciones de los roles base; los roles creados desde el panel muestran su cantidad de permisos.
const BASE_DESCRIPTIONS: Record<string, string> = {
  Administrador: 'Administra la campaña, el abastecimiento, las entregas y los usuarios.',
  Encargado: 'Registra beneficiarios de su organización y consulta sus inscripciones.',
  Entregador: 'Confirma entregas en el punto asignado.',
}

function describeRole(item: RoleOption) {
  if (BASE_DESCRIPTIONS[item.name]) return BASE_DESCRIPTIONS[item.name]
  const scope = item.scopes.includes('scope.delivery_point') ? ' Limitado a un punto de entrega.' : item.scopes.includes('scope.organization') ? ' Limitado a su organización.' : ''
  return `Rol personalizado con ${item.permissions_count} ${item.permissions_count === 1 ? 'permiso' : 'permisos'}.${scope}`
}

export function AdminUsersPage() {
  const { hasPermission, user: currentUser } = useAuth()
  const [users, setUsers] = useState<{ key: string; page?: Paginated<UserRecord>; error?: string }>()
  const [search, setSearch] = useState('')
  const debouncedSearch = useDebouncedValue(search.trim(), 350)
  const [page, setPage] = useState(1)
  const [revision, setRevision] = useState(0)
  const [selected, setSelected] = useState<UserRecord | null>(null)
  const [name, setName] = useState('')
  const [email, setEmail] = useState('')
  const [role, setRole] = useState('')
  const [deliveryPoint, setDeliveryPoint] = useState('')
  const [organization, setOrganization] = useState('')
  const [password, setPassword] = useState('')
  const [confirmation, setConfirmation] = useState('')
  const [showPassword, setShowPassword] = useState(false)
  const [error, setError] = useState('')
  const [notice, setNotice] = useState('')
  const [busy, setBusy] = useState(false)
  const [retireTarget, setRetireTarget] = useState<UserRecord | null>(null)
  const submitting = useRef(false)
  const confirmationDialog = useRef<HTMLDialogElement>(null)
  const [roleOptions, setRoleOptions] = useState<RoleOption[]>([])
  const scopesOf = (name: string) => roleOptions.find((item) => item.name === name)?.scopes ?? []
  const needsPoint = scopesOf(role).includes('scope.delivery_point')
  // CR-01: las cuentas con alcance por organización (JJVV u otra) se crean asociadas a ella.
  // Al editar, se pide solo si la cuenta pasa a un rol territorial.
  const offersOrganization = (!selected || role !== selected.roles[0]) && !needsPoint && scopesOf(role).includes('scope.organization') && hasPermission('organizations.manage')
  const deliveryPoints = useInventoryOptions(needsPoint ? '/api/delivery-points' : null)
  const organizations = useInventoryOptions(offersOrganization ? '/api/organizations?is_active=1' : null)
  const canListRoles = hasPermission('users.create')
  const passwordValid = [...password].length >= 12 && /\p{L}/u.test(password) &&
    /\p{N}/u.test(password) && new TextEncoder().encode(password).length <= 72
  const listKey = `${debouncedSearch}|${page}|${revision}`

  useEffect(() => {
    const controller = new AbortController()
    api.get<Paginated<UserRecord>>('/api/users', { params: { search: debouncedSearch || undefined, page, per_page: 15 }, signal: controller.signal })
      .then(({ data }) => { if (!controller.signal.aborted) setUsers({ key: listKey, page: data }) })
      .catch((reason: unknown) => { if (!controller.signal.aborted) setUsers({ key: listKey, error: operationError(reason, 'No se pudo cargar el listado de usuarios.') }) })
    return () => controller.abort()
  }, [debouncedSearch, page, revision, listKey])

  // Los roles y su alcance vienen de la API, así que un rol creado en el panel aparece sin cambiar el código.
  useEffect(() => {
    if (!canListRoles) return
    const controller = new AbortController()
    api.get<{ data: RoleOption[] }>('/api/role-options', { signal: controller.signal })
      .then(({ data }) => { if (!controller.signal.aborted) setRoleOptions(data.data) })
      .catch(() => { if (!controller.signal.aborted) setRoleOptions([]) })
    return () => controller.abort()
  }, [canListRoles])

  useEffect(() => {
    const dialog = confirmationDialog.current
    if (!dialog) return
    if (retireTarget && !dialog.open) dialog.showModal()
    if (!retireTarget && dialog.open) dialog.close()
  }, [retireTarget])

  function resetForm() {
    setSelected(null)
    setName('')
    setEmail('')
    setRole('')
    setDeliveryPoint('')
    setOrganization('')
    setPassword('')
    setConfirmation('')
    setShowPassword(false)
  }

  function startEdit(user: UserRecord) {
    resetForm()
    setSelected(user)
    setName(user.name)
    setEmail(user.email)
    setRole(user.roles[0] ?? '')
    setDeliveryPoint(String(user.delivery_point_id ?? ''))
    setError('')
    setNotice('')
  }

  async function saveUser(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    if (submitting.current) return
    if (!selected && (!passwordValid || password !== confirmation)) {
      setError('Revisa los requisitos de la contraseña y comprueba que ambas coincidan.')
      return
    }
    submitting.current = true
    setBusy(true)
    setError('')
    setNotice('')
    try {
      if (selected) {
        if (name !== selected.name || email !== selected.email) {
          await api.patch(`/api/users/${selected.id}`, { name, email })
        }
        if (role && role !== selected.roles[0]) {
          await api.put(`/api/users/${selected.id}/roles`, { roles: [role], ...(offersOrganization && organization ? { organization_id: Number(organization) } : {}) })
        }
        if (needsPoint && deliveryPoint && Number(deliveryPoint) !== selected.delivery_point_id) {
          await api.put(`/api/users/${selected.id}/delivery-point`, { delivery_point_id: Number(deliveryPoint) })
        }
        setNotice('Los cambios se guardaron.')
      } else {
        const { data } = await api.post<{ data: UserRecord }>('/api/users', {
          name, email, roles: [role], password, password_confirmation: confirmation,
          ...(needsPoint ? { delivery_point_id: Number(deliveryPoint) } : {}),
          ...(offersOrganization && organization ? { organization_id: Number(organization) } : {}),
        })
        setNotice(`Usuario ${data.data.name} creado y habilitado. Al iniciar sesión con el correo ${data.data.email} deberá cambiar la contraseña inicial.`)
        resetForm()
        setPage(1)
      }
      setRevision((value) => value + 1)
    } catch (reason) {
      setError(operationError(reason, selected ? 'No se pudo guardar el usuario.' : 'No se pudo crear el usuario.'))
    } finally {
      submitting.current = false
      setBusy(false)
    }
  }

  async function toggleActive(user: UserRecord) {
    if (submitting.current) return
    submitting.current = true
    setBusy(true)
    setError('')
    setNotice('')
    try {
      await api.patch(`/api/users/${user.id}/status`, { is_active: !user.can_sign_in })
      setNotice(user.can_sign_in ? `Se desactivó el acceso de ${user.name}.` : `Se habilitó el acceso de ${user.name}.`)
      if (selected?.id === user.id) resetForm()
      setRevision((value) => value + 1)
    } catch (reason) {
      setError(operationError(reason, 'No se pudo cambiar el estado del usuario.'))
    } finally {
      submitting.current = false
      setBusy(false)
    }
  }

  async function retireUser(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    if (!retireTarget || submitting.current) return
    const target = retireTarget
    submitting.current = true
    setBusy(true)
    setNotice('')
    setError('')
    try {
      await api.delete('/api/users/' + target.id)
      if (selected?.id === target.id) resetForm()
      setRetireTarget(null)
      if (users?.page?.data.length === 1 && page > 1) setPage((value) => value - 1)
      setRevision((value) => value + 1)
      setNotice('Usuario eliminado. Sus registros históricos se conservan.')
    } catch (reason) {
      setRetireTarget(null)
      setError(operationError(reason, 'No se pudo eliminar el usuario.'))
    } finally {
      submitting.current = false
      setBusy(false)
    }
  }

  const current = users?.key === listKey ? users : undefined
  const canManage = hasPermission('users.create') || hasPermission('users.update')

  return (
    <section>
      <div className="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div><p className="text-success fw-semibold mb-1">Administración</p><h1 className="h3 mb-0">Usuarios</h1></div>
        {hasPermission('users.create') && <button className="btn btn-success" disabled={busy} onClick={() => { resetForm(); setError(''); setNotice(''); document.getElementById('user-name')?.focus() }} type="button">Crear usuario</button>}
      </div>
      <Feedback error={error} notice={notice} dismissError={() => setError('')} dismissNotice={() => setNotice('')} />
      <dialog ref={confirmationDialog} className="rounded border shadow p-4" aria-labelledby="retire-user-title" onCancel={(event) => {
        event.preventDefault()
        if (!submitting.current) setRetireTarget(null)
      }}>
        {retireTarget && <form onSubmit={retireUser}>
          <h2 id="retire-user-title" className="h5">Eliminar usuario</h2>
          <p>¿Quieres eliminar a <strong>{retireTarget.name}</strong>? Perderá el acceso y se conservarán sus registros históricos.</p>
          <div className="d-flex flex-wrap justify-content-end gap-2">
            <button autoFocus className="btn btn-outline-secondary" type="button" disabled={busy} onClick={() => setRetireTarget(null)}>Cancelar</button>
            <button className="btn btn-danger" type="submit" disabled={busy}>{busy ? 'Eliminando…' : 'Eliminar usuario'}</button>
          </div>
        </form>}
      </dialog>
      <div className="row g-4 align-items-start">
        <div className={canManage ? 'col-12 col-xl-8' : 'col-12'}>
          <div className="card border-0 shadow-sm">
            <div className="card-body">
              <label className="form-label" htmlFor="search-users">Buscar por nombre o correo</label>
              <input className="form-control mb-3" id="search-users" onChange={(event) => { setSearch(event.target.value); setPage(1) }} value={search} />
              <LoadState loading={!current} error={current?.error} empty={current?.page?.data.length === 0} emptyText="No se encontraron usuarios con ese criterio.">
                <div className="table-responsive">
                  <table className="table align-middle">
                    <thead><tr><th>Usuario</th><th>Rol</th><th>Estado</th><th><span className="visually-hidden">Acciones</span></th></tr></thead>
                    <tbody>
                      {current?.page?.data.map((user) => (
                        <tr key={user.id}>
                          <td><strong>{user.name}</strong><br /><span className="text-secondary small">{user.email}</span></td>
                          <td>{user.roles.join(', ') || 'Sin rol'}</td>
                          <td><span className={`badge ${user.can_sign_in ? 'text-bg-success' : 'text-bg-secondary'}`}>{user.can_sign_in ? 'Habilitado' : 'Deshabilitado'}</span></td>
                          <td className="text-end text-nowrap">
                            {hasPermission('users.update') && <button className="btn btn-sm btn-outline-secondary me-2" disabled={busy} onClick={() => startEdit(user)} type="button">Editar</button>}
                            {hasPermission('users.deactivate') && user.id !== currentUser?.id &&
                              <button className="btn btn-sm btn-outline-secondary" disabled={busy} onClick={() => void toggleActive(user)} type="button">{user.can_sign_in ? 'Desactivar' : 'Activar'}</button>}
                            {hasPermission('users.deactivate') && user.id !== currentUser?.id &&
                              <button className="btn btn-sm btn-outline-danger ms-2" disabled={busy} type="button" aria-label={'Eliminar usuario ' + user.name} onClick={() => setRetireTarget(user)}>
                                <Trash2 size={16} aria-hidden="true" />
                              </button>}
                          </td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
              </LoadState>
              <div className="d-flex justify-content-between align-items-center">
                <span className="text-secondary small">{current?.page ? `${current.page.meta.total} usuarios` : ''}</span>
                <div className="btn-group">
                  <button className="btn btn-sm btn-outline-secondary" disabled={page <= 1} onClick={() => setPage((value) => value - 1)} type="button">Anterior</button>
                  <button className="btn btn-sm btn-outline-secondary" disabled={!current?.page || page >= current.page.meta.last_page} onClick={() => setPage((value) => value + 1)} type="button">Siguiente</button>
                </div>
              </div>
            </div>
          </div>
        </div>
        {canManage && <div className="col-12 col-xl-4">
          <div className="card border-0 shadow-sm"><div className="card-body">
            <h2 className="h5">{selected ? 'Editar usuario' : 'Crear usuario'}</h2>
            <p className="small text-secondary">{selected ? (selected.can_sign_in ? 'La cuenta está habilitada para iniciar sesión.' : 'La cuenta está deshabilitada. Usa Activar en el listado para habilitarla.') : 'La cuenta queda habilitada al guardar. En su primer inicio de sesión deberá reemplazar la contraseña inicial.'}</p>
            <form onSubmit={saveUser}>
              <label className="form-label" htmlFor="user-name">Nombre completo <span aria-hidden="true">*</span></label>
              <input className="form-control mb-3" id="user-name" maxLength={255} onChange={(event) => setName(event.target.value)} required value={name} />
              <label className="form-label" htmlFor="user-email">Correo electrónico <span aria-hidden="true">*</span></label>
              <input className="form-control mb-3" id="user-email" onChange={(event) => setEmail(event.target.value)} required type="email" value={email} />
              {!selected && <fieldset className="mb-3">
                <legend className="h6">Contraseña inicial</legend>
                <p className="form-text" id="password-requirements">Al menos 12 caracteres, con letras y números.</p>
                <label className="form-label" htmlFor="user-password">Contraseña <span aria-hidden="true">*</span></label>
                <div className="input-group mb-2">
                  <input className="form-control" id="user-password" type={showPassword ? 'text' : 'password'} autoComplete="new-password" required
                    aria-describedby="password-requirements password-feedback" value={password} onChange={(event) => setPassword(event.target.value)} />
                  <button className="btn btn-outline-secondary" type="button" aria-controls="user-password user-password-confirmation"
                    aria-label={showPassword ? 'Ocultar contraseñas' : 'Mostrar contraseñas'} onClick={() => setShowPassword(!showPassword)}>
                    {showPassword ? <EyeOff size={18} aria-hidden="true" /> : <Eye size={18} aria-hidden="true" />}
                  </button>
                </div>
                <label className="form-label" htmlFor="user-password-confirmation">Confirmar contraseña <span aria-hidden="true">*</span></label>
                <input className="form-control" id="user-password-confirmation" type={showPassword ? 'text' : 'password'} autoComplete="new-password" required
                  aria-describedby="password-feedback" value={confirmation} onChange={(event) => setConfirmation(event.target.value)} />
                <p className="form-text mb-0" id="password-feedback" aria-live="polite">
                  {password && !passwordValid ? 'La contraseña aún no cumple los requisitos.' :
                    confirmation && password !== confirmation ? 'Las contraseñas no coinciden.' :
                      passwordValid && confirmation ? 'Las contraseñas coinciden.' : ''}
                </p>
              </fieldset>}
              {(hasPermission('users.assign_roles') || !selected) && <fieldset className="mb-3">
                <legend className="form-label fs-6">Rol <span aria-hidden="true">*</span></legend>
                {roleOptions.map((item) => (
                  <div className="form-check" key={item.name}>
                    <input checked={role === item.name} className="form-check-input" id={`role-${item.name}`} name="user-role" type="radio" required
                      disabled={selected?.id === currentUser?.id} onChange={() => setRole(item.name)} />
                    <label className="form-check-label" htmlFor={`role-${item.name}`}>{item.name}<span className="d-block small text-secondary">{describeRole(item)}</span></label>
                  </div>
                ))}
              </fieldset>}
              {needsPoint && <div className="mb-3">
                <label className="form-label" htmlFor="user-point">Punto de entrega <span aria-hidden="true">*</span></label>
                <select className="form-select" id="user-point" required disabled={!deliveryPoints} value={deliveryPoint} onChange={(event) => setDeliveryPoint(event.target.value)}>
                  <option value="">{deliveryPoints ? 'Selecciona un punto' : 'Cargando puntos…'}</option>
                  {deliveryPoints?.options.filter((point) => point.is_active !== false || String(point.id) === deliveryPoint).map((point) =>
                    <option key={point.id} value={point.id}>{point.name}</option>)}
                </select>
                {deliveryPoints?.error && <span className="text-danger small">{deliveryPoints.error}</span>}
              </div>}
              {offersOrganization && <div className="mb-3">
                <label className="form-label" htmlFor="user-organization">Organización <span aria-hidden="true">*</span></label>
                <select className="form-select" id="user-organization" required disabled={!organizations} value={organization} onChange={(event) => setOrganization(event.target.value)}>
                  <option value="">{organizations ? 'Selecciona la organización' : 'Cargando organizaciones…'}</option>
                  {organizations?.options.map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}
                </select>
                <p className="form-text mb-0">El Encargado solo podrá inscribir beneficiarios de las organizaciones asignadas.</p>
                {organizations?.error && <span className="text-danger small">{organizations.error}</span>}
              </div>}
              <div className="d-flex gap-2">
                <button className="btn btn-success" disabled={busy || !role} type="submit">{busy && <span className="spinner-border spinner-border-sm me-2" aria-hidden="true" />}{busy ? 'Guardando…' : selected ? 'Guardar cambios' : 'Crear usuario'}</button>
                {selected && <button className="btn btn-outline-secondary" disabled={busy} onClick={resetForm} type="button">Cancelar</button>}
              </div>
            </form>
            {selected && hasPermission('organizations.manage') && hasPermission('users.update') && selected.roles.some((name) => scopesOf(name).includes('scope.organization')) && <OrganizationMemberships key={selected.id} userId={selected.id} />}
            {selected && selected.id !== currentUser?.id && hasPermission('users.update') && <PasswordResetPanel key={'reset-' + selected.id} userId={selected.id} />}
          </div></div>
        </div>}
      </div>
    </section>
  )
}
