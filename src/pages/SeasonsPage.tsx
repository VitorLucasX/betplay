import { useEffect, useRef, useState } from 'react'
import { ProfileAvatar } from '../components/profile/ProfileAvatar.tsx'
import { PatentMark } from '../components/ranked/PatentMark.tsx'
import { StateFlag } from '../components/states/StateFlag.tsx'
import { stateName } from '../data/states.ts'
import {
  getRanked,
  getSeason,
  getSeasons,
  type RankedBoard,
  type RankedHistoryEntry,
  type RankedMovement,
  type SeasonDetail,
  type SeasonIndex,
  type SeasonPerson,
  type SeasonStanding,
  type SeasonStatus,
  type SeasonSummary,
} from '../services/api.ts'
import { LoadingSpinner } from '../components/layout/LoadingSpinner.tsx'
import { formatDateTime, formatDecimal } from '../utils/format.ts'

type SeasonsPageProps = {
  query: string
  viewerId: number | null
  viewerState: string | null
  sessionPending: boolean
  onEnter: () => void
  onOpenProfile: (userId: number) => void
}

type Scope = 'general' | 'state'

type IndexState =
  | { status: 'loading' }
  | { status: 'error'; message: string }
  | { status: 'ready'; data: SeasonIndex }

type DetailState =
  | { status: 'idle' }
  | { status: 'ready'; id: number; scope: Scope; data: SeasonDetail }
  | { status: 'error'; id: number; scope: Scope; message: string }

type RankedState =
  | { status: 'idle' }
  | { status: 'loading'; viewerId: number }
  | { status: 'ready'; viewerId: number; data: RankedBoard }
  | { status: 'error'; viewerId: number; message: string }

const MOVEMENT_LABEL: Record<RankedMovement, string> = {
  promoted: 'Promoção',
  stayed: 'Permanência',
  relegated: 'Rebaixamento',
  placed: 'Posicionamento',
}

const STATUS_LABEL: Record<SeasonStatus, string> = {
  agendada: 'Agendada',
  em_andamento: 'Em andamento',
  encerrada: 'Encerrada',
}

