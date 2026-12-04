import { OddsButton } from '../betting/OddsButton.tsx'
import {
  MARKET_OUTCOMES,
  OUTCOME_LABEL,
  OUTCOME_SHORT_LABEL,
  type MarketOutcome,
  type Match,
  type Team,
} from '../../types/index.ts'
import { formatKickoff } from '../../utils/format.ts'
import { TeamBadge } from './TeamBadge.tsx'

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
  const openForSelection = match.status === 'upcoming' && stillAhead
  const showOdds = match.status === 'live' || match.status === 'upcoming'
  const odds = (
    <div className="grid grid-cols-3 gap-2">
      {MARKET_OUTCOMES.map((outcome) => (
        <OddsButton
          key={outcome}
          label={OUTCOME_SHORT_LABEL[outcome]}
          description={`${OUTCOME_LABEL[outcome]} em ${match.homeTeam.name} x ${match.awayTeam.name}`}
          odd={match.odds[outcome]}
          selected={selectedOutcome === outcome}
          disabled={!openForSelection}
          onSelect={() => onSelect(outcome)}
        />
      ))}
    </div>
  )

  if (variant === 'row') {
    return (
      <article
        className="flex flex-col gap-4 border-b border-line p-4 last:border-b-0 hover:bg-white/3 sm:flex-row sm:items-center"
        aria-label={`${match.homeTeam.name} contra ${match.awayTeam.name}`}
      >
        <div className="min-w-0 flex-1 space-y-2">
          <TeamLine team={match.homeTeam} score={shownScore(match, 'home')} />
          <TeamLine team={match.awayTeam} score={shownScore(match, 'away')} />
          <StatusLine match={match} competitionName={competitionName} />
        </div>
        {showOdds ? <div className="sm:w-[276px]">{odds}</div> : null}
      </article>
    )
  }

  const frame = 'flex flex-col rounded-2xl border border-line bg-panel p-4'

  return (
    <article className={frame} aria-label={`${match.homeTeam.name} contra ${match.awayTeam.name}`}>
      <StatusLine match={match} competitionName={competitionName} />
      <div className="mt-3 space-y-2">
        <TeamLine team={match.homeTeam} score={shownScore(match, 'home')} featured />
        <TeamLine team={match.awayTeam} score={shownScore(match, 'away')} featured />
      </div>
      {showOdds ? <div className="mt-4">{odds}</div> : null}
    </article>
  )
}

function shownScore(match: Match, side: 'home' | 'away'): number | undefined {
  if (match.status !== 'live' && match.status !== 'finished') return undefined
  const value = match.score[side]
  return typeof value === 'number' ? value : undefined
}

function TeamLine({
  team,
  score,
  featured = false,
}: {
  team: Team
  score?: number
  featured?: boolean
}) {
  return (
    <div className="flex items-center gap-3">
      <TeamBadge team={team} size={featured ? 'md' : 'sm'} />
      <span className="min-w-0 flex-1 text-sm font-semibold">{team.name}</span>
      {score !== undefined ? <span className="text-base font-semibold tabular-nums">{score}</span> : null}
    </div>
  )
}

function StatusLine({ match, competitionName }: { match: Match; competitionName: string }) {
  return (
    <p className="flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-muted">
      <span className="font-medium text-paper/80">{competitionName}</span>
      <span aria-hidden="true">·</span>
      {match.status === 'live' ? (
        <span className="inline-flex items-center gap-1.5 font-semibold text-brand">
          <span className="h-1.5 w-1.5 animate-pulse rounded-full bg-brand" />
          {match.minute === undefined ? 'Ao vivo' : `Ao vivo · ${match.minute} min`}
        </span>
      ) : match.status === 'finished' ? (
        <span className="font-medium text-paper">Encerrada · {formatKickoff(match.kickoff)}</span>
      ) : match.status === 'cancelled' ? (
        <span className="font-medium text-paper">Cancelada · {formatKickoff(match.kickoff)}</span>
      ) : (
        <span className="font-medium text-paper">{formatKickoff(match.kickoff)}</span>
      )}
      {match.status === 'live' || match.status === 'upcoming' ? (
        <>
          <span aria-hidden="true">·</span>
          <span className="rounded-full border border-line px-1.5 py-0.5 text-[10px] tracking-wide uppercase">
            Odds fictícias
          </span>
        </>
      ) : null}
    </p>
  )
}
