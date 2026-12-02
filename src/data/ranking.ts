import type { RankingRow } from '../types/index.ts'
import { teams } from './teams.ts'

/** Classificação demonstrativa. Não acompanha os placares fictícios da tela. */
export const ranking: RankingRow[] = [
  { position: 1, team: teams.aurora, played: 12, wins: 8, draws: 3, losses: 1, goalsFor: 22, goalsAgainst: 9 },
  { position: 2, team: teams.oceano, played: 12, wins: 8, draws: 2, losses: 2, goalsFor: 19, goalsAgainst: 10 },
  { position: 3, team: teams.sol, played: 12, wins: 7, draws: 3, losses: 2, goalsFor: 18, goalsAgainst: 11 },
  { position: 4, team: teams.imperio, played: 12, wins: 6, draws: 4, losses: 2, goalsFor: 16, goalsAgainst: 12 },
  { position: 5, team: teams.minas, played: 12, wins: 6, draws: 3, losses: 3, goalsFor: 20, goalsAgainst: 14 },
  { position: 6, team: teams.leao, played: 12, wins: 5, draws: 4, losses: 3, goalsFor: 15, goalsAgainst: 13 },
  { position: 7, team: teams.estrela, played: 12, wins: 5, draws: 3, losses: 4, goalsFor: 14, goalsAgainst: 14 },
  { position: 8, team: teams.trilhos, played: 12, wins: 4, draws: 4, losses: 4, goalsFor: 13, goalsAgainst: 15 },
  { position: 9, team: teams.dunas, played: 12, wins: 4, draws: 2, losses: 6, goalsFor: 12, goalsAgainst: 16 },
  { position: 10, team: teams.mare, played: 12, wins: 3, draws: 4, losses: 5, goalsFor: 11, goalsAgainst: 15 },
  { position: 11, team: teams.barragem, played: 12, wins: 2, draws: 3, losses: 7, goalsFor: 10, goalsAgainst: 18 },
  { position: 12, team: teams.pioneiros, played: 12, wins: 1, draws: 3, losses: 8, goalsFor: 8, goalsAgainst: 21 },
]