export function SeasonsPage({ query, viewerId, viewerState, sessionPending, onEnter, onOpenProfile }: SeasonsPageProps) {
  const [index, setIndex] = useState<IndexState>({ status: 'loading' })
  const [detail, setDetail] = useState<DetailState>({ status: 'idle' })
  const [ranked, setRanked] = useState<RankedState>({ status: 'idle' })
  const [playerQuery, setPlayerQuery] = useState('')
  const [selectedId, setSelectedId] = useState<number | null>(null)
  const [scope, setScope] = useState<Scope>('general')
  const [reloadToken, setReloadToken] = useState(0)
  const [now, setNow] = useState<number | null>(null)
  const currentEnd = useRef<{ id: number; endsAt: number } | null>(null)
  const refreshed = useRef<number | null>(null)
  const needsState = scope === 'state' && viewerState === null

  useEffect(() => {
    const update = () => {
      const clock = Date.now()
      setNow(clock)
      const current = currentEnd.current
      if (current && clock >= current.endsAt && refreshed.current !== current.id) {
        refreshed.current = current.id
        setReloadToken((value) => value + 1)
      }
    }
    const kick = window.setTimeout(update, 0)
    const timer = window.setInterval(update, 1000)
    return () => {
      window.clearTimeout(kick)
      window.clearInterval(timer)
    }
  }, [])

  useEffect(() => {
    let active = true
    getSeasons()
      .then((data) => {
        if (!active) return
        setIndex({ status: 'ready', data })
        currentEnd.current = data.current
          ? { id: data.current.id, endsAt: new Date(data.current.ends_at).getTime() }
          : null
        setSelectedId((current) => current ?? data.current?.id ?? data.upcoming?.id ?? data.history[0]?.id ?? null)
      })
      .catch((error: unknown) => {
        if (!active) return
        setIndex({
          status: 'error',
          message: error instanceof Error ? error.message : 'Não foi possível carregar as temporadas.',
        })
      })
    return () => {
      active = false
    }
  }, [reloadToken])

  useEffect(() => {
    if (viewerId === null) return
    let active = true
    const requestedId = viewerId
    getRanked()
      .then((data) => {
        if (!active) return
        setRanked({ status: 'ready', viewerId: requestedId, data })
      })
      .catch((error: unknown) => {
        if (!active) return
        setRanked({
          status: 'error',
          viewerId: requestedId,
          message: error instanceof Error ? error.message : 'Não foi possível carregar a patente.',
        })
      })
    return () => {
      active = false
    }
  }, [viewerId, reloadToken])

  useEffect(() => {
    if (selectedId === null || needsState) return
    let active = true
    const id = selectedId
    const requested = scope
    getSeason(id, scope === 'state' ? viewerState : null)
      .then((data) => {
        if (!active) return
        setDetail({ status: 'ready', id, scope: requested, data })
      })
      .catch((error: unknown) => {
        if (!active) return
        setDetail({
          status: 'error',
          id,
          scope: requested,
          message: error instanceof Error ? error.message : 'Não foi possível carregar a classificação.',
        })
      })
    return () => {
      active = false
    }
  }, [needsState, reloadToken, scope, selectedId, viewerState])

  const listed = index.status === 'ready'
    ? [index.data.current, index.data.upcoming, ...index.data.history].filter((item): item is SeasonSummary => item !== null)
    : []
  const summary = listed.find((item) => item.id === selectedId) ?? null
  const detailReady = detail.status === 'ready' && detail.id === selectedId && detail.scope === scope
  const season = detailReady ? detail.data.season : summary
  const rows = detailReady ? detail.data.ranking : []
  const needle = (playerQuery.trim() || query.trim()).toLocaleLowerCase('pt-BR')
  const visible = needle === '' ? rows : rows.filter((row) => row.username.toLocaleLowerCase('pt-BR').includes(needle))
  const history = index.status === 'ready' ? index.data.history : []
  const rankedBoard = ranked.status === 'ready' && ranked.viewerId === viewerId ? ranked.data : null

  if (index.status === 'loading') {
    return <LoadingSpinner label="Carregando as temporadas..." />
  }

  if (index.status === 'error') {
    return <p className="rounded-2xl border border-dashed border-line px-4 py-10 text-center text-sm text-muted" role="alert">{index.message}</p>
  }

  if (season === null) {
    return (
      <div className="flex flex-col gap-6">
        <PatentSlot
          sessionPending={sessionPending}
          viewerId={viewerId}
          ranked={ranked}
          board={rankedBoard}
          live={false}
          onEnter={onEnter}
        />
        <p className="rounded-2xl border border-dashed border-line px-4 py-10 text-center text-sm text-muted">
          Nenhuma temporada foi aberta ainda.
        </p>
      </div>
    )
  }

  const finalTable = season.status === 'encerrada'
  const selectedName = viewerState ? stateName(viewerState) : null
  const liveBoard = rankedBoard?.season?.id === season.id && rankedBoard.season.role !== 'off' ? rankedBoard : null
  const knownSeasons = new Set(history.map((item) => item.id))
  const earlier = rankedBoard?.history.filter((entry) => !knownSeasons.has(entry.season_id)) ?? []

  return (
    <div className="flex flex-col gap-6">
      <div className="grid items-start gap-4 lg:grid-cols-[minmax(0,1.4fr)_minmax(16rem,0.8fr)]">
        <SeasonHero season={season} now={now} finalTable={finalTable} />
        <PatentSlot
          sessionPending={sessionPending}
          viewerId={viewerId}
          ranked={ranked}
          board={rankedBoard}
          live={liveBoard !== null}
          onEnter={onEnter}
        />
      </div>

      <div className="grid grid-cols-2 gap-1 rounded-xl bg-ink p-1" role="tablist" aria-label="Tipo de ranking da temporada">
        <ScopeButton active={scope === 'general'} onClick={() => setScope('general')}>Ranking geral</ScopeButton>
        <ScopeButton active={scope === 'state'} onClick={() => setScope('state')}>Meu estado</ScopeButton>
      </div>

      {scope === 'state' && selectedName && viewerState ? (
        <p className="text-sm text-muted">Estado selecionado: {selectedName} ({viewerState}).</p>
      ) : null}

      {needsState ? (
        <p className="rounded-2xl border border-dashed border-line px-4 py-10 text-center text-sm text-muted">
          {viewerId === null
            ? 'Entre para ver o ranking do seu estado. A UF é escolhida no cadastro.'
            : 'Esta conta não tem estado cadastrado. O ranking estadual reúne quem informou a UF.'}
        </p>
      ) : null}

      {!needsState && !detailReady && detail.status !== 'error' ? (
        <LoadingSpinner label="Carregando a classificação..." />
      ) : null}

      {!needsState && detail.status === 'error' && detail.id === selectedId && detail.scope === scope ? (
        <p className="rounded-2xl border border-dashed border-line px-4 py-10 text-center text-sm text-muted" role="alert">{detail.message}</p>
      ) : null}

      {!needsState && detailReady ? (
        <section className="flex flex-col gap-3" aria-label={finalTable ? `Classificação final de ${season.name}` : `Classificação de ${season.name}`}>
          <div className="flex flex-wrap items-center justify-between gap-3">
            <h2 className="text-sm font-semibold tracking-wide text-muted uppercase">
              {finalTable ? 'Classificação final' : 'Classificação'}
            </h2>
            <PlayerSearch value={playerQuery} onChange={setPlayerQuery} />
          </div>
          <SeasonTable
            rows={visible}
            viewerId={viewerId}
            caption={finalTable ? `Classificação final de ${season.name}` : `Classificação de ${season.name}`}
            onOpenProfile={onOpenProfile}
          />
        </section>
      ) : null}

      {history.length > 0 || earlier.length > 0 ? <section className="flex flex-col gap-3">
        <h2 className="text-sm font-semibold tracking-wide text-muted uppercase">Temporadas encerradas</h2>
        {history.length > 0 ? (
          <div className="grid gap-3 sm:grid-cols-2">
            {history.map((item) => (
              <button
                key={item.id}
                type="button"
                onClick={() => setSelectedId(item.id)}
                aria-pressed={item.id === season.id}
                className={`rounded-2xl border px-4 py-3 text-left ${
                  item.id === season.id ? 'border-brand/50 bg-brand/10' : 'border-line bg-graphite hover:border-brand/30'
                }`}
              >
                <span className="block font-semibold">{item.name}</span>
                <span className="mt-1 block text-sm text-muted">
                  {formatDateTime(item.starts_at)} – {formatDateTime(item.ends_at)}
                </span>
                <span className="mt-2 block text-sm">
                  Campeão: <span className="font-semibold text-paper">{names(item.champions)}</span>
                </span>
                <PersonalMovement entry={rankedBoard?.history.find((entry) => entry.season_id === item.id) ?? null} />
              </button>
            ))}
          </div>
        ) : null}
        {earlier.length > 0 ? (
          <div className="grid gap-3">
            {earlier.map((entry) => (
              <article key={entry.season_id} className="rounded-2xl border border-line bg-graphite px-4 py-3">
                <h3 className="font-semibold">{entry.name || 'Temporada'}</h3>
                <PersonalMovement entry={entry} />
              </article>
            ))}
          </div>
        ) : null}
      </section> : null}
    </div>
  )
}

