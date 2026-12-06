import type { MarketOutcome, Match } from '../../types/index.ts'
import { MatchCard } from './MatchCard.tsx'
import { SectionHeading } from './SectionHeading.tsx'

type UpcomingMatchesProps = {
  matches: Match[]
  now: number | null
  hideWhenEmpty?: boolean
  competitionName: (competitionId: string) => string
  selectedOutcome: (matchId: string) => MarketOutcome | null
  onSelect: (match: Match, outcome: MarketOutcome) => void
}

export function UpcomingMatches({
  matches,
  now,
  hideWhenEmpty = false,
  competitionName,
  selectedOutcome,
  onSelect,
}: UpcomingMatchesProps) {
  if (matches.length === 0 && hideWhenEmpty) return null

  return (
    <section>
      <SectionHeading kicker="Agenda" title="Próximos jogos" aside="Cotações pré-jogo" />
      {matches.length === 0 ? (
        <p className="rounded-2xl border border-dashed border-line px-4 py-10 text-center text-sm text-muted">
          Nenhum jogo futuro com os filtros atuais.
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
              variant="tile"
            />
          ))}
        </div>
      )}
    </section>
  )
}
