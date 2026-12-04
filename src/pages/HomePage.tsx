import { useEffect, useMemo, useState } from 'react'
import { Info } from 'lucide-react'
import { HistoryBoard } from '../components/history/HistoryBoard.tsx'
import { CompetitionFilters } from '../components/sports/CompetitionFilters.tsx'
import { LiveHighlights } from '../components/sports/LiveHighlights.tsx'
import { MatchList } from '../components/sports/MatchList.tsx'
import { RankingBoard } from '../components/sports/RankingBoard.tsx'
import { UpcomingMatches } from '../components/sports/UpcomingMatches.tsx'
import { boardFromApi, matchSearchText } from '../data/matches.ts'
import { navItems, sectionDescriptions } from '../data/navigation.ts'
import { ranking } from '../data/ranking.ts'
import { getCompetitions, getFixtures, type WalletMovement } from '../services/api.ts'
import type { SimulationRecord } from '../types/history.ts'
import {
  OUTCOME_LABEL,
  type BetSelection,
  type Competition,
  type MarketOutcome,
  type Match,
  type NavSection,
} from '../types/index.ts'
import { formatSaoPauloWindow } from '../utils/format.ts'

type HomePageProps = {
  section: NavSection
  query: string
  competitionId: string
  onCompetitionChange: (id: string) => void
  selections: BetSelection[]
  onToggle: (selection: BetSelection) => void
  history: SimulationRecord[]
  historyStatus: 'guest' | 'loading' | 'ready' | 'error'
  historyError: string | null
  entries: WalletMovement[]
  entriesError: string | null
  cancellingId: number | null
  onCancelTicket: (ticketId: number) => Promise<void>
}

const emptyMatches: Match[] = []
const emptyCompetitions: Competition[] = []

type BoardState =
  | { status: 'loading' }
  | { status: 'error'; message: string }
  | {
      status: 'ready'
      matches: Match[]
      competitions: Competition[]
      competitionsWarning: string | null
    }

