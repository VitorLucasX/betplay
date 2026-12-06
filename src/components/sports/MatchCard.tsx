import { useEffect, useState } from 'react'
import { OddsButton } from '../betting/OddsButton.tsx'
import {
  MARKET_OUTCOMES,
  OUTCOME_LABEL,
  type LivePhase,
  type MarketOutcome,
  type Match,
  type Team,
} from '../../types/index.ts'
import { formatDateTime, formatKickoffClock, formatKickoffDay } from '../../utils/format.ts'
import { TeamBadge } from './TeamBadge.tsx'

const OUTCOME_MARK: Record<MarketOutcome, string> = {
  home: '1',
  draw: 'X',
  away: '2',
}

type MatchCardProps = {
  match: Match
  competitionName: string
  now: number | null
  selectedOutcome: MarketOutcome | null
  onSelect: (outcome: MarketOutcome) => void
  variant: 'tile' | 'row'
}

export function MatchCard({
  match,
  competitionName,
  now,
  selectedOutcome,
  onSelect,
  variant,
}: MatchCardProps) {
  const kickoffTime = new Date(match.kickoff).getTime()
  const stillAhead = now === null || (Number.isFinite(kickoffTime) && kickoffTime > now)
  const openForSelection = match.market === 'open' && match.odds !== null && match.status === 'upcoming' && stillAhead
  const showMarket = match.status === 'live' || match.status === 'upcoming'
  const when = match.status === 'live' ? null : whenLabel(match)

  const statusLabel = match.market === 'closed' ? 'Fechado' : 'Indisponível'
  const priced = openForSelection && match.odds !== null
  const live = match.status === 'live'
  const goal = useGoalCelebration(match)

  return (
    <article
      id={variant === 'row' ? `partida-${match.id}` : undefined}
      className={
        live
          ? 'border-b border-brand/35 bg-brand/8 px-3 py-1.5 shadow-[inset_3px_0_0_0_var(--color-brand)] last:border-b-0'
          : 'border-b border-line px-3 py-1.5 last:border-b-0 hover:bg-white/3'
      }
      aria-label={`${match.homeTeam.name} contra ${match.awayTeam.name}, ${competitionName}`}
    >
      <div className="flex flex-col gap-1.5 sm:flex-row sm:items-center sm:gap-3">
        <div className="flex min-w-0 flex-1 items-center gap-2.5">
          <div className="w-14 shrink-0 text-center leading-tight">
            {match.status === 'live' ? (
              <LiveClock match={match} />
            ) : (
              <>
                <p className="text-[11px] font-semibold text-paper">{when?.primary}</p>
                <p className="text-[10px] text-muted">{when?.secondary}</p>
              </>
            )}
          </div>
          <div className="min-w-0 flex-1 space-y-0.5">
            <TeamLine team={match.homeTeam} score={shownScore(match, 'home')} goal={goal.home} />
            <TeamLine team={match.awayTeam} score={shownScore(match, 'away')} goal={goal.away} />
            <div className="flex items-center justify-between gap-2 pl-6">
              <p className="truncate text-[10px] leading-none text-muted">{competitionName}</p>
              {showMarket && !priced ? (
                <span className="shrink-0 text-[10px] leading-none text-muted sm:hidden">{statusLabel}</span>
              ) : null}
            </div>
          </div>
        </div>
        {priced && match.odds ? (
          <div
            className="grid grid-cols-3 gap-1 sm:w-48"
            title={`${match.odds.bookmaker} · ${formatDateTime(match.odds.updatedAt)}`}
          >
            {MARKET_OUTCOMES.map((outcome) => (
              <OddsButton
                key={outcome}
                label={OUTCOME_MARK[outcome]}
                description={`${OUTCOME_LABEL[outcome]} em ${match.homeTeam.name} x ${match.awayTeam.name}`}
                odd={match.odds?.[outcome] ?? 0}
                selected={selectedOutcome === outcome}
                onSelect={() => onSelect(outcome)}
              />
            ))}
          </div>
        ) : showMarket ? (
          <p className="hidden text-right text-[11px] text-muted sm:block sm:w-48">{statusLabel}</p>
        ) : null}
      </div>
    </article>
  )
}

function shownScore(match: Match, side: 'home' | 'away'): number | undefined {
  if (match.status !== 'live' && match.status !== 'finished') return undefined
  const value = match.score[side]
  return typeof value === 'number' ? value : undefined
}

const liveClocks = new Map<string, { minute: number; at: number }>()

function LiveClock({ match }: { match: Extract<Match, { status: 'live' }> }) {
  const running = (match.phase === undefined || match.phase === 'play') && match.minute !== undefined
  const [revision, setRevision] = useState(0)

  useEffect(() => {
    if (!running) return
    const timer = window.setInterval(() => setRevision((value) => value + 1), 1000)
    return () => window.clearInterval(timer)
  }, [running, match.id])

  const when = liveWhen(match.id, match.minute, match.phase, match.clockedAt, revision)

  return (
    <>
      <p className="text-[11px] font-semibold text-brand tabular-nums">{when.primary}</p>
      <p className="text-[10px] text-muted">{when.secondary}</p>
    </>
  )
}

