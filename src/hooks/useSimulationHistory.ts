import { useCallback, useEffect, useRef, useState } from 'react'
import { OUTCOME_LABEL } from '../types/index.ts'
import type { HistorySelection, SimulationRecord, TicketStatus } from '../types/history.ts'
import {
  ApiError,
  getTickets,
  getWalletEntries,
  type ApiTicket,
  type ApiTicketSelection,
  type WalletMovement,
} from '../services/api.ts'

type HistoryStatus = 'guest' | 'loading' | 'ready' | 'error'

export function useSimulationHistory(userId: number | null) {
  const [records, setRecords] = useState<SimulationRecord[]>([])
  const [entries, setEntries] = useState<WalletMovement[]>([])
  const [status, setStatus] = useState<HistoryStatus>(userId === null ? 'guest' : 'loading')
  const [error, setError] = useState<string | null>(null)
  const [entriesError, setEntriesError] = useState<string | null>(null)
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
    setRecords([])
    setEntries([])
    setStatus(userId === null ? 'guest' : 'loading')
    setError(null)
    setEntriesError(null)
  }

  const upsert = useCallback((ticket: ApiTicket, ownerId: number) => {
    if (userRef.current !== ownerId) return
    const record = toRecord(ticket)
    setRecords((current) => [record, ...current.filter((item) => item.ticketId !== record.ticketId)])
    setStatus('ready')
    setError(null)
  }, [])

  const reload = useCallback(async () => {
    const currentUser = userRef.current
    if (currentUser === null) return

    const token = ++seq.current
    const [ticketsResult, entriesResult] = await Promise.allSettled([getTickets(), getWalletEntries()])
    if (token !== seq.current || userRef.current !== currentUser) return

    if (ticketsResult.status === 'fulfilled') {
      setRecords(ticketsResult.value.map(toRecord))
      setError(null)
      setStatus('ready')
    } else if (isSessionFailure(ticketsResult.reason)) {
      setRecords([])
      setEntries([])
      setStatus('guest')
      setError(null)
      setEntriesError(null)
      return
    } else {
      setStatus('error')
      setError(messageFrom(ticketsResult.reason))
    }

    if (entriesResult.status === 'fulfilled') {
      setEntries(entriesResult.value)
      setEntriesError(null)
    } else if (!isSessionFailure(entriesResult.reason)) {
      setEntriesError(messageFrom(entriesResult.reason))
    }
  }, [])

  useEffect(() => {
    if (userId === null) return

    const token = ++seq.current
    const currentUser = userId
    void Promise.allSettled([getTickets(), getWalletEntries()]).then((results) => {
      if (token !== seq.current || userRef.current !== currentUser) return
      const [ticketsResult, entriesResult] = results
      if (!ticketsResult || !entriesResult) return

      if (ticketsResult.status === 'fulfilled') {
        setRecords(ticketsResult.value.map(toRecord))
        setError(null)
        setStatus('ready')
      } else if (isSessionFailure(ticketsResult.reason)) {
        setRecords([])
        setEntries([])
        setStatus('guest')
        setError(null)
        setEntriesError(null)
        return
      } else {
        setStatus('error')
        setError(messageFrom(ticketsResult.reason))
      }

      if (entriesResult.status === 'fulfilled') {
        setEntries(entriesResult.value)
        setEntriesError(null)
      } else if (!isSessionFailure(entriesResult.reason)) {
        setEntriesError(messageFrom(entriesResult.reason))
      }
    })
  }, [userId])

  return { records, entries, status, error, entriesError, reload, upsert }
}

function toRecord(ticket: ApiTicket): SimulationRecord {
  return {
    ticketId: ticket.id,
    createdAt: ticket.created_at,
    selections: ticket.selections.map(toSelection),
    totalOdd: ticket.total_odd,
    stake: ticket.stake,
    potentialReturn: ticket.potential_return,
    status: ticket.status,
    settledAt: ticket.settled_at,
    cancelledAt: ticket.cancelled_at,
  }
}

function toSelection(selection: ApiTicketSelection): HistorySelection {
  return {
    id: selection.id,
    fixtureId: selection.fixture_id,
    homeTeamName: selection.home_team,
    awayTeamName: selection.away_team,
    competitionName: selection.competition.name,
    market: OUTCOME_LABEL[selection.selection],
    bookmakerName: selection.bookmaker_name ?? null,
    odd: selection.odd,
    status: selection.status satisfies TicketStatus,
    result: selection.result,
    kickoff: selection.kickoff,
  }
}

function isSessionFailure(error: unknown): boolean {
  return error instanceof ApiError && (error.status === 401 || error.status === 419)
}

function messageFrom(error: unknown): string {
  return error instanceof Error ? error.message : 'Não foi possível consultar a conta.'
}