export function HomePage({
  section,
  query,
  competitionId,
  onCompetitionChange,
  selections,
  onToggle,
  history,
  historyStatus,
  historyError,
  entries,
  entriesError,
  cancellingId,
  onCancelTicket,
}: HomePageProps) {
  const [board, setBoard] = useState<BoardState>({ status: 'loading' })
  const [now, setNow] = useState<number | null>(null)
  const title = navItems.find((item) => item.id === section)?.label ?? 'Início'
  const dateLabel = formatSaoPauloWindow(7)
  const showsMatches = section !== 'ranking' && section !== 'history'
  const matches = board.status === 'ready' ? board.matches : emptyMatches
  const competitions = board.status === 'ready' ? board.competitions : emptyCompetitions

  useEffect(() => {
    const update = () => setNow(Date.now())
    const kick = window.setTimeout(update, 0)
    const timer = window.setInterval(update, 30_000)
    return () => {
      window.clearTimeout(kick)
      window.clearInterval(timer)
    }
  }, [])

  useEffect(() => {
    let active = true

    const load = (initial: boolean) => {
      getFootballBoard()
        .then((next) => {
          if (!active) return
          if (!initial && next.status === 'error') return
          setBoard(next)
        })
        .catch((error: unknown) => {
          if (!active || !initial) return
          setBoard({
            status: 'error',
            message: error instanceof Error ? error.message : 'Falha ao consultar a API.',
          })
        })
    }

    load(true)
    const timer = window.setInterval(() => load(false), 5 * 60 * 1000)

    return () => {
      active = false
      window.clearInterval(timer)
    }
  }, [])

  const pool = useMemo(() => {
    const normalized = query.trim().toLocaleLowerCase('pt-BR')
    return matches.filter((match) => {
      if (section === 'live' && match.status !== 'live') return false
      if (section === 'upcoming' && match.status !== 'upcoming') return false
      if (!normalized) return true
      const name = competitions.find((item) => item.id === match.competitionId)?.name ?? ''
      return matchSearchText(match, name).toLocaleLowerCase('pt-BR').includes(normalized)
    })
  }, [competitions, matches, query, section])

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

  function competitionName(id: string): string {
    return competitions.find((item) => item.id === id)?.name ?? 'Campeonato'
  }

  function selectedOutcome(matchId: string): MarketOutcome | null {
    return selections.find((item) => item.matchId === matchId)?.outcome ?? null
  }

  function selectOutcome(match: Match, outcome: MarketOutcome) {
    if (match.status !== 'upcoming') return
    if (now !== null) {
      const kickoff = new Date(match.kickoff).getTime()
      if (!Number.isFinite(kickoff) || kickoff <= now) return
    }
    onToggle({
      matchId: match.id,
      outcome,
      odd: match.odds[outcome],
      outcomeLabel: OUTCOME_LABEL[outcome],
      matchLabel: `${match.homeTeam.name} x ${match.awayTeam.name}`,
      competitionName: competitionName(match.competitionId),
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
          {query.trim()
            ? `Busca: “${query.trim()}”`
            : showsMatches
              ? `${sectionDescriptions[section]} (${dateLabel})`
              : sectionDescriptions[section]}
        </p>
      </header>

      <div className="flex items-start gap-3 rounded-2xl border border-brand/30 bg-brand/10 px-4 py-3 text-sm">
        <Info size={18} className="mt-0.5 shrink-0 text-brand" aria-hidden="true" />
        <p>
          Ambiente demonstrativo. As partidas dos próximos 7 dias vêm da API. Odds e ranking continuam
          fictícios. Os créditos virtuais ficam vinculados à conta.
        </p>
      </div>

      {showsMatches && board.status === 'loading' ? (
        <p className="rounded-2xl border border-dashed border-line px-4 py-10 text-center text-sm text-muted">
          Carregando partidas de {dateLabel}...
        </p>
      ) : null}

      {showsMatches && board.status === 'error' ? (
        <p className="rounded-2xl border border-dashed border-line px-4 py-10 text-center text-sm text-muted" role="alert">
          {board.message}
        </p>
      ) : null}

      {showsMatches && board.status === 'ready' && board.competitionsWarning ? (
        <p className="rounded-2xl border border-dashed border-line px-4 py-4 text-center text-sm text-muted" role="alert">
          {board.competitionsWarning}
        </p>
      ) : null}

      {board.status === 'ready' && section !== 'home' && section !== 'ranking' && section !== 'history'
        ? filters
        : null}

      {section === 'home' && board.status === 'ready' && visible.length === 0 ? (
        <>
          {filters}
          <p className="rounded-2xl border border-dashed border-line px-4 py-10 text-center text-sm text-muted">
            {query.trim() || competitionId !== 'all'
              ? 'Não há partidas ao vivo ou futuras para os filtros atuais.'
              : 'Não há partidas ao vivo ou futuras nas competições do BET PLAY.'}
          </p>
        </>
      ) : null}

      {board.status === 'ready' && (section === 'live' || (section === 'home' && visible.length > 0)) ? (
        <LiveHighlights
          matches={liveMatches}
          now={now}
          competitionName={competitionName}
          selectedOutcome={selectedOutcome}
          onSelect={selectOutcome}
        />
      ) : null}

      {board.status === 'ready' && (section === 'home' || section === 'upcoming') ? (
        <UpcomingMatches
          matches={section === 'home' ? upcomingPreview : upcomingMatches}
          now={now}
          hideWhenEmpty={section === 'home'}
          competitionName={competitionName}
          selectedOutcome={selectedOutcome}
          onSelect={selectOutcome}
        />
      ) : null}

      {board.status === 'ready' && section === 'home' && visible.length > 0 ? filters : null}

      {section === 'ranking' ? <RankingBoard rows={visibleRanking} /> : null}

      {section === 'history' ? (
        <HistoryBoard
          records={history}
          entries={entries}
          status={historyStatus}
          error={historyError}
          entriesError={entriesError}
          query={query}
          matches={matches}
          cancellingId={cancellingId}
          onCancel={onCancelTicket}
        />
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
                now={now}
                competitionName={competitionName}
                selectedOutcome={selectedOutcome}
                onSelect={selectOutcome}
              />
            ))}
          </div>
        ) : (
          <p className="rounded-2xl border border-dashed border-line px-4 py-10 text-center text-sm text-muted">
            Não há partidas ao vivo ou futuras para os filtros atuais.
          </p>
        )
      ) : null}

      {board.status === 'ready' && (section === 'football' || (section === 'home' && visible.length > 0)) ? (
        <MatchList
          title={section === 'home' ? 'Todas as partidas' : 'Partidas'}
          matches={visible}
          now={now}
          competitionName={competitionName}
          selectedOutcome={selectedOutcome}
          onSelect={selectOutcome}
        />
      ) : null}

      <footer className="border-t border-line pt-4 text-xs leading-relaxed text-muted">
        BET PLAY é uma simulação recreativa. As partidas dos próximos 7 dias vêm da API. Odds e ranking
        são fictícios. Os créditos virtuais ficam na conta. Não há depósitos, saques, pagamentos ou prêmios.
      </footer>
    </div>
  )
}


async function getFootballBoard(): Promise<BoardState> {
  const [competitionsResult, fixturesResult] = await Promise.allSettled([
    getCompetitions(),
    getFixtures(),
  ])

  if (fixturesResult.status === 'rejected') {
    const reason = fixturesResult.reason
    return {
      status: 'error',
      message: reason instanceof Error ? reason.message : 'Falha ao consultar a API.',
    }
  }

  const catalog = competitionsResult.status === 'fulfilled' ? competitionsResult.value : []
  const warning =
    competitionsResult.status === 'rejected'
      ? competitionsResult.reason instanceof Error
        ? competitionsResult.reason.message
        : 'Falha ao consultar as competições.'
      : null
  const adapted = boardFromApi(catalog, fixturesResult.value)

  return {
    status: 'ready',
    matches: adapted.matches,
    competitions: adapted.competitions,
    competitionsWarning: warning,
  }
}
