import type { PropsWithChildren } from 'react'
import { CircleAlert } from 'lucide-react'

type Props = PropsWithChildren<{
  loading: boolean
  error?: string
  empty?: boolean
  emptyText?: string
  retry?: () => void
}>

export function LoadState({ loading, error, empty, emptyText = 'No hay registros para mostrar.', retry, children }: Props) {
  if (loading) {
    return <div className="d-flex align-items-center gap-2 text-secondary py-4" role="status">
      <span className="spinner-border spinner-border-sm" aria-hidden="true" />Cargando información…
    </div>
  }
  if (error) {
    return <div className="alert alert-danger d-flex flex-wrap align-items-center gap-2" role="alert">
      <CircleAlert size={20} aria-hidden="true" /><span>{error}</span>
      {retry && <button className="btn btn-sm btn-outline-danger ms-auto" type="button" onClick={retry}>Reintentar</button>}
    </div>
  }
  if (empty) {
    return <p className="text-secondary py-3 mb-0">{emptyText}</p>
  }
  return <>{children}</>
}
