import { useCallback, useMemo, useRef, useState } from 'react'
import { ApiError, placeTicket, type ApiTicket, type MarketSelection, type TicketSelectionInput } from '../services/api.ts'
import type { BetSelection, MarketOutcome, ReceiptSelection, SimulationReceipt } from '../types/index.ts'
import { parseCredits, roundCredits } from '../utils/format.ts'

type Phase = 'idle' | 'sending' | 'unconfirmed' | 'conflict'

type Attempt = {
  userId: number
  key: string
  stake: string
  payload: TicketSelectionInput[]
  lines: ReceiptSelection[]
  selections: BetSelection[]
  phase: 'unconfirmed' | 'conflict'
  message: string
}

const MAX_SELECTIONS = 20
const STORAGE_PREFIX = 'betplay:pending-attempt:'
const OTHER_ACCOUNT_MESSAGE = 'Há uma tentativa pendente de outra conta. Ela não será enviada nesta sessão.'
const UNCONFIRMED_MESSAGE = 'Não foi possível confirmar se a aposta foi registrada. Tente novamente; a mesma tentativa será reenviada.'

export function useBetSlip(userId: number | null) {
  const [selections, setSelections] = useState<BetSelection[]>([])
  const [stakeInput, setStakeInputState] = useState('')
  const [error, setError] = useState<string | null>(null)
  const [receipt, setReceipt] = useState<SimulationReceipt | null>(null)
  const [phase, setPhaseState] = useState<Phase>('idle')
  const [seenUserId, setSeenUserId] = useState<number | null | undefined>(undefined)
  const [draftUserId, setDraftUserId] = useState<number | null>(null)
  const phaseRef = useRef<Phase>('idle')
  const attemptRef = useRef<Attempt | null>(null)
  const retiredKeysRef = useRef(new Set<string>())
  const selectionsRef = useRef(selections)
  const stakeRef = useRef(stakeInput)
  const userRef = useRef(userId)

  // A conta, a tentativa e o cupom precisam mudar antes de qualquer resposta pendente.
  /* eslint-disable react-hooks/refs */
  if (userRef.current !== userId) userRef.current = userId

  if (seenUserId !== userId) {
    const previous = seenUserId
    setSeenUserId(userId)
    if (userId !== null) {
      const own = readAttempt(userId)
      if (own) {
        const attempt = toAttempt(own)
        attemptRef.current = attempt
        selectionsRef.current = own.selections
        stakeRef.current = own.stake
        setSelections(own.selections)
        setStakeInputState(own.stake)
        setPhaseState(own.phase)
        phaseRef.current = own.phase
        setReceipt(null)
        setError(own.message)
        setDraftUserId(userId)
      } else {
        const foreignDraft = draftUserId !== null && draftUserId !== userId
        const switchedAccount = typeof previous === 'number' && previous !== userId
        if (foreignDraft || switchedAccount) {
          attemptRef.current = null
          selectionsRef.current = []
          stakeRef.current = ''
          setSelections([])
          setStakeInputState('')
          setPhaseState('idle')
          phaseRef.current = 'idle'
          setReceipt(null)
          setDraftUserId(null)
        }
        const other = findOtherAttempt(userId)
        if (other) setError(OTHER_ACCOUNT_MESSAGE)
        else if (foreignDraft || switchedAccount) setError(null)
      }
    }
  }
  /* eslint-enable react-hooks/refs */

  const totalOdd = useMemo(() => {
    if (selections.length === 0) return 0
    const product = selections.reduce((total, selection) => total * selection.odd, 1)
    return roundCredits(product)
  }, [selections])

  const potentialReturn = useMemo(() => {
    const stake = parseCredits(stakeInput)
    if (stake === null || Number.isNaN(stake) || stake <= 0 || totalOdd <= 0) return null
    return roundCredits(roundCredits(stake) * totalOdd)
  }, [stakeInput, totalOdd])

  const setPhase = useCallback((next: Phase) => {
    phaseRef.current = next
    setPhaseState(next)
  }, [])

  const locked = phase === 'sending' || phase === 'unconfirmed' || phase === 'conflict'

  const setStakeInput = useCallback((value: string) => {
    if (phaseRef.current === 'sending' || phaseRef.current === 'unconfirmed' || phaseRef.current === 'conflict') {
      setError('Confirme ou encerre a tentativa atual antes de alterar o bilhete.')
      return
    }
    stakeRef.current = value
    setStakeInputState(value)
    if (userRef.current !== null) setDraftUserId(userRef.current)
    setError(null)
  }, [])

  const toggle = useCallback((next: BetSelection): string | null => {
    if (phaseRef.current === 'sending' || phaseRef.current === 'unconfirmed' || phaseRef.current === 'conflict') {
      const message = 'Confirme ou encerre a tentativa atual antes de alterar o bilhete.'
      setError(message)
      return message
    }
    const current = selectionsRef.current
    const existing = current.find((item) => item.matchId === next.matchId)
    if (!existing && current.length >= MAX_SELECTIONS) {
      const message = 'O bilhete aceita no máximo 20 seleções.'
      setError(message)
      return message
    }
    const found = current.find((item) => item.matchId === next.matchId)
    const items = !found
      ? [...current, next]
      : found.outcome === next.outcome
        ? current.filter((item) => item.matchId !== next.matchId)
        : current.map((item) => (item.matchId === next.matchId ? next : item))
    selectionsRef.current = items
    setSelections(items)
    if (userRef.current !== null) setDraftUserId(userRef.current)
    setError(null)
    return null
  }, [])

  const remove = useCallback((matchId: string) => {
    if (phaseRef.current === 'sending' || phaseRef.current === 'unconfirmed' || phaseRef.current === 'conflict') {
      setError('Confirme ou encerre a tentativa atual antes de alterar o bilhete.')
      return
    }
    const items = selectionsRef.current.filter((item) => item.matchId !== matchId)
    selectionsRef.current = items
    setSelections(items)
    if (userRef.current !== null) setDraftUserId(userRef.current)
    setError(null)
  }, [])

  const clear = useCallback(() => {
    if (phaseRef.current === 'sending' || phaseRef.current === 'unconfirmed') {
      setError('A tentativa anterior ainda não foi confirmada.')
      return
    }
    const owner = attemptRef.current?.userId
    if (owner !== undefined) removeAttempt(owner)
    attemptRef.current = null
    selectionsRef.current = []
    stakeRef.current = ''
    setPhase('idle')
    setSelections([])
    setStakeInputState('')
    setDraftUserId(null)
    setError(null)
  }, [setPhase])

  const dismissReceipt = useCallback(() => {
    setReceipt(null)
  }, [])

  const submit = useCallback(async (accept: (ticket: ApiTicket) => Promise<string | null>) => {
    if (phaseRef.current === 'sending') return
    const currentUser = userRef.current
    if (currentUser === null) return

    let attempt = attemptRef.current
    if (attempt && attempt.userId !== currentUser) {
      setError(OTHER_ACCOUNT_MESSAGE)
      return
    }
    if (attempt && retiredKeysRef.current.has(attempt.key)) {
      removeAttempt(attempt.userId)
      if (attemptRef.current?.key === attempt.key) attemptRef.current = null
      attempt = null
    }

    if (!attempt) {
      const stored = readAttempt(currentUser)
      if (stored) {
        attempt = toAttempt(stored)
      } else if (findOtherAttempt(currentUser) && selectionsRef.current.length === 0) {
        setError(OTHER_ACCOUNT_MESSAGE)
        return
      } else {
        const created = createAttempt(currentUser, selectionsRef.current, stakeRef.current)
        if ('error' in created) {
          setError(created.error)
          return
        }
        attempt = created
      }
    }

    attemptRef.current = attempt
    writeAttempt(attempt)
    setPhase('sending')
    setError(null)

    try {
      const ticket = await placeTicket(attempt.stake, attempt.payload, attempt.key)
      removeAttempt(attempt.userId)
      const showing = attemptRef.current?.key === attempt.key
      if (userRef.current !== attempt.userId || !showing) {
        if (showing) {
          attemptRef.current = null
          selectionsRef.current = []
          stakeRef.current = ''
          setPhase('idle')
          setSelections([])
          setStakeInputState('')
          setDraftUserId(null)
          setError(null)
        }
        return
      }
      let balance: string | null = null
      try {
        balance = await accept(ticket)
      } catch {
        balance = null
      }
      if (userRef.current !== attempt.userId || attemptRef.current?.key !== attempt.key) return
      setReceipt(receiptFrom(ticket, attempt.lines, balance))
      attemptRef.current = null
      selectionsRef.current = []
      stakeRef.current = ''
      setPhase('idle')
      setSelections([])
      setStakeInputState('')
      setDraftUserId(null)
      setError(null)
    } catch (error) {
      const showing = attemptRef.current?.key === attempt.key
      const sameAccount = userRef.current === attempt.userId && showing

      if (error instanceof ApiError && error.status === 409 && error.quotes.length > 0) {
        retiredKeysRef.current.add(attempt.key)
        const nextSelections = selectionsRef.current.map((selection) => {
          const quote = error.quotes.find(
            (item) => String(item.fixture_id) === selection.matchId && item.selection === selection.outcome,
          )
          if (!quote) return selection
          const odd = Number(quote.odd)
          if (!Number.isFinite(odd) || odd <= 1) return selection
          return {
            ...selection,
            odd,
            bookmaker: quote.bookmaker || selection.bookmaker,
            updatedAt: quote.updated_at || selection.updatedAt,
          }
        })
        removeAttempt(attempt.userId)
        if (attemptRef.current?.key === attempt.key) attemptRef.current = null
        if (sameAccount) {
          selectionsRef.current = nextSelections
          setSelections(nextSelections)
          setPhase('idle')
          setError(error.message)
        }
        return
      }

      if (error instanceof ApiError && error.status === 409) {
        const next = { ...attempt, phase: 'conflict' as const, message: error.message }
        if (attemptRef.current?.key === attempt.key) attemptRef.current = next
        writeAttempt(next)
        if (sameAccount) {
          setPhase('conflict')
          setError(error.message)
        }
        return
      }
      if (!(error instanceof ApiError) || error.uncertain) {
        const message =
          error instanceof ApiError && (error.status === 401 || error.status === 419)
            ? 'Sua sessão expirou. Entre novamente para confirmar esta tentativa.'
            : error instanceof ApiError && error.status !== 0
              ? `${error.message} A mesma tentativa pode ser reenviada.`
              : UNCONFIRMED_MESSAGE
        const next = { ...attempt, phase: 'unconfirmed' as const, message }
        if (attemptRef.current?.key === attempt.key) attemptRef.current = next
        writeAttempt(next)
        if (sameAccount) {
          setPhase('unconfirmed')
          setError(message)
        }
        return
      }
      removeAttempt(attempt.userId)
      if (!showing) return
      attemptRef.current = null
      setPhase('idle')
      setError(userRef.current === attempt.userId || userRef.current === null ? error.message : null)
    }
  }, [setPhase])

  return {
    selections,
    stakeInput,
    setStakeInput,
    error,
    totalOdd,
    potentialReturn,
    receipt,
    submitting: phase === 'sending',
    retrying: phase === 'unconfirmed' || phase === 'conflict',
    locked,
    toggle,
    remove,
    clear,
    submit,
    dismissReceipt,
  }
}

