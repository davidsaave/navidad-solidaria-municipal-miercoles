import { useRef, useState, type FormEvent } from 'react'
import { api, responseMessage } from '../lib/api'
import { useAuth } from '../auth/useAuth'
import { Feedback, OptionSelect, Pagination, ResultsState } from './InventoryControls'
import { useInventoryOptions, useInventoryPage, type Option } from './inventoryApi'

type Category = Option & { description: string | null; parent_id: number | null; toys_count: number }
type Toy = Option & {
  sku: string; description: string | null; toy_category_id: number; category?: Option
  recommended_age_min: number | null; recommended_age_max: number | null
  recommended_sex: string; unit_cost: string | null; has_photo: boolean
}

export function ToyCatalogPage({ categories = false }: { categories?: boolean }) {
  const { hasPermission } = useAuth()
  const canDelete = !categories && hasPermission('inventory.manage')
  const [selected, setSelected] = useState<Category | Toy>()
  const [categoryId, setCategoryId] = useState('')
  const [filters, setFilters] = useState({ search: '', is_active: '', toy_category_id: '', age: '', recommended_sex: '', page: 1 })
  const [revision, setRevision] = useState(0)
  const [busy, setBusy] = useState(false)
  const [confirmingDelete, setConfirmingDelete] = useState(false)
  const pending = useRef(false)
  const [error, setError] = useState('')
  const [notice, setNotice] = useState('')
  const path = categories ? '/api/toy-categories' : '/api/toys'
  const listing = useInventoryPage<Category | Toy>(path, filters, revision)
  const categoryOptions = useInventoryOptions(categories ? null : '/api/toy-categories')
  const toy = selected && 'sku' in selected ? selected : undefined

  function edit(record?: Category | Toy) {
    setSelected(record)
    setCategoryId(record && 'sku' in record ? String(record.toy_category_id) : '')
    setError('')
    setNotice('')
    setConfirmingDelete(false)
  }

  async function deleteToy(record: Toy) {
    if (!canDelete || !confirmingDelete || pending.current) return
    pending.current = true
    setBusy(true)
    setError('')
    setNotice('')
    try {
      await api.delete('/api/toys/' + record.id)
      edit()
      setNotice('Juguete eliminado.')
      setFilters((value) => ({ ...value, page: 1 }))
      setRevision((value) => value + 1)
    } catch (requestError) {
      setConfirmingDelete(false)
      setError(responseMessage(requestError))
    } finally {
      pending.current = false
      setBusy(false)
    }
  }

  async function save(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    if (pending.current || confirmingDelete) return
    const element = event.currentTarget
    const form = new FormData(element)
    const nullable = (name: string) => form.get(name) || null
    const base = { name: form.get('name'), description: nullable('description'), is_active: form.get('is_active') === '1' }
    const payload = categories ? base : {
      ...base, toy_category_id: Number(categoryId), sku: form.get('sku'),
      recommended_age_min: nullable('recommended_age_min'), recommended_age_max: nullable('recommended_age_max'),
      recommended_sex: form.get('recommended_sex'), unit_cost: nullable('unit_cost'),
    }
    pending.current = true
    setBusy(true)
    setError('')
    setNotice('')
    try {
      const response = selected
        ? await api.patch<{ data: Category | Toy }>(path + '/' + selected.id, payload)
        : await api.post<{ data: Category | Toy }>(path, payload)
      const saved = response.data.data
      edit(saved)
      setRevision((value) => value + 1)
      const photo = form.get('photo')
      if (photo instanceof File && photo.size) {
        const upload = new FormData()
        upload.set('photo', photo)
        try {
          await api.post(path + '/' + saved.id + '/photo', upload)
          const input = element.querySelector<HTMLInputElement>('input[name="photo"]')
          if (input) input.value = ''
          if ('sku' in saved) setSelected({ ...saved, has_photo: true })
          setRevision((value) => value + 1)
        } catch (uploadError) {
          setError('El juguete se guardó. La fotografía quedó pendiente. ' + responseMessage(uploadError))
          return
        }
      }
      setNotice(categories ? 'Categoría guardada.' : 'Juguete guardado.')
    } catch (requestError) {
      setError(responseMessage(requestError))
    } finally {
      pending.current = false
      setBusy(false)
    }
  }

  return <section>
    <h1 className="h3 mb-4">{categories ? 'Categorías de juguetes' : 'Catálogo de juguetes'}</h1>
    <Feedback error={error || (!categories ? categoryOptions?.error : undefined)} notice={notice} />
    <div className="row g-4">
      <div className="col-12 col-xl-7">
        <div className="card border-0 shadow-sm"><div className="card-body">
          <div className="row g-2 mb-3">
            <div className="col-12">
              <label htmlFor="catalog-search" className="form-label">Buscar</label>
              <input id="catalog-search" className="form-control" maxLength={120} value={filters.search} onChange={(event) => setFilters({ ...filters, search: event.target.value, page: 1 })} />
            </div>
            <div className={categories ? 'col-12' : 'col-12 col-sm-6'}>
              <label htmlFor="catalog-status" className="form-label">Estado</label>
              <select id="catalog-status" className="form-select" value={filters.is_active} onChange={(event) => setFilters({ ...filters, is_active: event.target.value, page: 1 })}>
                <option value="">Todos</option><option value="1">Activo</option><option value="0">Inactivo</option>
              </select>
            </div>
            {!categories && <>
              <div className="col-12 col-sm-6"><OptionSelect id="catalog-category" label="Categoría" value={filters.toy_category_id} options={categoryOptions?.options} change={(value) => setFilters({ ...filters, toy_category_id: value, page: 1 })} /></div>
              <div className="col-6"><label htmlFor="catalog-age" className="form-label">Edad</label><select id="catalog-age" className="form-select" value={filters.age} onChange={(event) => setFilters({ ...filters, age: event.target.value, page: 1 })}>
                <option value="">Todas</option>{Array.from({ length: 10 }, (_, index) => <option key={index} value={index + 1}>{index + 1}</option>)}
              </select></div>
              <div className="col-6"><label htmlFor="catalog-sex" className="form-label">Sexo recomendado</label><select id="catalog-sex" className="form-select" value={filters.recommended_sex} onChange={(event) => setFilters({ ...filters, recommended_sex: event.target.value, page: 1 })}>
                <option value="">Todos</option><option value="unisex">Unisex</option><option value="F">Femenino</option><option value="M">Masculino</option>
              </select></div>
            </>}
          </div>
          <ResultsState result={listing} />
          {listing?.page?.data.length ? <div className="table-responsive"><table className="table align-middle">
            <thead><tr><th>Nombre</th><th>{categories ? 'Juguetes' : 'Categoría'}</th><th>Estado</th><th><span className="visually-hidden">Acciones</span></th></tr></thead>
            <tbody>{listing.page.data.map((item) => <tr key={item.id}>
              <td>{item.name}{'sku' in item && <div className="text-secondary small">{item.sku}</div>}</td>
              <td>{'sku' in item ? item.category?.name : item.toys_count}</td><td>{item.is_active ? 'Activo' : 'Inactivo'}</td>
              <td><button type="button" disabled={busy} className="btn btn-sm btn-outline-success" onClick={() => edit(item)}>Ver y editar</button></td>
            </tr>)}</tbody>
          </table></div> : null}
          <Pagination page={listing?.page} change={(page) => setFilters({ ...filters, page })} />
        </div></div>
      </div>
      <div className="col-12 col-xl-5">
        <form key={selected?.id ?? 'new'} className="card border-0 shadow-sm" onSubmit={save}>
          <div className="card-body">
            <h2 className="h5 mb-3">{selected ? 'Editar' : 'Crear'} {categories ? 'categoría' : 'juguete'}</h2>
            <fieldset disabled={busy}>
              <div className="mb-3"><label htmlFor="item-name" className="form-label">Nombre</label><input id="item-name" name="name" className="form-control" required maxLength={categories ? 120 : 180} defaultValue={selected?.name} /></div>
              <div className="mb-3"><label htmlFor="item-description" className="form-label">Descripción</label><textarea id="item-description" name="description" className="form-control" maxLength={categories ? 500 : 1000} defaultValue={selected?.description ?? ''} /></div>
              {!categories && <>
                <div className="mb-3"><OptionSelect id="toy-category" label="Categoría" value={categoryId} options={categoryOptions?.options} change={setCategoryId} required /></div>
                <div className="mb-3"><label htmlFor="toy-sku" className="form-label">Código SKU</label><input id="toy-sku" name="sku" className="form-control" required maxLength={64} defaultValue={toy?.sku} /></div>
                <div className="row g-2 mb-3">
                  <div className="col-6"><label htmlFor="toy-min-age" className="form-label">Edad mínima</label><input id="toy-min-age" name="recommended_age_min" className="form-control" type="number" min="1" max="10" defaultValue={toy?.recommended_age_min ?? ''} /></div>
                  <div className="col-6"><label htmlFor="toy-max-age" className="form-label">Edad máxima</label><input id="toy-max-age" name="recommended_age_max" className="form-control" type="number" min="1" max="10" defaultValue={toy?.recommended_age_max ?? ''} /></div>
                </div>
                <div className="mb-3"><label htmlFor="toy-sex" className="form-label">Sexo recomendado</label><select id="toy-sex" name="recommended_sex" className="form-select" defaultValue={toy?.recommended_sex ?? 'unisex'}><option value="unisex">Unisex</option><option value="F">Femenino</option><option value="M">Masculino</option></select></div>
                <div className="mb-3"><label htmlFor="toy-cost" className="form-label">Costo unitario</label><input id="toy-cost" name="unit_cost" className="form-control" type="number" min="0" max="9999999999.99" step="0.01" defaultValue={toy?.unit_cost ?? ''} /></div>
                {toy?.has_photo && <img className="img-thumbnail mb-3 d-block" width="160" src={api.getUri({ url: path + '/' + toy.id + '/photo', params: { v: revision } })} alt={toy.name} />}
                <div className="mb-3"><label htmlFor="toy-photo" className="form-label">Fotografía opcional</label><input id="toy-photo" name="photo" className="form-control" type="file" accept="image/jpeg,image/png,image/webp" /></div>
              </>}
              <div className="mb-3"><label htmlFor="item-active" className="form-label">Estado</label><select id="item-active" name="is_active" className="form-select" defaultValue={selected?.is_active === false ? '0' : '1'}><option value="1">Activo</option><option value="0">Inactivo</option></select></div>
              <div className="d-flex flex-wrap gap-2">
                <button className="btn btn-success" type="submit" disabled={confirmingDelete || (!categories && !categoryId)}>{busy && !confirmingDelete ? 'Guardando…' : 'Guardar'}</button>
                {selected && <button className="btn btn-outline-secondary" type="button" onClick={() => edit()}>Nuevo</button>}
                {canDelete && toy && !confirmingDelete && <button className="btn btn-outline-danger" type="button" onClick={() => {
                  setError('')
                  setNotice('')
                  setConfirmingDelete(true)
                }}>Eliminar juguete</button>}
              </div>
              {canDelete && toy && confirmingDelete && <div className="alert alert-warning mt-3 mb-0" role="group" aria-label="Confirmar eliminación">
                <p>¿Eliminar «{toy.name}»? Esta acción es permanente.</p>
                <div className="d-flex flex-wrap gap-2">
                  <button className="btn btn-danger" type="button" onClick={() => void deleteToy(toy)}>{busy ? 'Eliminando…' : 'Confirmar eliminación'}</button>
                  <button className="btn btn-outline-secondary" type="button" onClick={() => setConfirmingDelete(false)}>Cancelar</button>
                </div>
              </div>}
            </fieldset>
          </div>
        </form>
      </div>
    </div>
  </section>
}
