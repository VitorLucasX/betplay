import { useEffect, useMemo, useState } from 'react'
import { HistoryBoard } from '../components/history/HistoryBoard.tsx'
import { ProfilePage } from '../components/profile/ProfilePage.tsx'
import { CompetitionFilters } from '../components/sports/CompetitionFilters.tsx'
import { HomeLeaders } from '../components/sports/HomeLeaders.tsx'
import { LiveHighlights } from '../components/sports/LiveHighlights.tsx'
import { MatchList } from '../components/sports/MatchList.tsx'
import { RankingBoard } from '../components/sports/RankingBoard.tsx'
import { UpcomingMatches } from '../components/sports/UpcomingMatches.tsx'
import { boardFromApi, matchSearchText } from '../data/matches.ts'
import { adminNavItem, navItems, sectionDescriptions } from '../data/navigation.ts'
import { stateName } from '../data/states.ts'
import { LoadingSpinner } from '../components/layout/LoadingSpinner.tsx'
import { AchievementsPage } from './AchievementsPage.tsx'
import { DashboardPage } from './DashboardPage.tsx'
import { PublicProfilePage } from './PublicProfilePage.tsx'
import { AdminSeasonsPage } from './AdminSeasonsPage.tsx'
import { SeasonsPage } from './SeasonsPage.tsx'
import { getCompetitions, getFixtures, getRanking, type WalletMovement } from '../services/api.ts'
import type { SimulationRecord } from '../types/history.ts'
import {
  OUTCOME_LABEL,
  type BetSelection,
  type Competition,
  type MarketOutcome,
  type Match,
  type NavSection,
  type RankingRow,
} from '../types/index.ts'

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
  viewerId: number | null
  viewerState: string | null
  viewerAvatar: string | null
  sessionPending: boolean
  onEnter: () => void
  onOpenRanking: () => void
  onOpenHistory: () => void
  onOpenAchievements: () => void
  profileUserId: number | null
  onOpenProfile: (userId: number) => void
  onCloseProfile: () => void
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
      highlights: Match[]
      liveMatches: Match[]
      liveCompetitions: Competition[]
      namedCompetitions: Competition[]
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
  viewerId,
  viewerState,
  viewerAvatar,
  sessionPending,
  onEnter,
  onOpenRanking,
  onOpenHistory,
  onOpenAchievements,
  profileUserId,
  onOpenProfile,
  onCloseProfile,
}: HomePageProps) {
  const [board, setBoard] = useState<BoardState>({ status: 'loading' })
  const [ranking, setRanking] = useState<RankingState>({ status: 'idle' })
  const [leaders, setLeaders] = useState<RankingRow[] | null>(null)
  const [rankingScope, setRankingScope] = useState<RankingScope>('general')
  const [now, setNow] = useState<number | null>(null)
  const showingProfile = profileUserId !== null && (section === 'ranking' || section === 'seasons')
  const title = showingProfile
    ? 'Perfil público'
    : (navItems.find((item) => item.id === section)?.label ?? (section === 'admin' ? adminNavItem.label : 'Início'))
  const showsMatches = section !== 'ranking' && section !== 'seasons' && section !== 'dashboard' && section !== 'achievements' && section !== 'history' && section !== 'profile' && section !== 'admin'
  const catalogMatches = board.status === 'ready' ? board.matches : emptyMatches
  const everyLiveMatch = board.status === 'ready' ? board.liveMatches : emptyMatches
  const homeHighlights = board.status === 'ready' ? board.highlights : emptyMatches
  const catalogCompetitions = board.status === 'ready' ? board.competitions : emptyCompetitions
  const everyLiveCompetition = board.status === 'ready' ? board.liveCompetitions : emptyCompetitions
  const namedCompetitions = board.status === 'ready' ? board.namedCompetitions : emptyCompetitions
  const matches = section === 'live' ? everyLiveMatch : catalogMatches
  const competitions = section === 'live' ? everyLiveCompetition : catalogCompetitions
  const liveOnBoard = everyLiveMatch.length > 0 || homeHighlights.length > 0 || catalogMatches.some((match) => match.status === 'live')
  const selectedCompetitionId = competitions.some((item) => item.id === competitionId) ? competitionId : 'all'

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
    const timer = window.setInterval(() => load(false), liveOnBoard ? 30_000 : 5 * 60 * 1000)

    return () => {
      active = false
      window.clearInterval(timer)
    }
  }, [liveOnBoard])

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
    () => pool.filter((match) => selectedCompetitionId === 'all' || match.competitionId === selectedCompetitionId),
    [pool, selectedCompetitionId],
  )

  const liveMatches = section === 'home'
    ? homeHighlights
    : visible.filter((match) => match.status === 'live')
  const upcomingMatches = visible.filter((match) => match.status === 'upcoming')
  const upcomingPreview = section === 'home' ? upcomingMatches.slice(0, 4) : upcomingMatches

  useEffect(() => {
    if (section !== 'home') return
    let active = true
    getRanking(null)
      .then((rows) => {
        if (!active) return
        setLeaders(
          rows.map((row) => ({
            position: row.position,
            userId: row.user_id,
            username: row.username,
            avatar: row.avatar,
            state: row.state,
            points: row.points,
            hits: row.hits,
            settled: row.settled,
            you: row.you,
            ranked: row.ranked,
          })),
        )
      })
      .catch(() => {
        if (!active) return
        setLeaders([])
      })
    return () => {
      active = false
    }
  }, [section, viewerAvatar, viewerId])

  useEffect(() => {
    if (section !== 'ranking') return
    if (rankingScope === 'state' && !viewerState) return
    const requested = rankingScope
    let active = true
    getRanking(requested === 'state' ? viewerState : null)
      .then((rows) => {
        if (!active) return
        setRanking({
          status: 'ready',
          scope: requested,
          rows: rows.map((row) => ({
            position: row.position,
            userId: row.user_id,
            username: row.username,
            avatar: row.avatar,
            state: row.state,
            points: row.points,
            hits: row.hits,
            settled: row.settled,
            you: row.you,
            ranked: row.ranked,
          })),
        })
      })
      .catch((error: unknown) => {
        if (!active) return
        setRanking({
          status: 'error',
          scope: requested,
          message: error instanceof Error ? error.message : 'Falha ao consultar o ranking.',
        })
      })
    return () => {
      active = false
    }
  }, [rankingScope, section, viewerAvatar, viewerState])

  const groups = competitions
    .map((competition) => ({
      competition,
      matches: visible.filter((match) => match.competitionId === competition.id),
    }))
    .filter((group) => group.matches.length > 0)

  function competitionName(id: string): string {
    return namedCompetitions.find((item) => item.id === id)?.name
      ?? competitions.find((item) => item.id === id)?.name
      ?? 'Campeonato'
  }

  function selectedOutcome(matchId: string): MarketOutcome | null {
    return selections.find((item) => item.matchId === matchId)?.outcome ?? null
  }

  function selectOutcome(match: Match, outcome: MarketOutcome) {
    if (match.market !== 'open' || match.odds === null || match.status !== 'upcoming') return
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
      bookmaker: match.odds.bookmaker,
      updatedAt: match.odds.updatedAt,
    })
  }

  const filters = (
    <CompetitionFilters
      competitions={competitions}
      selectedId={selectedCompetitionId}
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
          {showingProfile
            ? 'Desempenho público na competição.'
            : query.trim() && section !== 'admin'
              ? `Busca: “${query.trim()}”`
              : sectionDescriptions[section]}
        </p>
      </header>

      {section === 'home' && leaders !== null && leaders.length > 0 ? (
        <HomeLeaders rows={leaders} onOpen={onOpenRanking} />
      ) : null}

      {showsMatches && board.status === 'loading' ? <LoadingSpinner label="Carregando partidas..." /> : null}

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

      {board.status === 'ready' && section !== 'home' && section !== 'ranking' && section !== 'seasons' && section !== 'dashboard' && section !== 'achievements' && section !== 'history' && section !== 'profile' && section !== 'admin'
        ? filters
        : null}

      {section === 'home' && board.status === 'ready' && visible.length === 0 ? (
        <>
          {filters}
          <p className="rounded-2xl border border-dashed border-line px-4 py-10 text-center text-sm text-muted">
            {query.trim() || selectedCompetitionId !== 'all'
              ? 'Não há partidas ao vivo ou futuras para os filtros atuais.'
              : 'Não há partidas ao vivo ou futuras nas competições do BET PLAY.'}
          </p>
        </>
      ) : null}

      {board.status === 'ready' && (section === 'live' || (section === 'home' && visible.length > 0)) ? (
        <LiveHighlights
          matches={liveMatches}
          now={now}
          kicker={section === 'live' ? 'Agora' : 'Destaque'}
          title={section === 'live' ? 'Todas as partidas' : 'Ao vivo'}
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

      {showingProfile && profileUserId !== null ? (
        <PublicProfilePage
          userId={profileUserId}
          viewerId={viewerId}
          onBack={onCloseProfile}
          backLabel={section === 'seasons' ? 'Voltar à ranqueada' : 'Voltar ao ranking'}
        />
      ) : null}

      {section === 'ranking' && !showingProfile ? (
        <RankingSection
          scope={rankingScope}
          onScope={setRankingScope}
          ranking={ranking}
          rows={ranking.status === 'ready' && ranking.scope === rankingScope ? ranking.rows : []}
          query={query}
          viewerId={viewerId}
          viewerState={viewerState}
          onEnter={onEnter}
          onOpenProfile={onOpenProfile}
        />
      ) : null}

      {section === 'admin' ? <AdminSeasonsPage /> : null}

      {section === 'seasons' && !showingProfile ? (
        <SeasonsPage
          query={query}
          viewerId={viewerId}
          viewerState={viewerState}
          sessionPending={sessionPending}
          onEnter={onEnter}
          onOpenProfile={onOpenProfile}
        />
      ) : null}

      {section === 'dashboard' ? (
        <DashboardPage
          viewerId={viewerId}
          sessionPending={sessionPending}
          onEnter={onEnter}
          onOpenHistory={onOpenHistory}
          onOpenAchievements={onOpenAchievements}
        />
      ) : null}

      {section === 'achievements' ? (
        <AchievementsPage viewerId={viewerId} sessionPending={sessionPending} onEnter={onEnter} />
      ) : null}

      {section === 'profile' ? <ProfilePage onEnter={onEnter} /> : null}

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
          matches={section === 'home' ? visible.filter((match) => match.status !== 'live') : visible}
          now={now}
          competitionName={competitionName}
          selectedOutcome={selectedOutcome}
          onSelect={selectOutcome}
        />
      ) : null}
    </div>
  )
}


