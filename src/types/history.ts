export type SimulationStatus = 'Pendente'

export interface HistorySelection {
  matchId: string
  homeTeamName: string
  awayTeamName: string
  competitionName: string
  market: string
  odd: number
}

export interface SimulationRecord {
  id: string
  createdAt: string
  selections: HistorySelection[]
  totalOdd: number
  stake: number
  potentialReturn: number
  status: SimulationStatus
}
