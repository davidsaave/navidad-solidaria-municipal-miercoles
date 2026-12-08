import { useEffect, useState } from 'react'

/**
 * CR-08: devuelve un contador que avanza cada cierto tiempo mientras la pestaña está visible,
 * y también al volver a ella. Las vistas lo usan como dependencia para recargar sus datos.
 */
export function useAutoRefresh(intervalMs = 30000) {
  const [tick, setTick] = useState(0)
  useEffect(() => {
    let last = Date.now()
    const refresh = () => {
      const now = Date.now()
      if (document.visibilityState === 'visible' && now - last > 1000) {
        last = now
        setTick((value) => value + 1)
      }
    }
    const timer = window.setInterval(refresh, intervalMs)
    window.addEventListener('focus', refresh)
    document.addEventListener('visibilitychange', refresh)
    return () => {
      window.clearInterval(timer)
      window.removeEventListener('focus', refresh)
      document.removeEventListener('visibilitychange', refresh)
    }
  }, [intervalMs])
  return tick
}

export function updatedAt(date: Date) {
  return 'Actualizado a las ' + date.toLocaleTimeString('es-CL', { timeZone: 'America/Santiago' }) + ' · se actualiza solo cada 30 segundos'
}
