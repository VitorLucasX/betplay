import type { SimulationReceipt } from '../types/index.ts'
import type { HistorySelection, SimulationRecord } from '../types/history.ts'
import { roundCredits } from '../utils/format.ts'

const BALANCE_KEY = 'betplay:balance'
const HISTORY_KEY = 'betplay:history'
const MAX_BALANCE = 1_000_000

export function readBalance(fallback: number): number {
  try {
    const raw = localStorage.getItem(BALANCE_KEY)
    if (raw === null) return fallback
    const parsed = JSON.parse(raw) as unknown
    if (!isBalance(parsed)) return fallback
    return roundCredits(parsed)
  } catch {
    return fallback
  }
}

export function writeBalance(amount: number): void {
  try {
    localStorage.setItem(BALANCE_KEY, JSON.stringify(roundCredits(amount)))
  } catch {
    // O navegador pode recusar a gravação. A sessão segue com o valor em memória.
  }
}

export function readHistory(): SimulationRecord[] {
  try {
    const raw = localStorage.getItem(HISTORY_KEY)
    if (raw === null) return []
    const parsed = JSON.parse(raw) as unknown
    if (!Array.isArray(parsed)) return []

    const seen = new Set<string>()
    const records: SimulationRecord[] = []
    for (const item of parsed) {
      if (!isSimulationRecord(item) || seen.has(item.id)) continue
      seen.add(item.id)
      records.push(item)
    }
    return records
  } catch {
    return []
  }
}

export function writeHistory(records: SimulationRecord[]): void {
  try {
    localStorage.setItem(HISTORY_KEY, JSON.stringify(records))
  } catch {
    // Mantém a lista na memória mesmo se o armazenamento local falhar.
  }
}

export function createSimulationRecord(receipt: SimulationReceipt): SimulationRecord {
  return {
    id: createId(),
    createdAt: receipt.createdAt,
    selections: receipt.selections.map((selection) => {
      const teams = splitTeams(selection.matchLabel)
      return {
        matchId: selection.matchId,
        homeTeamName: teams.home,
        awayTeamName: teams.away,
        competitionName: selection.competitionName,
        market: selection.outcomeLabel,
        odd: selection.odd,
      }
    }),
    totalOdd: receipt.totalOdd,
    stake: receipt.stake,
    potentialReturn: receipt.potentialReturn,
    status: 'Pendente',
  }
}

function createId(): string {
  if (typeof crypto !== 'undefined' && typeof crypto.randomUUID === 'function') {
    return crypto.randomUUID()
  }
  return `sim-${Date.now()}-${Math.random().toString(36).slice(2, 10)}`
}

function splitTeams(label: string): { home: string; away: string } {
  const separator = ' x '
  const index = label.indexOf(separator)
  if (index <= 0) return { home: label || 'Time', away: 'Time' }
  const away = label.slice(index + separator.length)
  if (!away) return { home: label, away: 'Time' }
  return { home: label.slice(0, index), away }
}

function isBalance(value: unknown): value is number {
  return typeof value === 'number' && Number.isFinite(value) && value >= 0 && value <= MAX_BALANCE
}

function isRecord(value: unknown): value is Record<string, unknown> {
  return typeof value === 'object' && value !== null && !Array.isArray(value)
}

function isNonEmptyString(value: unknown): value is string {
  return typeof value === 'string' && value.trim().length > 0
}

function isPositive(value: unknown): value is number {
  return typeof value === 'number' && Number.isFinite(value) && value > 0
}

function isNonNegative(value: unknown): value is number {
  return typeof value === 'number' && Number.isFinite(value) && value >= 0
}

function isSelection(value: unknown): value is HistorySelection {
  if (!isRecord(value)) return false
  return (
    isNonEmptyString(value.matchId) &&
    isNonEmptyString(value.homeTeamName) &&
    isNonEmptyString(value.awayTeamName) &&
    isNonEmptyString(value.competitionName) &&
    isNonEmptyString(value.market) &&
    isPositive(value.odd)
  )
}

function isSimulationRecord(value: unknown): value is SimulationRecord {
  if (!isRecord(value)) return false
  if (!isNonEmptyString(value.id)) return false
  if (!isNonEmptyString(value.createdAt) || Number.isNaN(new Date(value.createdAt).getTime())) return false
  if (!Array.isArray(value.selections) || value.selections.length === 0 || !value.selections.every(isSelection)) {
    return false
  }
  return (
    isPositive(value.totalOdd) &&
    isPositive(value.stake) &&
    isNonNegative(value.potentialReturn) &&
    value.status === 'Pendente'
  )
}