function SeasonHero({ season, now, finalTable }: { season: SeasonSummary; now: number | null; finalTable: boolean }) {
  const target = season.status === 'agendada' ? season.starts_at : season.ends_at
  const countdownLabel = season.status === 'agendada' ? 'Começa em' : 'Encerra em'
  const showClock = now !== null && season.status !== 'encerrada'

  return (
    <section className="rounded-2xl border border-line bg-graphite p-4 sm:p-5">
      <div className="flex flex-wrap items-start justify-between gap-3">
        <div className="min-w-0">
          <p className="text-[11px] font-semibold tracking-[0.16em] text-brand uppercase">
            {finalTable ? 'Classificação final' : season.status === 'agendada' ? 'Próxima temporada' : 'Temporada atual'}
          </p>
          <h2 className="mt-1 text-xl font-semibold">{season.name}</h2>
          {season.description ? <p className="mt-1 text-sm text-muted">{season.description}</p> : null}
        </div>
        <span className={`rounded-full border px-3 py-1 text-xs font-semibold ${
          season.status === 'em_andamento' ? 'border-brand/40 text-brand' : 'border-line text-muted'
        }`}
        >
          {STATUS_LABEL[season.status]}
        </span>
      </div>
      <p className="mt-3 text-sm text-muted">
        {formatDateTime(season.starts_at)} – {formatDateTime(season.ends_at)}
        {showClock ? <span className="mt-1 block font-semibold text-paper tabular-nums">{countdownLabel} {countdown(target, now)}</span> : null}
      </p>
      {finalTable ? <Podium season={season} /> : season.status === 'em_andamento' && season.champions.length > 0 ? (
        <p className="mt-4 text-sm">
          Liderança: <span className="font-semibold">{names(season.champions)}</span>
          <span className="text-muted"> · {formatDecimal(season.champions[0].points)} pontos</span>
        </p>
      ) : null}
    </section>
  )
}

