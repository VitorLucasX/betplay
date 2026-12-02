import type { LiveMatch, Match, Team, UpcomingMatch } from '../types/index.ts'
import { competitionIds } from './competitions.ts'
import { oddsFor, type DemoMatchId } from './odds.ts'
import { teams } from './teams.ts'

/** Partidas demonstrativas. Nenhuma delas representa um jogo real. */
export const matches: Match[] = [
  live('live-aurora-imperio', competitionIds.nacional, teams.aurora, teams.imperio, '2026-12-02T16:00:00-03:00', 67, 1, 0),
  live('live-sol-leao', competitionIds.capitais, teams.sol, teams.leao, '2026-12-02T15:20:00-03:00', 81, 2, 2),
  live('live-trilhos-oceano', competitionIds.cerrado, teams.trilhos, teams.oceano, '2026-12-02T17:40:00-03:00', 34, 0, 1),
  live('live-minas-barragem', competitionIds.litoral, teams.minas, teams.barragem, '2026-12-02T16:10:00-03:00', 72, 3, 1),
  upcoming('next-mare-pioneiros', competitionIds.capitais, teams.mare, teams.pioneiros, '2026-12-02T20:30:00-03:00'),
  upcoming('next-dunas-estrela', competitionIds.nacional, teams.dunas, teams.estrela, '2026-12-02T22:00:00-03:00'),
  upcoming('next-leao-aurora', competitionIds.cerrado, teams.leao, teams.aurora, '2026-12-03T16:00:00-03:00'),
  upcoming('next-oceano-sol', competitionIds.litoral, teams.oceano, teams.sol, '2026-12-03T18:45:00-03:00'),
  upcoming('next-imperio-minas', competitionIds.nacional, teams.imperio, teams.minas, '2026-12-04T20:00:00-03:00'),
  upcoming('next-barragem-trilhos', competitionIds.capitais, teams.barragem, teams.trilhos, '2026-12-04T16:00:00-03:00'),
  upcoming('next-estrela-mare', competitionIds.cerrado, teams.estrela, teams.mare, '2026-12-05T19:00:00-03:00'),
  upcoming('next-pioneiros-dunas', competitionIds.litoral, teams.pioneiros, teams.dunas, '2026-12-06T11:00:00-03:00'),
]

export function matchSearchText(match: Match, competitionName: string): string {
  return [
    match.homeTeam.name,
    match.awayTeam.name,
    match.homeTeam.shortName,
    match.awayTeam.shortName,
    match.homeTeam.abbreviation,
    match.awayTeam.abbreviation,
    competitionName,
  ].join(' ')
}

function live(
  id: DemoMatchId,
  competitionId: string,
  homeTeam: Team,
  awayTeam: Team,
  kickoff: string,
  minute: number,
  homeGoals: number,
  awayGoals: number,
): LiveMatch {
  return {
    id,
    competitionId,
    homeTeam,
    awayTeam,
    kickoff,
    minute,
    score: { home: homeGoals, away: awayGoals },
    odds: oddsFor(id),
    status: 'live',
    fictional: true,
  }
}

function upcoming(
  id: DemoMatchId,
  competitionId: string,
  homeTeam: Team,
  awayTeam: Team,
  kickoff: string,
): UpcomingMatch {
  return {
    id,
    competitionId,
    homeTeam,
    awayTeam,
    kickoff,
    odds: oddsFor(id),
    status: 'upcoming',
    fictional: true,
  }
}
