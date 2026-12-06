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

export type MarketState = 'open' | 'closed' | 'unavailable'

export interface MatchOdds {
  home: number
  draw: number
  away: number
  bookmaker: string
  updatedAt: string
  market: string
  origin: 'prematch'
}

interface MatchBase {
  id: string
  competitionId: string
  homeTeam: Team
  awayTeam: Team
  kickoff: string
  odds: MatchOdds | null
  market: MarketState
}

export interface MatchScore {
  home: number | null
  away: number | null
}

export type LivePhase = 'play' | 'break' | 'penalties' | 'interrupted'

export interface LiveMatch extends MatchBase {
  status: 'live'
  minute?: number
  phase?: LivePhase
  clockedAt?: string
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
  bookmaker?: string
  updatedAt?: string
}

export interface ReceiptSelection {
  fixtureId: number
  matchLabel: string
  outcomeLabel: string
  odd: string
  bookmaker?: string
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
  userId: number
  username: string
  avatar: string | null
  state: string | null
  points: string
  hits: number
  settled: number
  you: boolean
  ranked: {
    tier: number
    patent: string
    division: number | null
    label: string
  } | null
}

export type NavSection = 'home' | 'football' | 'competitions' | 'live' | 'upcoming' | 'ranking' | 'seasons' | 'dashboard' | 'achievements' | 'history' | 'profile' | 'admin'