function createAttempt(userId: number, selections: BetSelection[], stakeInput: string): Attempt | { error: string } {
  if (selections.length === 0) return { error: 'Adicione ao menos uma seleção ao bilhete.' }
  if (selections.length > MAX_SELECTIONS) return { error: 'O bilhete aceita no máximo 20 seleções.' }

  const stake = parseCredits(stakeInput)
  if (stake === null) return { error: 'Informe quantos créditos deseja usar.' }
  if (Number.isNaN(stake)) return { error: 'Use um valor válido, como 25 ou 25,50.' }
  if (stake <= 0) return { error: 'O valor precisa ser maior que zero.' }
  if (roundCredits(stake) > 1_000_000) return { error: 'O valor máximo é 1000000.00.' }

  const seen = new Set<number>()
  const payload: TicketSelectionInput[] = []
  const lines: ReceiptSelection[] = []

  for (const selection of selections) {
    const fixtureId = Number(selection.matchId)
    if (!Number.isInteger(fixtureId) || fixtureId < 1) {
      return { error: 'Uma das partidas do bilhete não é válida.' }
    }
    if (seen.has(fixtureId)) return { error: 'O bilhete só pode ter uma seleção por partida.' }
    seen.add(fixtureId)
    if (!isMarketSelection(selection.outcome)) return { error: 'Seleção inválida.' }
    payload.push({
      fixture_id: fixtureId,
      market: 'result',
      selection: selection.outcome,
      odd: selection.odd.toFixed(2),
      line: null,
    })
    lines.push({
      fixtureId,
      matchLabel: selection.matchLabel,
      outcomeLabel: selection.outcomeLabel,
      odd: selection.odd.toFixed(2),
      ...(selection.bookmaker ? { bookmaker: selection.bookmaker } : {}),
    })
  }

  return {
    userId,
    key: createKey(),
    stake: roundCredits(stake).toFixed(2),
    payload,
    lines,
    selections: selections.map((selection) => ({ ...selection })),
    phase: 'unconfirmed',
    message: UNCONFIRMED_MESSAGE,
  }
}

