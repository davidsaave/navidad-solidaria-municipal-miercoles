import { ClipboardPlus, FileX, Search } from 'lucide-react'
import type { AuthUser } from '../auth/authContextValue'

export const registrationActions = [
  { permission: 'campaign_registrations.create', label: 'Registrar postulaciones', description: 'Completa el alta y obtiene el código de inscripción.', title: 'Nueva postulación', path: '/portal/nueva', Icon: ClipboardPlus },
  { permission: 'campaign_registrations.view', label: 'Consultar estado de postulaciones', description: 'Consulta el estado de sus postulaciones.', title: 'Consultar postulación', path: '/portal/consulta', Icon: Search },
  { permission: 'campaign_registrations.rejection.request', label: 'Solicitar rechazo de postulaciones', description: 'Envía una solicitud para una postulación propia y consulta su estado.', title: 'Solicitar rechazo', path: '/portal/rechazo', Icon: FileX },
]

export function usesRegistrationPortal(user: AuthUser | null) {
  return !!user && !user.roles.includes('Administrador') && user.permissions.length > 0 &&
    user.permissions.every((permission) => registrationActions.some((action) => action.permission === permission))
}

