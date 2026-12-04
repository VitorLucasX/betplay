import { useCallback, useEffect, useMemo, useRef, useState, type ReactNode } from 'react'
import {
  advanceSession,
  currentSessionGeneration,
  getCurrentUser,
  loginAccount,
  logoutAccount,
  registerAccount,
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

  const acknowledgeSessionLost = useCallback(() => {
    dropSession.current = false
    setSessionLost(false)
  }, [])

  const value = useMemo(
    () => ({ user, loading, sessionLost, login, register, logout, acknowledgeSessionLost }),
    [user, loading, sessionLost, login, register, logout, acknowledgeSessionLost],
  )

  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>
}