function receiptFrom(ticket: ApiTicket, lines: ReceiptSelection[], balanceAfter: string | null): SimulationReceipt {
  const odds = new Map(ticket.selections.map((selection) => [selection.fixture_id, selection.odd]))
  return {
    ticketId: ticket.id,
    createdAt: ticket.created_at,
    selections: lines.map((line) => ({ ...line, odd: odds.get(line.fixtureId) ?? line.odd })),
    stake: ticket.stake,
    totalOdd: ticket.total_odd,
    potentialReturn: ticket.potential_return,
    balanceAfter,
  }
}

function createKey(): string {
  if (typeof crypto !== 'undefined' && typeof crypto.randomUUID === 'function') {
    return crypto.randomUUID()
  }
  return `bet-${Date.now()}-${Math.random().toString(36).slice(2, 12)}`
}

function isMarketSelection(value: MarketOutcome): value is MarketSelection {
  return value === 'home' || value === 'draw' || value === 'away'
}

function storageKey(userId: number): string {
  return `${STORAGE_PREFIX}${userId}`
}

function writeAttempt(attempt: Attempt): void {
  try {
    sessionStorage.setItem(storageKey(attempt.userId), JSON.stringify(attempt))
  } catch {
    // A tentativa continua na memória desta aba.
  }
}

