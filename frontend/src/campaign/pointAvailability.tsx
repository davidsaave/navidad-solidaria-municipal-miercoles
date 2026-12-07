import { scheduleForCampaign, type PointCampaign, type SelectablePoint } from './pointSchedule'

export function PointAvailability({ status, points, campaign }: {
  status: 'loading' | 'ready' | 'error'; points: SelectablePoint[]; campaign?: PointCampaign
}) {
  if (status === 'loading') return <p role="status" className="form-text">Cargando puntos de entrega…</p>
  if (status === 'error') return <p role="alert" className="text-danger">No se pudieron consultar los puntos de entrega. Vuelve a seleccionar el territorio.</p>
  if (!points.length) return <p role="status" className="form-text">El territorio no tiene puntos de entrega visibles para tu cuenta.</p>
  if (!points.some((point) => point.is_active)) return <p role="status" className="form-text">Los puntos de este territorio están inactivos.</p>
  if (!points.some((point) => point.is_active && scheduleForCampaign(point, campaign))) {
    return <p role="status" className="form-text">Los puntos activos aún no tienen fecha y horario para esta campaña.</p>
  }
  return null
}
