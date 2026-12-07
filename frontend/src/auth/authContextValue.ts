import { createContext } from 'react'

export type AuthUser = {
  id: number
  name: string
  email: string
  is_active: boolean
  roles: string[]
  permissions: string[]
  registration_general_view?: boolean
  registration_general_create?: boolean
}

export type AuthContextValue = {
  user: AuthUser | null
  loading: boolean
  login: (email: string, password: string) => Promise<void>
  logout: () => Promise<void>
  hasPermission: (permission: string) => boolean
}

export const AuthContext = createContext<AuthContextValue | null>(null)
