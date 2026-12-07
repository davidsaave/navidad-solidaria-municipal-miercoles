import { CircleAlert, CircleCheck } from 'lucide-react'
import type { Page, Option } from './inventoryApi'

export function Feedback({ error, notice, dismissError, dismissNotice }: {
  error?: string; notice?: string; dismissError?: () => void; dismissNotice?: () => void
}) {
  return <>
    {error && <div className="alert alert-danger d-flex align-items-start gap-2" role="alert">
      <CircleAlert size={20} className="flex-shrink-0" aria-hidden="true" />
      <span>{error}</span>
      {dismissError && <button className="btn-close ms-auto" type="button" aria-label="Cerrar error" onClick={dismissError} />}
    </div>}
    {notice && <div className="alert alert-success d-flex align-items-start gap-2" role="status">
      <CircleCheck size={20} className="flex-shrink-0" aria-hidden="true" />
      <span>{notice}</span>
      {dismissNotice && <button className="btn-close ms-auto" type="button" aria-label="Cerrar confirmación" onClick={dismissNotice} />}
    </div>}
  </>
}

export function ResultsState({ result }: { result?: { page?: Page<unknown>; error?: string } }) {
  if (!result) return <p role="status">Cargando…</p>
  if (result.error) return <Feedback error={result.error} />
  if (!result.page?.data.length) return <p className="text-secondary">No hay resultados.</p>
  return null
}

export function Pagination({ page, change }: { page?: Page<unknown>; change: (page: number) => void }) {
  if (!page || page.last_page <= 1) return null
  return <div className="d-flex flex-wrap gap-2 align-items-center mt-3" aria-label="Paginación">
    <button type="button" className="btn btn-sm btn-outline-secondary" disabled={page.current_page <= 1} onClick={() => change(page.current_page - 1)}>Anterior</button>
    <span className="small">Página {page.current_page} de {page.last_page}</span>
    <button type="button" className="btn btn-sm btn-outline-secondary" disabled={page.current_page >= page.last_page} onClick={() => change(page.current_page + 1)}>Siguiente</button>
  </div>
}

export function OptionSelect({ id, label, value, options, change, required = false }: {
  id: string; label: string; value: string; options?: Option[]; change: (value: string) => void; required?: boolean
}) {
  return <div>
    <label className="form-label" htmlFor={id}>{label}</label>
    <select className="form-select" id={id} required={required} disabled={!options} value={value} onChange={(event) => change(event.target.value)}>
      <option value="">{!options ? 'Cargando…' : required ? 'Selecciona una opción' : 'Todos'}</option>
      {options?.map((option) => <option key={option.id} value={option.id}>{option.name}{option.is_active === false ? ' (inactivo)' : ''}</option>)}
    </select>
  </div>
}