function Podium({ season }: { season: SeasonSummary }) {
  const places = [
    ['Campeão', season.champions],
    ['Vice', season.runners_up],
    ['Terceiro', season.third_place],
  ] as const

  return (
    <div className="mt-4 grid gap-2 sm:grid-cols-3">
      {places.map(([label, people]) => (
        <div key={label} className="rounded-xl border border-line bg-ink px-3 py-3">
          <p className="text-[11px] font-semibold tracking-wider text-muted uppercase">{label}</p>
          <p className="mt-1 font-semibold">{names(people)}</p>
          {people[0] ? <p className="text-sm text-muted tabular-nums">{formatDecimal(people[0].points)} pontos</p> : null}
        </div>
      ))}
    </div>
  )
}

function PlayerSearch({ value, onChange }: { value: string; onChange: (value: string) => void }) {
  return (
    <input
      type="search"
      value={value}
      onChange={(event) => onChange(event.target.value)}
      placeholder="Buscar jogador"
      aria-label="Buscar jogador"
      className="w-full max-w-xs rounded-xl border border-line bg-ink px-3 py-2 text-sm text-paper outline-none placeholder:text-muted focus:border-brand/50"
    />
  )
}

function SeasonTable({
  rows,
  viewerId,
  caption,
  onOpenProfile,
}: {
  rows: SeasonStanding[]
  viewerId: number | null
  caption: string
  onOpenProfile: (userId: number) => void
}) {
  if (rows.length === 0) {
    return <p className="rounded-2xl border border-dashed border-line px-4 py-10 text-center text-sm text-muted">Nenhum usuário encontrado.</p>
  }

  return (
    <div className="overflow-x-auto rounded-2xl border border-line bg-graphite">
      <table className="w-full min-w-[560px] border-collapse text-sm">
        <caption className="sr-only">{caption}</caption>
        <thead>
          <tr className="border-b border-line text-left text-[11px] tracking-wider text-muted uppercase">
            <th scope="col" className="px-3 py-3 font-medium">Pos</th>
            <th scope="col" className="px-3 py-3 font-medium">Jogador</th>
            <th scope="col" className="px-3 py-3 text-center font-medium">Pontos</th>
            <th scope="col" className="px-3 py-3 text-center font-medium">Acertos</th>
            <th scope="col" className="px-3 py-3 text-center font-medium">Aproveitamento</th>
          </tr>
        </thead>
        <tbody>
          {rows.map((row) => {
            const yours = row.you || (viewerId !== null && row.user_id === viewerId)
            return (
              <tr
                key={`${row.position}-${row.user_id ?? row.username}`}
                className={`border-b border-line last:border-b-0 ${yours ? 'bg-brand/10' : ''}`}
              >
                <td className={`px-3 py-3 tabular-nums ${row.position <= 3 || yours ? 'font-semibold text-brand' : 'text-muted'}`}>{row.position}</td>
                <td className="px-3 py-3 font-medium">
                  <span className="flex items-center gap-2">
                    {row.user_id !== null ? (
                      <button type="button" onClick={() => onOpenProfile(row.user_id as number)} aria-label={`Ver perfil de ${row.username}`} className="shrink-0 rounded-lg">
                        <ProfileAvatar avatar={row.avatar} userId={row.user_id} size="sm" />
                      </button>
                    ) : (
                      <span className="inline-flex h-8 w-8 shrink-0 rounded-lg bg-panel" aria-hidden="true" />
                    )}
                    <span className="flex min-w-0 items-center gap-2">
                      <StateFlag code={row.state} labelled />
                      {row.user_id !== null ? (
                        <button type="button" onClick={() => onOpenProfile(row.user_id as number)} className="min-w-0 truncate text-left hover:text-brand">
                          {row.username}
                        </button>
                      ) : (
                        <span className="min-w-0 truncate">{row.username}</span>
                      )}
                      <PatentMark patent={row.ranked?.patent} label={row.ranked?.label ?? null} />
                      {yours ? <span className="shrink-0 text-xs font-semibold text-brand">Você</span> : null}
                    </span>
                  </span>
                </td>
                <td className="px-3 py-3 text-center font-semibold tabular-nums">{formatDecimal(row.points)}</td>
                <td className="px-3 py-3 text-center tabular-nums">{row.hits}</td>
                <td className="px-3 py-3 text-center tabular-nums text-muted">{formatRate(row.rate)}</td>
              </tr>
            )
          })}
        </tbody>
      </table>
    </div>
  )
}

function ScopeButton({ active, onClick, children }: { active: boolean; onClick: () => void; children: string }) {
  return (
    <button
      type="button"
      role="tab"
      aria-selected={active}
      onClick={onClick}
      className={active ? 'rounded-lg bg-panel px-3 py-2 text-sm font-semibold text-paper' : 'rounded-lg px-3 py-2 text-sm font-semibold text-muted hover:text-paper'}
    >
      {children}
    </button>
  )
}

