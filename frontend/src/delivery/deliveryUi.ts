import { useRef, useState } from 'react'
import { responseMessage } from '../lib/api'

export type Person = { id: number; name: string }
export type Registration = {
  id: number; code: string; status: string; delivery_point: Person
  child: { first_name: string; last_name: string; age_at_campaign_reference: number; guardians: Person[] }
}

export type Assignment = {
  id: number; status: string; quantity: number; reserved_at: string
  inventory_balance: { toy: Person }; delivery_point: Person; assigner: Person; cancellation_reason: string | null
}

export type Authorization = {
  id: number; method: 'codigo_unico' | 'presencial'
  authorized_person_name: string; expires_at: string | null; revoked_at: string | null; consumed_at: string | null; locked_at: string | null
  documented_by: number | null; documented_at: string | null; documentation_reference: string | null
  expired: boolean
}

export const authorizationMethod = { codigo_unico: 'Código de un solo uso', presencial: 'Presencial' }
const deliveryDateTime = new Intl.DateTimeFormat('es-CL', {
  timeZone: 'America/Santiago', day: '2-digit', month: '2-digit', year: 'numeric',
  hour: '2-digit', minute: '2-digit', hourCycle: 'h23',
})
export const localDate = (date: string) => {
  const parts = Object.fromEntries(deliveryDateTime.formatToParts(new Date(date)).map(({ type, value }) => [type, value]))
  return parts.day + '/' + parts.month + '/' + parts.year + ' · ' + parts.hour + ':' + parts.minute
}

export function useDeliveryAction() {
  const pending = useRef(false)
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')
  const [notice, setNotice] = useState('')
  async function execute(operation: () => Promise<void>, success = '') {
    if (pending.current) return
    pending.current = true
    setBusy(true)
    setError('')
    setNotice('')
    try {
      await operation()
      setNotice(success)
    } catch (failure) {
      setError(responseMessage(failure))
    } finally {
      pending.current = false
      setBusy(false)
    }
  }
  return { execute, busy, error, notice }
}
