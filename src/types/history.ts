export type TicketStatus = 'pendente' | 'ganho' | 'perdido' | 'anulado' | 'cancelado'

export const TICKET_STATUSES: readonly TicketStatus[] = [
  'pendente',
  'ganho',
  'perdido',
  'anulado',
  'cancelado',
]

export const TICKET_STATUS_LABEL: Record<TicketStatus, string> = {
  pendente: 'Pendente',
  ganho: 'Ganho',
  perdido: 'Perdido',
  anulado: 'Anulado',
  cancelado: 'Cancelado',
}

export interface HistorySelection {
  id: number
  fixtureId: number
  homeTeamName: string
  awayTeamName: string
  competitionName: string
  market: string
  bookmakerName: string | null
  odd: string
  status: TicketStatus
  result: string | null
  kickoff: string | null
}

export interface SimulationRecord {
  ticketId: number
  createdAt: string | null
  selections: HistorySelection[]
  totalOdd: string
  stake: string
  potentialReturn: string
  status: TicketStatus
  settledAt: string | null
  cancelledAt: string | null
}
