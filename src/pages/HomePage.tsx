import { useMemo } from 'react'
import { Info } from 'lucide-react'
import { HistoryBoard } from '../components/history/HistoryBoard.tsx'
import { CompetitionFilters } from '../components/sports/CompetitionFilters.tsx'
import { LiveHighlights } from '../components/sports/LiveHighlights.tsx'
import { MatchList } from '../components/sports/MatchList.tsx'
import { RankingBoard } from '../components/sports/RankingBoard.tsx'
import { UpcomingMatches } from '../components/sports/UpcomingMatches.tsx'
import { competitionById, competitions } from '../data/competitions.ts'
import { matchSearchText, matches } from '../data/matches.ts'
import { navItems, sectionDescriptions } from '../data/navigation.ts'
import { ranking } from '../data/ranking.ts'
import type { SimulationRecord } from '../types/history.ts'
import {
  OUTCOME_LABEL,
  type BetSelection,
  type MarketOutcome,
  type Match,
  type NavSection,
} from '../types/index.ts'

type HomePageProps = {
  section: NavSection
  query: string
  competitionId: string
  onCompetitionChange: (id: string) => void
  selections: BetSelection[]
  onToggle: (selection: BetSelection) => void
  history: SimulationRecord[]
  onClearHistory: () => void
}

export function HomePage({
  section,
  query,
  competitionId,
  onCompetitionChange,
  selections,
  onToggle,
  history,
  onClearHistory,
}: HomePageProps) {
  const title = navItems.find((item) => item.id === section)?.label ?? 'Início'

  const pool = useMemo(() => {
    const normalized = query.trim().toLocaleLowerCase('pt-BR')
    return matches.filter((match) => {
      if (section === 'live' && match.status !== 'live') return false
      if (section === 'upcoming' && match.status !== 'upcoming') return false
      if (!normalized) return true
      const name = competitionById(match.competitionId)?.name ?? ''
      return matchSearchText(match, name).toLocaleLowerCase('pt-BR').includes(normalized)
    })
  }, [query, section])

  const counts = useMemo(() => {
    const map: Record<string, number> = {}
    for (const match of pool) {
      map[match.competitionId] = (map[match.competitionId] ?? 0) + 1
    }
    return map
  }, [pool])

  const visible = useMemo(
    () => pool.filter((match) => competitionId === 'all' || match.competitionId === competitionId),
    [pool, competitionId],
  )

  const liveMatches = visible.filter((match) => match.status === 'live')
  const upcomingMatches = visible.filter((match) => match.status === 'upcoming')
  const upcomingPreview = section === 'home' ? upcomingMatches.slice(0, 4) : upcomingMatches

  const visibleRanking = useMemo(() => {
    const normalized = query.trim().toLocaleLowerCase('pt-BR')
    if (!normalized) return ranking
    return ranking.filter((row) =>
      `${row.team.name} ${row.team.shortName} ${row.team.abbreviation}`
        .toLocaleLowerCase('pt-BR')
        .includes(normalized),
    )
  }, [query])

  const groups = competitions
    .map((competition) => ({
      competition,
      matches: visible.filter((match) => match.competitionId === competition.id),
    }))
    .filter((group) => group.matches.length > 0)

  function selectedOutcome(matchId: string): MarketOutcome | null {
    return selections.find((item) => item.matchId === matchId)?.outcome ?? null
  }

  function selectOutcome(match: Match, outcome: MarketOutcome) {
    onToggle({
      matchId: match.id,
      outcome,
      odd: match.odds[outcome],
      outcomeLabel: OUTCOME_LABEL[outcome],
      matchLabel: `${match.homeTeam.name} x ${match.awayTeam.name}`,
      competitionName: nameOf(match.competitionId),
    })
  }

  const filters = (
    <CompetitionFilters
      competitions={competitions}
      selectedId={competitionId}
      total={pool.length}
      counts={counts}
      onSelect={onCompetitionChange}
    />
  )

  return (
    <div className="mx-auto flex w-full max-w-5xl flex-col gap-8 pb-4">
      <header>
        <h1 className="text-2xl font-semibold">{title}</h1>
        <p className="mt-1 text-sm text-muted">
          {query.trim() ? `Busca: “${query.trim()}”` : sectionDescriptions[section]}
        </p>
      </header>

      <div className="flex items-start gap-3 rounded-2xl border border-brand/30 bg-brand/10 px-4 py-3 text-sm">
        <Info size={18} className="mt-0.5 shrink-0 text-brand" aria-hidden="true" />
        <p>
          Ambiente demonstrativo. Partidas, odds, ranking e créditos são fictícios e não representam eventos
          ou valores reais.
        </p>
      </div>

      {section !== 'home' && section !== 'ranking' && section !== 'history' ? filters : null}

      {section === 'home' || section === 'live' ? (
        <LiveHighlights
          matches={liveMatches}
          hideWhenEmpty={section === 'home'}
          competitionName={nameOf}
          selectedOutcome={selectedOutcome}
          onSelect={selectOutcome}
        />
      ) : null}

      {section === 'home' || section === 'upcoming' ? (
        <UpcomingMatches
          matches={section === 'home' ? upcomingPreview : upcomingMatches}
          hideWhenEmpty={section === 'home'}
          competitionName={nameOf}
          selectedOutcome={selectedOutcome}
          onSelect={selectOutcome}
        />
      ) : null}

      {section === 'home' ? filters : null}

      {section === 'ranking' ? <RankingBoard rows={visibleRanking} /> : null}

      {section === 'history' ? (
        <HistoryBoard records={history} query={query} onClear={onClearHistory} />
      ) : null}

      {section === 'competitions' ? (
        groups.length > 0 ? (
          <div className="space-y-6">
            {groups.map((group) => (
              <MatchList
                key={group.competition.id}
                kicker={group.competition.region}
                title={group.competition.name}
                matches={group.matches}
                competitionName={nameOf}
                selectedOutcome={selectedOutcome}
                onSelect={selectOutcome}
              />
            ))}
          </div>
        ) : (
          <p className="rounded-2xl border border-dashed border-line px-4 py-10 text-center text-sm text-muted">
            Nenhuma partida fictícia encontrada para os filtros atuais.
          </p>
        )
      ) : null}

      {section === 'home' || section === 'football' ? (
        <MatchList
          title={section === 'home' ? 'Todas as partidas' : 'Partidas'}
          matches={visible}
          competitionName={nameOf}
          selectedOutcome={selectedOutcome}
          onSelect={selectOutcome}
        />
      ) : null}

      <footer className="border-t border-line pt-4 text-xs leading-relaxed text-muted">
        BET PLAY é uma simulação recreativa. Partidas, odds, ranking e créditos são fictícios. Não há
        depósitos, saques, pagamentos ou prêmios.
      </footer>
    </div>
  )
}

function nameOf(competitionId: string): string {
  return competitionById(competitionId)?.name ?? 'Campeonato fictício'
}
