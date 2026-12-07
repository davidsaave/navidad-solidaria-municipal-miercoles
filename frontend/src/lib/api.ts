import axios from 'axios'

const apiBaseUrl = import.meta.env.VITE_API_BASE_URL ?? ''

export const api = axios.create({
  baseURL: apiBaseUrl,
  withCredentials: true,
  withXSRFToken: true,
  timeout: 45000,
  headers: {
    Accept: 'application/json',
    'X-Requested-With': 'XMLHttpRequest',
  },
})

const mutationListeners = new Set<() => void>()

export function onApiMutation(listener: () => void): () => void {
  mutationListeners.add(listener)
  return () => { mutationListeners.delete(listener) }
}

api.interceptors.response.use((response) => {
  if (response.config.method && response.config.method.toLowerCase() !== 'get') {
    mutationListeners.forEach((listener) => listener())
  }
  return response
})

export async function initializeCsrf(): Promise<void> {
  await api.get('/sanctum/csrf-cookie')
}

const GENERIC = 'No fue posible completar la solicitud.'

function statusMessage(status?: number): string | undefined {
  if (status === undefined) return 'No se pudo establecer comunicación con el servidor. Revisa la conexión e inténtalo nuevamente.'
  if (status === 401 || status === 419) return 'La sesión expiró. Vuelve a iniciar sesión.'
  if (status === 403) return 'No tienes permisos para realizar esta operación.'
  if (status === 429) return 'Se realizaron demasiadas solicitudes seguidas. Espera un momento e inténtalo nuevamente.'
  if (status >= 500) return 'El servidor no pudo procesar la solicitud. Inténtalo nuevamente en unos segundos.'
  return undefined
}

export function responseMessage(error: unknown): string {
  if (axios.isAxiosError<{ message?: string; errors?: Record<string, string[]> }>(error)) {
    const status = error.response?.status
    const firstValidationMessage = Object.values(error.response?.data?.errors ?? {})[0]?.[0]
    if (status === 409 || status === 422) return firstValidationMessage ?? error.response?.data?.message ?? GENERIC
    return statusMessage(status) ?? firstValidationMessage ?? error.response?.data?.message ?? GENERIC
  }

  return GENERIC
}

export function operationError(error: unknown, fallback: string): string {
  if (!axios.isAxiosError(error)) return fallback
  const status = error.response?.status
  const known = statusMessage(status)
  if (known) return known
  if (status === 409 || status === 422) {
    const message = responseMessage(error)
    if (message !== GENERIC) return message
  }
  return fallback
}
