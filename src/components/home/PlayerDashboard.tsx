import type { ReactNode } from 'react'
import { LoadingSpinner } from '../layout/LoadingSpinner.tsx'
import type { PlayerDashboard as Dashboard } from '../../services/api.ts'
import { formatDateTime, formatDecimal } from '../../utils/format.ts'

type PlayerDashboardProps = {
  mode: 'guest' | 'loading' | 'error' | 'ready'
  data: Dashboard | null
  message: string | null
  onEnter: () => void
  onHistory: () => void
  achievements?: ReactNode
}

const RESULT_LABEL = {
  ganho: 'Acerto',
  perdido: 'Erro',
  anulado: 'Anulada',
} as const

export function PlayerDashboard({ mode, data, message, onEnter, onHistory, achievements = null }: PlayerDashboardProps) {
  if (mode === 'guest') {
    return (
      <section className="rounded-2xl border border-line bg-graphite px-4 py-4" aria-label="Desempenho da conta">
        <p className="text-[11px] font-semibold tracking-[0.16em] text-brand uppercase">Sua conta</p>
        <h2 className="mt-1 text-lg font-semibold">Desempenho</h2>
        <p className="mt-1 max-w-md text-sm text-muted">
          Entre para ver suas seleções liquidadas, os pontos e a posição no ranking.
        </p>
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
      <section className="rounded-2xl border border-line bg-graphite px-4 py-4" aria-label="Desempenho da conta">
        <p role="alert" className="text-sm text-muted">{message ?? 'Não foi possível carregar o desempenho.'}</p>
      </section>
    )
  }

  if (mode === 'loading' || data === null) {
    return (
      <LoadingSpinner label="Carregando seu desempenho..." />
    )
  }

  const { selections, points, position, series, recent } = data
  const voids = selections.voids > 0 ? `${selections.voids} anulada${selections.voids === 1 ? '' : 's'} na conta` : 'sem anuladas'

  return (
    <section className="space-y-4" aria-label="Desempenho da conta">
      <div className="flex flex-wrap items-end justify-between gap-3">
        <div>
          <p className="text-[11px] font-semibold tracking-[0.16em] text-brand uppercase">Sua conta</p>
          <h2 className="text-lg font-semibold">Desempenho</h2>
          <p className="mt-1 max-w-xl text-sm text-muted">
            Cada número conta seleções liquidadas, não bilhetes. Anulada vale zero e não é acerto nem erro.
          </p>
        </div>
        <button type="button" onClick={onHistory} className="text-xs font-semibold text-brand hover:text-brand-strong">
          Ver histórico
        </button>
      </div>

      <dl className="grid grid-cols-2 gap-2 sm:grid-cols-4">
        <Stat label="Liquidadas" value={String(selections.settled)} detail={voids} />
        <Stat label="Acertos" value={String(selections.hits)} detail="seleções ganhas" />
        <Stat label="Erros" value={String(selections.misses)} detail="seleções perdidas" />
        <Stat label="Aproveitamento" value={selections.rate === null ? '—' : `${formatDecimal(selections.rate)}%`} detail="acertos sobre liquidadas" />
        <Stat label="Pontos" value={formatDecimal(points)} detail="odd ganha × 10" />
        <Stat label="Ranking geral" value={place(position.general)} detail="entre todos" />
        <Stat
          label="Ranking estadual"
          value={position.state_code === null ? 'Sem UF' : place(position.state)}
          detail={position.state_code ?? 'defina a UF no perfil'}
        />
      </dl>

      {achievements}

      <div className="rounded-2xl border border-line bg-graphite p-4">
        <div className="mb-3 flex items-baseline justify-between gap-3">
          <h3 className="text-sm font-semibold">Evolução dos pontos</h3>
          <p className="text-[11px] text-muted">{grainLabel(series.grain)}</p>
        </div>
        {series.points.length === 0 ? (
          <p className="text-sm text-muted">Nenhuma seleção liquidada ainda.</p>
        ) : (
          <PointsChart grain={series.grain} points={series.points} />
        )}
      </div>

      <div className="rounded-2xl border border-line bg-graphite p-4">
        <div className="mb-2 flex items-baseline justify-between gap-3">
          <h3 className="text-sm font-semibold">Últimas seleções liquidadas</h3>
          <button type="button" onClick={onHistory} className="text-xs font-semibold text-brand hover:text-brand-strong">
            Histórico completo
          </button>
        </div>
        {recent.length === 0 ? (
          <p className="text-sm text-muted">Nenhuma seleção liquidada ainda.</p>
        ) : (
          <ul>
            {recent.map((item) => (
              <li key={item.id} className="grid grid-cols-[minmax(0,1fr)_auto] gap-3 border-b border-line py-2.5 last:border-b-0">
                <div className="min-w-0">
                  <p className="truncate text-sm font-semibold">{item.home_team} x {item.away_team}</p>
                  <p className="truncate text-[11px] text-muted">
                    {formatDateTime(item.counted_at)}
                    {item.result ? ` · ${item.result}` : ''}
                    {' · '}
                    odd {formatDecimal(item.odd)}
                  </p>
                </div>
                <div className="text-right">
                  <p className={`text-xs font-semibold ${item.status === 'ganho' ? 'text-gain' : 'text-muted'}`}>
                    {RESULT_LABEL[item.status]}
                  </p>
                  <p className="text-sm font-semibold tabular-nums">{formatDecimal(item.points)}</p>
                </div>
              </li>
            ))}
          </ul>
        )}
      </div>
    </section>
  )
}

