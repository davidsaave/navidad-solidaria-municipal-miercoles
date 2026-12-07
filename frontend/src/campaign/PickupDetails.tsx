import { CalendarDays, Clock3, MapPin } from 'lucide-react'

import { scheduleDate, scheduleHours, type Pickup } from './pickup'

export function PickupDetails({ pickup }: { pickup: Pickup }) {
  const { schedule } = pickup
  return <div className="small d-flex flex-column gap-1">
    <div><MapPin size={16} className="me-2 text-success" aria-hidden="true" />{pickup.name}{pickup.address && ' · ' + pickup.address}</div>
    {schedule ? <>
      <div><CalendarDays size={16} className="me-2 text-success" aria-hidden="true" />{scheduleDate(schedule.delivery_date)}</div>
      <div><Clock3 size={16} className="me-2 text-success" aria-hidden="true" />{scheduleHours(schedule)} · Hora de Chile continental</div>
    </> : <div><CalendarDays size={16} className="me-2 text-success" aria-hidden="true" />Fecha y horario por definir</div>}
  </div>
}

