import type { MarketOutcome, Match } from '../../types/index.ts'
import { MatchCard } from './MatchCard.tsx'
import { SectionHeading } from './SectionHeading.tsx'

type MatchListProps = {
  title: string
  kicker?: string
  matches: Match[]
  now: number | null
  competitionName: (competitionId: string) => string
  selectedOutcome: (matchId: string) => MarketOutcome | null
  onSelect: (match: Match, outcome: MarketOutcome) => void
}

export function MatchList({
  title,
  kicker = 'Quadro',
  matches,
  now,
  competitionName,
  selectedOutcome,
  onSelect,
}: MatchListProps) {
  return (
    <section>
      <SectionHeading
        kicker={kicker}
        title={title}
        aside={matches.length === 1 ? '1 partida' : `${matches.length} partidas`}
      />
      {matches.length === 0 ? (
        <p className="rounded-2xl border border-dashed border-line px-4 py-10 text-center text-sm text-muted">
          Não há partidas ao vivo ou futuras para os filtros atuais.
        </p>
      ) : (
        <div className="overflow-hidden rounded-2xl border border-line bg-graphite">
          {matches.map((match) => (
            <MatchCard
              key={match.id}
              match={match}
              now={now}
              competitionName={competitionName(match.competitionId)}
              selectedOutcome={selectedOutcome(match.id)}
              onSelect={(outcome) => onSelect(match, outcome)}
              variant="row"
            />
          ))}
        </div>
      )}
    </section>
  )
}
