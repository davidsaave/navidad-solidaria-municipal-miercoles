export type Schedule = { campaign_id?: number; delivery_date: string; starts_at: string; ends_at: string }
export type Pickup = { name: string; address?: string | null; schedule?: Schedule | null }

export function scheduleDate(value: string) {
  return value.slice(0, 10).split('-').reverse().join('/')
}

export function scheduleHours(schedule: Schedule) {
  return schedule.starts_at.slice(0, 5) + ' – ' + schedule.ends_at.slice(0, 5)
}

export function pickupStatus(status: string) {
  switch (status) {
    case 'registrado': return 'Registrada · Pendiente de asignación de juguete'
    case 'juguete_asignado': return 'Habilitada para recibir un juguete'
    case 'entregado': return 'Entrega completada'
    case 'anulado': return 'Inscripción anulada'
    default: return 'Estado por verificar'
  }
}