function names(people: SeasonPerson[]): string {
  if (people.length === 0) return '—'
  if (people.length === 1) return people[0].username
  return `${people.slice(0, -1).map((person) => person.username).join(', ')} e ${people[people.length - 1].username}`
}

function formatRate(rate: string | null): string {
  if (rate === null) return '—'
  return `${formatDecimal(rate)}%`
}

function countdown(target: string, now: number): string {
  const diff = new Date(target).getTime() - now
  if (diff <= 0) return '00:00:00'
  const total = Math.floor(diff / 1000)
  const days = Math.floor(total / 86400)
  const hours = Math.floor((total % 86400) / 3600)
  const minutes = Math.floor((total % 3600) / 60)
  const seconds = total % 60
  const clock = [hours, minutes, seconds].map((part) => String(part).padStart(2, '0')).join(':')
  return days > 0 ? `${days}d ${clock}` : clock
}

function PatentSlot({
  sessionPending,
  viewerId,
  ranked,
  board,
  live,
  onEnter,
}: {
  sessionPending: boolean
  viewerId: number | null
  ranked: RankedState
  board: RankedBoard | null
  live: boolean
  onEnter: () => void
}) {
  if (sessionPending || (viewerId !== null && (ranked.status === 'idle' || ranked.status === 'loading' || ranked.viewerId !== viewerId))) {
    return <LoadingSpinner label="Carregando a patente..." />
  }

  if (viewerId === null) {
    return (
      <section className="rounded-2xl border border-line bg-graphite p-4 sm:p-5" aria-label="Patente atual">
        <p className="text-[11px] font-semibold tracking-[0.16em] text-brand uppercase">Sua patente</p>
        <p className="mt-2 text-sm text-muted">Entre para ver a patente, a divisão e a projeção desta temporada.</p>
        <button
          type="button"
          onClick={onEnter}
          className="mt-3 rounded-xl bg-brand px-4 py-2 text-sm font-semibold text-ink hover:bg-brand-strong"
        >
          Entrar
        </button>
      </section>
    )
  }

  if (ranked.status === 'error') {
    return <p className="rounded-2xl border border-dashed border-line px-4 py-6 text-sm text-muted" role="alert">{ranked.message}</p>
  }

  return (
    <section className="rounded-2xl border border-line bg-graphite p-4 sm:p-5" aria-label="Patente atual">
      <p className="text-[11px] font-semibold tracking-[0.16em] text-brand uppercase">Patente atual</p>
      {board?.patent ? (
        <>
          <h2 className="mt-2">
            <PatentMark patent={board.patent.patent} label={board.patent.label} size="lg" />
          </h2>
          <p className="mt-1 text-sm text-muted">
            {board.patent.division === null ? 'Sem divisão' : `Divisão ${board.patent.division}`}
          </p>
        </>
      ) : (
        <h2 className="mt-2 text-xl font-semibold">Sem patente</h2>
      )}
      {board?.season?.role === 'off' ? (
        <p className="mt-3 text-sm text-muted">{board.notice}</p>
      ) : null}
      {live && board?.season ? (
        <p className="mt-3 text-sm text-muted tabular-nums">
          {formatDecimal(board.points ?? '0.00')} pontos nesta temporada
          {board.position !== null ? ` · ${board.position}º na divisão` : ''}
        </p>
      ) : null}
    </section>
  )
}

function PersonalMovement({ entry }: { entry: RankedHistoryEntry | null }) {
  if (entry === null) return null
  const champions = entry.champions.map((champion) => champion.username)

  return (
    <span className="mt-2 block text-sm">
      <span className={`font-semibold ${movementClass(entry.movement)}`}>{MOVEMENT_LABEL[entry.movement]}</span>
      <span className="mt-1 flex flex-wrap items-center gap-2">
        <PatentMark label={entry.patent_before} />
        <span className="text-muted">→</span>
        <PatentMark label={entry.patent_after} />
      </span>
      <span className="mt-1 block text-muted">
        Campeão da divisão: {champions.length === 0 ? 'sem campeão' : champions.join(', ')}
        {entry.division_champion ? ' · você' : ''}
      </span>
    </span>
  )
}

function movementClass(movement: RankedMovement): string {
  if (movement === 'promoted') return 'text-gain'
  if (movement === 'relegated') return 'text-brand'
  return 'text-muted'
}