type RankingScope = 'general' | 'state'

type RankingState =
  | { status: 'idle' }
  | { status: 'error'; scope: RankingScope; message: string }
  | { status: 'ready'; scope: RankingScope; rows: RankingRow[] }

function RankingSection({
  scope,
  onScope,
  ranking,
  rows,
  query,
  viewerId,
  viewerState,
  onEnter,
  onOpenProfile,
}: {
  scope: RankingScope
  onScope: (scope: RankingScope) => void
  ranking: RankingState
  rows: RankingRow[]
  query: string
  viewerId: number | null
  viewerState: string | null
  onEnter: () => void
  onOpenProfile: (userId: number) => void
}) {
  const [playerQuery, setPlayerQuery] = useState('')
  const needsState = scope === 'state' && !viewerState
  const matchesScope = ranking.status !== 'idle' && ranking.scope === scope
  const selectedName = viewerState ? stateName(viewerState) : null
  const needle = (playerQuery.trim() || query.trim()).toLocaleLowerCase('pt-BR')
  const visibleRows = needle === '' ? rows : rows.filter((row) => row.username.toLocaleLowerCase('pt-BR').includes(needle))

  return (
    <div className="flex flex-col gap-4">
      <div className="grid grid-cols-2 gap-1 rounded-xl bg-ink p-1" role="tablist" aria-label="Tipo de ranking">
        <ScopeButton active={scope === 'general'} onClick={() => onScope('general')}>
          Ranking Geral
        </ScopeButton>
        <ScopeButton active={scope === 'state'} onClick={() => onScope('state')}>
          Meu Estado
        </ScopeButton>
      </div>

      {scope === 'state' && selectedName && viewerState ? (
        <p className="text-sm text-muted">Estado selecionado: {selectedName} ({viewerState}).</p>
      ) : null}

      {needsState ? (
        <div className="rounded-2xl border border-dashed border-line px-4 py-10 text-center">
          <p className="text-sm text-muted">
            {viewerId === null
              ? 'Entre ou crie uma conta. O estado é escolhido no cadastro e define o ranking estadual.'
              : 'Esta conta não tem estado cadastrado. O ranking estadual reúne quem informou a UF no cadastro.'}
          </p>
          {viewerId === null ? (
            <button
              type="button"
              onClick={onEnter}
              className="mt-4 rounded-xl bg-brand px-4 py-2 text-sm font-semibold text-ink hover:bg-brand-strong"
            >
              Entrar
            </button>
          ) : null}
        </div>
      ) : null}

      {!needsState && !matchesScope ? <LoadingSpinner label="Carregando o ranking..." /> : null}

      {!needsState && ranking.status === 'error' && ranking.scope === scope ? (
        <p className="rounded-2xl border border-dashed border-line px-4 py-10 text-center text-sm text-muted" role="alert">
          {ranking.message}
        </p>
      ) : null}

      {!needsState && ranking.status === 'ready' && ranking.scope === scope ? (
        <div className="flex flex-col gap-3">
          <div className="flex justify-end">
            <input
              type="search"
              value={playerQuery}
              onChange={(event) => setPlayerQuery(event.target.value)}
              placeholder="Buscar jogador"
              aria-label="Buscar jogador"
              className="w-full max-w-xs rounded-xl border border-line bg-ink px-3 py-2 text-sm text-paper outline-none placeholder:text-muted focus:border-brand/50"
            />
          </div>
          <RankingBoard
            rows={visibleRows}
            viewerId={viewerId}
            kicker={selectedName && scope === 'state' ? selectedName : 'Geral'}
            caption={selectedName && scope === 'state' ? `Ranking de ${selectedName}` : 'Ranking geral dos usuários'}
            onOpenProfile={onOpenProfile}
          />
        </div>
      ) : null}
    </div>
  )
}

function ScopeButton({
  active,
  onClick,
  children,
}: {
  active: boolean
  onClick: () => void
  children: string
}) {
  return (
    <button
      type="button"
      role="tab"
      aria-selected={active}
      onClick={onClick}
      className={
        active
          ? 'rounded-lg bg-panel px-3 py-2 text-sm font-semibold text-paper'
          : 'rounded-lg px-3 py-2 text-sm font-semibold text-muted hover:text-paper'
      }
    >
      {children}
    </button>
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
    highlights: adapted.highlights,
    liveMatches: adapted.liveMatches,
    liveCompetitions: adapted.liveCompetitions,
    namedCompetitions: adapted.namedCompetitions,
    competitionsWarning: warning,
  }
}

