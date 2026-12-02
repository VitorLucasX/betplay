import type { MarketOutcome, Match } from '../../types/index.ts'
import { MatchCard } from './MatchCard.tsx'
import { SectionHeading } from './SectionHeading.tsx'

type MatchListProps = {
  title: string
  kicker?: string
  matches: Match[]
  competitionName: (competitionId: string) => string
  selectedOutcome: (matchId: string) => MarketOutcome | null
  onSelect: (match: Match, outcome: MarketOutcome) => void
}

export function MatchList({
  title,
  kicker = 'Quadro',
  matches,
  competitionName,
  selectedOutcome,
  onSelect,
}: MatchListProps) {
  return (
    <section>
      <SectionHeading
        kicker={kicker}
        title={title}
        aside={matches.length === 1 ? '1 partida fictícia' : `${matches.length} partidas fictícias`}
      />
      {matches.length === 0 ? (
        <p className="rounded-2xl border border-dashed border-line px-4 py-10 text-center text-sm text-muted">
          Nenhuma partida fictícia encontrada para os filtros atuais.
        </p>
      ) : (
        <div className="overflow-hidden rounded-2xl border border-line bg-graphite">
          {matches.map((match) => (
            <MatchCard
              key={match.id}
              match={match}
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
