import { createContext, useContext } from 'react'
import type { AuthUser, LoginInput, RegisterInput } from '../services/api.ts'

export type AuthContextValue = {
  user: AuthUser | null
  loading: boolean
  sessionLost: boolean
  login: (input: LoginInput) => Promise<AuthUser>
  register: (input: RegisterInput) => Promise<AuthUser>
  logout: () => Promise<void>
  updateState: (state: string) => Promise<AuthUser>
  updatePassword: (input: {
    currentPassword: string
    password: string
    passwordConfirmation: string
  }) => Promise<AuthUser>
  updateAvatar: (avatar: string | null) => Promise<AuthUser>
  updatePhoto: (photo: File) => Promise<AuthUser>
  acknowledgeSessionLost: () => void
}

export const AuthContext = createContext<AuthContextValue | null>(null)

export function useAuth(): AuthContextValue {
  const value = useContext(AuthContext)
  if (!value) throw new Error('useAuth precisa estar dentro de AuthProvider.')
  return value
}