function removeAttempt(userId: number): void {
  try {
    sessionStorage.removeItem(storageKey(userId))
  } catch {
    // Sem armazenamento, a memória desta aba continua valendo.
  }
}

function readAttempt(userId: number): Attempt | null {
  try {
    const raw = sessionStorage.getItem(storageKey(userId))
    if (!raw) return null
    const parsed = JSON.parse(raw) as unknown
    if (!isAttempt(parsed) || parsed.userId !== userId) {
      sessionStorage.removeItem(storageKey(userId))
      return null
    }
    return parsed
  } catch {
    return null
  }
}

function findOtherAttempt(userId: number): Attempt | null {
  try {
    for (let index = 0; index < sessionStorage.length; index += 1) {
      const key = sessionStorage.key(index)
      if (!key || !key.startsWith(STORAGE_PREFIX)) continue
      const raw = sessionStorage.getItem(key)
      if (!raw) continue
      const parsed = JSON.parse(raw) as unknown
      if (!isAttempt(parsed) || parsed.userId === userId) continue
      return parsed
    }
  } catch {
    return null
  }
  return null
}

function toAttempt(attempt: Attempt): Attempt {
  return {
    ...attempt,
    payload: attempt.payload.map((item) => ({ ...item })),
    lines: attempt.lines.map((item) => ({ ...item })),
    selections: attempt.selections.map((item) => ({ ...item })),
  }
}

function isAttempt(value: unknown): value is Attempt {
  if (!isRecord(value)) return false
  return (
    isInteger(value.userId) &&
    typeof value.key === 'string' &&
    /^[A-Za-z0-9._:-]{1,80}$/.test(value.key) &&
    typeof value.stake === 'string' &&
    /^\d+\.\d{2}$/.test(value.stake) &&
    Array.isArray(value.payload) &&
    value.payload.length > 0 &&
    value.payload.every(isPayloadItem) &&
    Array.isArray(value.lines) &&
    value.lines.every(isLine) &&
    Array.isArray(value.selections) &&
    value.selections.every(isBetSelection) &&
    (value.phase === 'unconfirmed' || value.phase === 'conflict') &&
    typeof value.message === 'string'
  )
}

function isPayloadItem(value: unknown): value is TicketSelectionInput {
  if (!isRecord(value)) return false
  return (
    isInteger(value.fixture_id) &&
    value.fixture_id >= 1 &&
    value.market === 'result' &&
    (value.selection === 'home' || value.selection === 'draw' || value.selection === 'away') &&
    value.line === null
  )
}

function isLine(value: unknown): value is ReceiptSelection {
  if (!isRecord(value)) return false
  return (
    isInteger(value.fixtureId) &&
    typeof value.matchLabel === 'string' &&
    typeof value.outcomeLabel === 'string' &&
    typeof value.odd === 'string'
  )
}

function isBetSelection(value: unknown): value is BetSelection {
  if (!isRecord(value)) return false
  return (
    typeof value.matchId === 'string' &&
    (value.outcome === 'home' || value.outcome === 'draw' || value.outcome === 'away') &&
    typeof value.odd === 'number' &&
    Number.isFinite(value.odd) &&
    typeof value.outcomeLabel === 'string' &&
    typeof value.matchLabel === 'string' &&
    typeof value.competitionName === 'string'
  )
}

function isRecord(value: unknown): value is Record<string, unknown> {
  return typeof value === 'object' && value !== null
}

function isInteger(value: unknown): value is number {
  return typeof value === 'number' && Number.isInteger(value)
}
