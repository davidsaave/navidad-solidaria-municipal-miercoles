import axios from 'axios'

export type DocumentType = 'rut' | 'ipe'

export const documentLabels: Record<DocumentType, string> = { rut: 'RUT', ipe: 'IPE' }

export const MIN_JUSTIFICATION = 15

// Formato visual del RUT (12.345.678-5); el backend valida el dígito verificador.
export function formatRut(value: string) {
  const clean = value.replace(/[^0-9kK]/g, '').toUpperCase().slice(0, 9)
  if (clean.length < 2) return clean
  const body = clean.slice(0, -1).replace(/\B(?=(\d{3})+(?!\d))/g, '.')
  return `${body}-${clean.slice(-1)}`
}

export function documentPayload(type: DocumentType, number: string) {
  const value = number.trim()
  return value ? { document_type: type, document_number: value } : { document_type: null, document_number: null }
}

/** Respuesta 409 del backend cuando el menor ya está registrado (CR-05). */
export function duplicateConflict(error: unknown): { code: string; message: string; data?: unknown[] } | null {
  if (!axios.isAxiosError<{ code?: string; message?: string; data?: unknown[] }>(error) || error.response?.status !== 409) return null
  const code = error.response.data?.code
  if (code !== 'DUPLICATE_REVIEW_REQUIRED' && code !== 'DUPLICATE_JUSTIFICATION_REQUIRED') return null
  return { code, message: error.response.data?.message ?? '', data: error.response.data?.data }
}
