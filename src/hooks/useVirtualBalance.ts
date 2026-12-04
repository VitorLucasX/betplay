import { useCallback, useEffect, useRef, useState } from 'react'
import { ApiError, getWallet } from '../services/api.ts'

export type AccountBalance =
  | { state: 'guest' }
  | { state: 'loading' }
  | { state: 'ready'; balance: string; userId: number }
  | { state: 'stale'; balance: string; userId: number }
  | { state: 'error' }

export function useVirtualBalance(userId: number | null) {
  const [view, setView] = useState<AccountBalance>(userId === null ? { state: 'guest' } : { state: 'loading' })
  const [loadedUserId, setLoadedUserId] = useState(userId)
  const userRef = useRef(userId)
  const seq = useRef(0)

  // Invalida a consulta anterior no mesmo render em que a conta muda.
  /* eslint-disable react-hooks/refs */
  if (userRef.current !== userId) {
    userRef.current = userId
    seq.current += 1
  }
  /* eslint-enable react-hooks/refs */

  if (userId !== loadedUserId) {
    setLoadedUserId(userId)
    setView(userId === null ? { state: 'guest' } : { state: 'loading' })
  }

  const reload = useCallback(async (): Promise<string | null> => {
    const currentUser = userRef.current
    if (currentUser === null) return null

    const token = ++seq.current

    try {
      const wallet = await getWallet()
      if (token !== seq.current || userRef.current !== currentUser) return null
      setView({ state: 'ready', balance: wallet.balance, userId: currentUser })
      return wallet.balance
    } catch (error) {
      if (token !== seq.current || userRef.current !== currentUser) return null
      if (error instanceof ApiError && (error.status === 401 || error.status === 419)) {
        setView({ state: 'guest' })
        return null
      }
      setView((current) =>
        (current.state === 'ready' || current.state === 'stale') && current.userId === currentUser
          ? { state: 'stale', balance: current.balance, userId: currentUser }
          : { state: 'error' },
      )
      return null
    }
  }, [])

  useEffect(() => {
    if (userId === null) return

    const token = ++seq.current
    const currentUser = userId
    void getWallet().then(
      (wallet) => {
        if (token !== seq.current || userRef.current !== currentUser) return
        setView({ state: 'ready', balance: wallet.balance, userId: currentUser })
      },
      (error: unknown) => {
        if (token !== seq.current || userRef.current !== currentUser) return
        if (error instanceof ApiError && (error.status === 401 || error.status === 419)) {
          setView({ state: 'guest' })
          return
        }
        setView((current) =>
          (current.state === 'ready' || current.state === 'stale') && current.userId === currentUser
            ? { state: 'stale', balance: current.balance, userId: currentUser }
            : { state: 'error' },
        )
      },
    )
  }, [userId])

  return { view, reload }
}
