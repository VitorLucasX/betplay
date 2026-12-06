import type { MarketOutcome, Match } from '../../types/index.ts'
import { MatchCard } from './MatchCard.tsx'
import { SectionHeading } from './SectionHeading.tsx'

type LiveHighlightsProps = {
  matches: Match[]
  now: number | null
  hideWhenEmpty?: boolean
  kicker?: string
  title?: string
  competitionName: (competitionId: string) => string
  selectedOutcome: (matchId: string) => MarketOutcome | null
  onSelect: (match: Match, outcome: MarketOutcome) => void
}

export function LiveHighlights({
  matches,
  now,
  hideWhenEmpty = false,
  kicker = 'Destaque',
  title = 'Ao vivo',
  competitionName,
  selectedOutcome,
  onSelect,
}: LiveHighlightsProps) {
  if (matches.length === 0 && hideWhenEmpty) return null

  return (
    <section>
      <SectionHeading kicker={kicker} title={title} aside="Sem aposta ao vivo" />
      {matches.length === 0 ? (
        <p className="rounded-2xl border border-dashed border-line px-4 py-10 text-center text-sm text-muted">
          Nenhuma partida ao vivo no momento.
        </p>
      ) : (
        <div className="overflow-hidden rounded-2xl border-2 border-brand bg-graphite shadow-[0_0_28px_-16px] shadow-brand">
          {matches.map((match) => (
            <MatchCard
              key={match.id}
              match={match}
              now={now}
              competitionName={competitionName(match.competitionId)}
              selectedOutcome={selectedOutcome(match.id)}
              onSelect={(outcome) => onSelect(match, outcome)}
              variant="tile"
            />
          ))}
        </div>
      )}
    </section>
  )
}