function liveWhen(
  matchId: string,
  minute: number | undefined,
  phase: LivePhase | undefined,
  clockedAt: string | undefined,
  revision: number,
): { primary: string; secondary: string } {
  void revision

  if (phase === 'break') {
    return { primary: minute === undefined ? 'intervalo' : `${minute}'`, secondary: 'intervalo' }
  }

  if (phase === 'penalties') return { primary: 'pênaltis', secondary: 'ao vivo' }
  if (phase === 'interrupted') return { primary: 'parado', secondary: 'interrompido' }
  if (minute === undefined) return { primary: 'vivo', secondary: 'ao vivo' }

  const observed = clockedAt === undefined ? Number.NaN : Date.parse(clockedAt)
  const now = Date.now()
  let elapsed = 0

  if (Number.isFinite(observed)) {
    elapsed = Math.max(0, Math.floor((now - observed) / 1000))
  } else {
    let clock = liveClocks.get(matchId)
    const projected = clock === undefined ? -1 : clock.minute + Math.floor((now - clock.at) / 60_000)

    if (clock === undefined || minute > projected) {
      clock = { minute, at: now }
      liveClocks.set(matchId, clock)
    }

    elapsed = Math.floor((now - clock.at) / 1000)
  }

  const total = minute * 60 + elapsed
  const shownMinute = Math.floor(total / 60)
  const shownSecond = String(total % 60).padStart(2, '0')

  return { primary: `${shownMinute}:${shownSecond}`, secondary: 'ao vivo' }
}

function whenLabel(match: Match): { primary: string; secondary: string } {
  if (match.status === 'finished') return { primary: 'fim', secondary: formatKickoffClock(match.kickoff) }
  if (match.status === 'cancelled') return { primary: 'canc.', secondary: formatKickoffClock(match.kickoff) }
  return { primary: formatKickoffDay(match.kickoff), secondary: formatKickoffClock(match.kickoff) }
}

type GoalMark = { home: number; away: number; token: number; homeGoal: boolean; awayGoal: boolean }

const goalScores = new Map<string, GoalMark>()

function useGoalCelebration(match: Match): { home: boolean; away: boolean } {
  const [active, setActive] = useState<{ token: number; home: boolean; away: boolean } | null>(null)
  const home = match.status === 'live' ? match.score.home : null
  const away = match.status === 'live' ? match.score.away : null
  const mark = liveGoalMark(match.id, match.status, home, away)

  useEffect(() => {
    if (mark === undefined || mark.token === 0) return
    let cancelled = false
    const start = window.setTimeout(() => {
      if (cancelled) return
      setActive({ token: mark.token, home: mark.homeGoal, away: mark.awayGoal })
    }, 0)
    const end = window.setTimeout(() => {
      if (cancelled) return
      setActive((current) => (current?.token === mark.token ? null : current))
    }, 3400)
    return () => {
      cancelled = true
      window.clearTimeout(start)
      window.clearTimeout(end)
    }
  }, [mark])

  if (active === null || mark === undefined || active.token !== mark.token) return { home: false, away: false }
  return { home: active.home, away: active.away }
}

function liveGoalMark(
  matchId: string,
  status: Match['status'],
  home: number | null,
  away: number | null,
): GoalMark | undefined {
  if (status !== 'live' || typeof home !== 'number' || typeof away !== 'number') return undefined
  const previous = goalScores.get(matchId)
  if (previous === undefined) {
    const opened = { home, away, token: 0, homeGoal: false, awayGoal: false }
    goalScores.set(matchId, opened)
    return opened
  }
  if (home === previous.home && away === previous.away) return previous
  const homeGoal = home > previous.home
  const awayGoal = away > previous.away
  if (!homeGoal && !awayGoal) {
    previous.home = home
    previous.away = away
    return previous
  }
  const next = { home, away, token: previous.token + 1, homeGoal, awayGoal }
  goalScores.set(matchId, next)
  return next
}

function TeamLine({ team, score, goal = false }: { team: Team; score?: number; goal?: boolean }) {
  return (
    <div className={`flex items-center gap-1.5 ${goal ? 'goal-row' : ''}`}>
      <TeamBadge team={team} size="xs" />
      <span className="min-w-0 flex-1 truncate text-[13px] font-medium">{team.name}</span>
      {goal ? (
        <span className="goal-burst inline-flex shrink-0 items-center gap-1 text-[11px] font-extrabold tracking-wide text-brand uppercase" role="status">
          <SoccerBall />
          Gol!!!
        </span>
      ) : null}
      {score !== undefined ? <span className={`text-[13px] font-semibold tabular-nums ${goal ? 'goal-score' : ''}`}>{score}</span> : null}
    </div>
  )
}

function SoccerBall() {
  return (
    <svg viewBox="0 0 24 24" className="size-3.5" aria-hidden="true">
      <circle cx="12" cy="12" r="8.5" fill="currentColor" opacity="0.18" />
      <circle cx="12" cy="12" r="8.5" fill="none" stroke="currentColor" strokeWidth="1.7" />
      <path d="M12 7.4 14.7 9.3 13.7 12.4h-3.4L9.3 9.3Z" fill="currentColor" />
      <path d="M9.3 9.3 7.2 8.4M14.7 9.3 16.8 8.4M13.7 12.4 15.4 15.1M10.3 12.4 8.6 15.1" fill="none" stroke="currentColor" strokeWidth="1.2" strokeLinecap="round" />
    </svg>
  )
}