function Stat({ label, value, detail }: { label: string; value: string; detail: string }) {
  return (
    <div className="rounded-2xl border border-line bg-graphite px-3 py-2.5">
      <dt className="text-[10px] font-semibold tracking-wider text-muted uppercase">{label}</dt>
      <dd className="mt-1 text-lg font-semibold tabular-nums">{value}</dd>
      <p className="text-[11px] text-muted">{detail}</p>
    </div>
  )
}

function PointsChart({
  grain,
  points,
}: {
  grain: Dashboard['series']['grain']
  points: Dashboard['series']['points']
}) {
  const max = points.reduce((highest, point) => Math.max(highest, Number(point.cumulative)), 0)

  return (
    <div
      className="overflow-x-auto"
      role="img"
      aria-label={points
        .map((point) => `${periodLabel(grain, point.period)}: ${formatDecimal(point.cumulative)} pontos`)
        .join(', ')}
    >
      <div className="flex h-36 min-w-full items-end gap-2" style={{ minWidth: `${points.length * 52}px` }}>
        {points.map((point) => {
          const ratio = max <= 0 ? 0.12 : Math.max(0.12, Number(point.cumulative) / max)
          return (
            <div key={point.period} className="flex min-w-12 flex-1 flex-col items-center gap-1">
              <span className="text-[10px] tabular-nums text-muted">{formatDecimal(point.cumulative)}</span>
              <div className="flex h-20 w-full items-end">
                <div className="w-full rounded-t-md bg-brand" style={{ height: `${Math.round(ratio * 100)}%` }} />
              </div>
              <span className="text-[10px] text-muted">{periodLabel(grain, point.period)}</span>
            </div>
          )
        })}
      </div>
    </div>
  )
}

function place(position: number | null): string {
  return position === null ? '—' : `${position}º`
}

function grainLabel(grain: Dashboard['series']['grain']): string {
  if (grain === 'week') return 'por semana com seleção'
  if (grain === 'month') return 'por mês com seleção'
  return 'por dia com seleção'
}

function periodLabel(grain: Dashboard['series']['grain'], period: string): string {
  if (grain === 'month') {
    const [year, month] = period.split('-')
    const date = new Date(Date.UTC(Number(year), Number(month) - 1, 1))
    return new Intl.DateTimeFormat('pt-BR', { month: 'short', year: '2-digit', timeZone: 'UTC' }).format(date)
  }

  const [, month, day] = period.split('-')
  const label = `${day}/${month}`
  return grain === 'week' ? `sem. ${label}` : label
}
