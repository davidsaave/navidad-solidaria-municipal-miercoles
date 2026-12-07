import type { Schedule } from './pickup'

export type PointCampaign = { id: number; starts_on: string | null; ends_on: string | null }
export type SelectablePoint = { name: string; is_active: boolean; schedules?: Schedule[] }

export function scheduleForCampaign(point: SelectablePoint, campaign?: PointCampaign) {
  if (!campaign) return undefined
  return point.schedules?.find((schedule) => schedule.campaign_id === campaign.id
    && (!campaign.starts_on || schedule.delivery_date >= campaign.starts_on.slice(0, 10))
    && (!campaign.ends_on || schedule.delivery_date <= campaign.ends_on.slice(0, 10)))
}

export function pointLabel(point: SelectablePoint, campaign?: PointCampaign) {
  if (!point.is_active) return point.name + ' · Inactivo'
  if (!scheduleForCampaign(point, campaign)) return point.name + ' · Fecha y horario por definir'
  return point.name
}

