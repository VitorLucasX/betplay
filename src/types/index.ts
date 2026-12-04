export interface Team {
  id: string
  name: string
  shortName: string
  abbreviation: string
  primary: string
  secondary: string
  crest?: string
}

export interface Competition {
  id: string
  name: string
  region: string
}

export interface MatchOdds {
  home: number
  draw: number
  away: number
}

interface MatchBase {
  id: string
  competitionId: string
  homeTeam: Team
  awayTeam: Team
  kickoff: string
  odds: MatchOdds
  fictional: true
}

export interface MatchScore {
  home: number | null
  away: number | null
}

export interface LiveMatch extends MatchBase {
  status: 'live'
  minute?: number
  score: MatchScore
}

export interface UpcomingMatch extends MatchBase {
  status: 'upcoming'
}

export interface FinishedMatch extends MatchBase {
  status: 'finished'
  score: MatchScore
}

export interface CancelledMatch extends MatchBase {
  status: 'cancelled'
}

export type Match = LiveMatch | UpcomingMatch | FinishedMatch | CancelledMatch

export type MarketOutcome = 'home' | 'draw' | 'away'

export const MARKET_OUTCOMES: readonly MarketOutcome[] = ['home', 'draw', 'away']

export const OUTCOME_SHORT_LABEL: Record<MarketOutcome, string> = {
  home: 'Mandante',
  draw: 'Empate',
  away: 'Visitante',
}

export const OUTCOME_LABEL: Record<MarketOutcome, string> = {
  home: 'Vitória do mandante',
  draw: 'Empate',
  away: 'Vitória do visitante',
}

export interface BetSelection {
  matchId: string
  outcome: MarketOutcome
  odd: number
  outcomeLabel: string
  matchLabel: string
  competitionName: string
}

export interface ReceiptSelection {
  fixtureId: number
  matchLabel: string
  outcomeLabel: string
  odd: string
}

export interface SimulationReceipt {
  ticketId: number
  createdAt: string | null
  selections: ReceiptSelection[]
  stake: string
  totalOdd: string
  potentialReturn: string
  balanceAfter: string | null
}

export interface RankingRow {
  position: number
  team: Team
  played: number
  wins: number
  draws: number
  losses: number
  goalsFor: number
  goalsAgainst: number
}

export type NavSection = 'home' | 'football' | 'competitions' | 'live' | 'upcoming' | 'ranking' | 'history'
