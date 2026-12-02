import type { MatchOdds } from '../types/index.ts'

/** Odds demonstrativas. Não representam cotações reais. */
export const oddsByMatchId = {
  'live-aurora-imperio': { home: 1.72, draw: 3.45, away: 5.2 },
  'live-sol-leao': { home: 2.85, draw: 2.7, away: 2.9 },
  'live-trilhos-oceano': { home: 2.55, draw: 3.05, away: 2.8 },
  'live-minas-barragem': { home: 1.22, draw: 5.8, away: 9.4 },
  'next-dunas-estrela': { home: 2.4, draw: 3.15, away: 2.95 },
  'next-mare-pioneiros': { home: 1.95, draw: 3.3, away: 3.9 },
  'next-leao-aurora': { home: 3.6, draw: 3.4, away: 2 },
  'next-oceano-sol': { home: 2.15, draw: 3.2, away: 3.4 },
  'next-imperio-minas': { home: 2.7, draw: 3.1, away: 2.65 },
  'next-barragem-trilhos': { home: 2.85, draw: 3.05, away: 2.55 },
  'next-estrela-mare': { home: 2.25, draw: 3.15, away: 3.25 },
  'next-pioneiros-dunas': { home: 4.4, draw: 3.5, away: 1.78 },
} satisfies Record<string, MatchOdds>

export type DemoMatchId = keyof typeof oddsByMatchId

export function oddsFor(matchId: DemoMatchId): MatchOdds {
  return oddsByMatchId[matchId]
}
