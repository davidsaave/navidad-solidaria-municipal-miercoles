import { useEffect, useState, type FormEvent } from 'react'
import { api, responseMessage } from '../lib/api'
import { useInventoryOptions } from '../inventory/inventoryApi'

type Organization = { id: number; name: string }

export function OrganizationMemberships({ userId }: { userId: number }) {
  const root = '/api/users/' + userId + '/organizations'
  const organizations = useInventoryOptions('/api/organizations?is_active=1')
  const [memberships, setMemberships] = useState<Organization[]>()
  const [selection, setSelection] = useState('')
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')
  const [notice, setNotice] = useState('')

  useEffect(() => {
    const controller = new AbortController()
    api.get<{ data: Organization[] }>(root, { signal: controller.signal })
      .then(({ data }) => { if (!controller.signal.aborted) setMemberships(data.data) })
      .catch((reason) => { if (!controller.signal.aborted) setError(responseMessage(reason)) })
    return () => controller.abort()
  }, [root])

  async function change(id: number, grant: boolean) {
    setError('')
    setNotice('')
    setBusy(true)
    try {
      if (grant) await api.put(root + '/' + id)
      else await api.delete(root + '/' + id)
      const { data } = await api.get<{ data: Organization[] }>(root)
      setMemberships(data.data)
      setSelection('')
      setNotice(grant ? 'Organización autorizada.' : 'Autorización retirada.')
    } catch (reason) {
      setError(responseMessage(reason))
    } finally {
      setBusy(false)
    }
  }

  function grant(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    if (!busy && selection) void change(Number(selection), true)
  }

  return <section className="border-top mt-4 pt-3">
    <h3 className="h6">Organizaciones autorizadas</h3>
    {error && <p className="alert alert-danger" role="alert">{error}</p>}
    {organizations?.error && <p className="alert alert-danger" role="alert">{organizations.error}</p>}
    {notice && <p className="alert alert-success" role="status">{notice}</p>}
    {memberships?.length === 0 && <p className="small text-secondary">Este Encargado aún no tiene organizaciones asignadas.</p>}
    {memberships?.map((item) => <div className="d-flex gap-2 align-items-center justify-content-between mb-2" key={item.id}>
      <span>{item.name}</span>
      <button type="button" className="btn btn-outline-danger" disabled={busy} onClick={() => { if (window.confirm('¿Retirar el acceso a ' + item.name + '?')) void change(item.id, false) }}>Retirar</button>
    </div>)}
    <form onSubmit={grant}>
      <label className="form-label w-100">Organización<select className="form-select mt-1" required value={selection} onChange={(event) => setSelection(event.target.value)}>
        <option value="">Selecciona una organización</option>
        {organizations?.options.filter((item) => !memberships?.some((membership) => membership.id === item.id))
          .map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}
      </select></label>
      <button className="btn btn-outline-success" disabled={busy} type="submit">Autorizar organización</button>
    </form>
  </section>
}
