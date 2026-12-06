import { useCallback, useEffect, useMemo, useRef, useState, type ReactNode } from 'react'
import {
  advanceSession,
  currentSessionGeneration,
  getCurrentUser,
  loginAccount,
  logoutAccount,
  registerAccount,
  updateAccountAvatar,
  updateAccountPassword,
  updateAccountPhoto,
  updateAccountState,
  setSessionExpiredHandler,
  type AuthUser,
  type LoginInput,
  type RegisterInput,
} from '../services/api.ts'
import { AuthContext } from './useAuth.ts'

export function AuthProvider({ children }: { children: ReactNode }) {
  const [user, setUser] = useState<AuthUser | null>(null)
  const [loading, setLoading] = useState(true)
  const [sessionLost, setSessionLost] = useState(false)
  const dropSession = useRef(false)

  useEffect(() => {
    return setSessionExpiredHandler(() => {
      if (dropSession.current) return
      dropSession.current = true
      setUser(null)
      setSessionLost(true)
    })
  }, [])

  useEffect(() => {
    let active = true
    const startedAt = currentSessionGeneration()

    getCurrentUser()
      .then((next) => {
        if (active && startedAt === currentSessionGeneration()) setUser(next)
      })
      .catch(() => {
        if (active && startedAt === currentSessionGeneration()) setUser(null)
      })
      .finally(() => {
        if (active) setLoading(false)
      })

    return () => {
      active = false
    }
  }, [])

  const login = useCallback(async (input: LoginInput) => {
    const next = await loginAccount(input)
    advanceSession()
    dropSession.current = false
    setSessionLost(false)
    setUser(next)
    return next
  }, [])

  const register = useCallback(async (input: RegisterInput) => {
    const next = await registerAccount(input)
    advanceSession()
    dropSession.current = false
    setSessionLost(false)
    setUser(next)
    return next
  }, [])

  const logout = useCallback(async () => {
    advanceSession()
    await logoutAccount()
    dropSession.current = false
    setSessionLost(false)
    setUser(null)
  }, [])

  const updateState = useCallback(async (state: string) => {
    const next = await updateAccountState(state)
    setUser(next)
    return next
  }, [])

  const updatePassword = useCallback(async (input: {
    currentPassword: string
    password: string
    passwordConfirmation: string
  }) => {
    const next = await updateAccountPassword(input)
    setUser(next)
    return next
  }, [])

  const updateAvatar = useCallback(async (avatar: string | null) => {
    const next = await updateAccountAvatar(avatar)
    setUser(next)
    return next
  }, [])

  const updatePhoto = useCallback(async (photo: File) => {
    const next = await updateAccountPhoto(photo)
    setUser(next)
    return next
  }, [])

  const acknowledgeSessionLost = useCallback(() => {
    dropSession.current = false
    setSessionLost(false)
  }, [])

  const value = useMemo(
    () => ({
      user,
      loading,
      sessionLost,
      login,
      register,
      logout,
      updateState,
      updatePassword,
      updateAvatar,
      updatePhoto,
      acknowledgeSessionLost,
    }),
    [
      user,
      loading,
      sessionLost,
      login,
      register,
      logout,
      updateState,
      updatePassword,
      updateAvatar,
      updatePhoto,
      acknowledgeSessionLost,
    ],
  )

  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>
}
