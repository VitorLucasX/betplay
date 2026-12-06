import { useEffect, useState } from 'react'
import { LoadingSpinner } from '../components/layout/LoadingSpinner.tsx'
import { Medal } from '../components/achievements/Medal.tsx'
import { getAchievements, type AchievementBoard, type AchievementItem } from '../services/api.ts'
import { formatDateTime, formatDecimal } from '../utils/format.ts'

type AchievementsPageProps = {
  viewerId: number | null
  sessionPending: boolean
  onEnter: () => void
}

type BoardState =
  | { status: 'idle' }
  | { status: 'ready'; viewerId: number; data: AchievementBoard }
  | { status: 'error'; viewerId: number; message: string }

export function AchievementsPage({ viewerId, sessionPending, onEnter }: AchievementsPageProps) {
  const [board, setBoard] = useState<BoardState>({ status: 'idle' })

  useEffect(() => {
    if (viewerId === null) return
    let active = true
    const requestedId = viewerId
    getAchievements()
      .then((data) => {
        if (!active) return
        setBoard({ status: 'ready', viewerId: requestedId, data })
      })
      .catch((error: unknown) => {
        if (!active) return
        setBoard({
          status: 'error',
          viewerId: requestedId,
          message: error instanceof Error ? error.message : 'Não foi possível carregar as conquistas.',
        })
      })
    return () => {
      active = false
    }
  }, [viewerId])

  const mode = pageMode(sessionPending, viewerId, board)

  if (mode === 'guest') {
    return (
      <section className="rounded-2xl border border-line bg-graphite px-4 py-4">
        <p className="text-[11px] font-semibold tracking-[0.16em] text-brand uppercase">Medalhas</p>
        <h2 className="mt-1 text-lg font-semibold">Suas conquistas</h2>
        <p className="mt-1 max-w-md text-sm text-muted">Entre para ver as medalhas da sua conta.</p>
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

  if (mode === 'error') {
    return (
      <p role="alert" className="rounded-2xl border border-line bg-graphite px-4 py-4 text-sm text-muted">
        {board.status === 'error' ? board.message : 'Não foi possível carregar as conquistas.'}
      </p>
    )
  }

  if (mode === 'loading' || board.status !== 'ready') {
    return <LoadingSpinner label="Carregando conquistas..." />
  }

  const data = board.data

  return (
    <div className="space-y-4">
      <dl className="grid grid-cols-3 gap-2">
        <Summary label="Desbloqueadas" value={String(data.unlocked)} />
        <Summary label="Disponíveis" value={String(data.total)} />
        <Summary label="Conclusão" value={`${formatDecimal(data.percent)}%`} />
      </dl>
      {data.categories.map((category) => (
        <section key={category.id} className="space-y-2">
          <h2 className="text-sm font-semibold">{category.label}</h2>
          <ul className="grid gap-2 sm:grid-cols-2">
            {category.achievements.map((item) => (
              <AchievementCard key={item.code} item={item} />
            ))}
          </ul>
        </section>
      ))}
    </div>
  )
}

function AchievementCard({ item }: { item: AchievementItem }) {
  const unlocked = item.unlocked_at !== null
  const width = Math.max(0, Math.min(100, Number(item.progress)))

  return (
    <li className={`flex gap-3 rounded-2xl border p-3 ${unlocked ? 'border-brand/40 bg-graphite' : 'border-line bg-panel'}`}>
      <Medal category={item.category} tier={item.tier} unlocked={unlocked} className={`h-14 w-14 ${unlocked ? '' : 'opacity-70'}`} />
      <div className="min-w-0 flex-1">
        <p className={`text-sm font-semibold ${unlocked ? 'text-paper' : 'text-muted'}`}>{item.name}</p>
        <p className="text-xs text-muted">{item.description}</p>
        <p className="mt-1 text-[11px] font-semibold tracking-wide text-muted uppercase">{item.criterion}</p>
        {unlocked ? (
          <p className="mt-1 text-[11px] text-brand">Desbloqueada em {formatDateTime(item.unlocked_at ?? '')}</p>
        ) : (
          <>
            <p className="mt-1 text-[11px] text-muted">
              {metricText(item.metric, item.current)} de {metricText(item.metric, item.target)}
            </p>
            <div className="mt-1.5 h-1.5 overflow-hidden rounded-full bg-ink">
              <div className="h-full rounded-full bg-brand/70" style={{ width: `${width}%` }} />
            </div>
          </>
        )}
      </div>
    </li>
  )
}

function Summary({ label, value }: { label: string; value: string }) {
  return (
    <div className="rounded-2xl border border-line bg-graphite px-3 py-2.5">
      <dt className="text-[10px] font-semibold tracking-wider text-muted uppercase">{label}</dt>
      <dd className="mt-1 text-lg font-semibold tabular-nums">{value}</dd>
    </div>
  )
}

function pageMode(
  sessionPending: boolean,
  viewerId: number | null,
  board: BoardState,
): 'guest' | 'loading' | 'error' | 'ready' {
  if (sessionPending && viewerId === null) return 'loading'
  if (viewerId === null) return 'guest'
  if (board.status === 'error' && board.viewerId === viewerId) return 'error'
  if (board.status === 'ready' && board.viewerId === viewerId) return 'ready'
  return 'loading'
}

function metricText(metric: AchievementItem['metric'], value: string): string {
  return metric === 'points' ? formatDecimal(value) : value
}
