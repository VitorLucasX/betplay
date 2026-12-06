import { LoadingSpinner } from '../layout/LoadingSpinner.tsx'
import type { AchievementBoard, AchievementMetric } from '../../services/api.ts'
import { formatDecimal } from '../../utils/format.ts'
import { Medal } from './Medal.tsx'

type AchievementSummaryProps = {
  status: 'loading' | 'error' | 'ready'
  board: AchievementBoard | null
  onOpen: () => void
}

export function AchievementSummary({ status, board, onOpen }: AchievementSummaryProps) {
  if (status === 'error') {
    return (
      <div className="rounded-2xl border border-line bg-graphite px-4 py-3">
        <p className="text-sm text-muted">Não foi possível carregar as conquistas.</p>
        <button type="button" onClick={onOpen} className="mt-2 text-xs font-semibold text-brand hover:text-brand-strong">
          Abrir conquistas
        </button>
      </div>
    )
  }

  if (status === 'loading' || board === null) {
    return <LoadingSpinner label="Carregando conquistas..." />
  }

  const next = board.next
  const width = next === null ? 100 : Math.max(0, Math.min(100, Number(next.progress)))

  return (
    <div className="rounded-2xl border border-line bg-graphite p-4">
      <div className="flex items-start justify-between gap-3">
        <div>
          <p className="text-[11px] font-semibold tracking-[0.16em] text-brand uppercase">Conquistas</p>
          <p className="mt-1 text-sm font-semibold">
            {board.unlocked} de {board.total}
            <span className="font-medium text-muted"> · {formatDecimal(board.percent)}%</span>
          </p>
        </div>
        <button type="button" onClick={onOpen} className="text-xs font-semibold text-brand hover:text-brand-strong">
          Ver todas
        </button>
      </div>
      {next === null ? (
        <p className="mt-3 text-sm text-muted">Todas as medalhas desta temporada estão com você.</p>
      ) : (
        <div className="mt-3 flex items-center gap-3">
          <Medal category={next.category} tier={next.tier} unlocked={false} className="h-11 w-11 opacity-80" />
          <div className="min-w-0 flex-1">
            <p className="truncate text-sm font-semibold">Próxima: {next.name}</p>
            <p className="truncate text-[11px] text-muted">
              {next.criterion} · {metricText(next.metric, next.current)} de {metricText(next.metric, next.target)}
            </p>
            <div className="mt-2 h-1.5 overflow-hidden rounded-full bg-ink">
              <div className="h-full rounded-full bg-brand" style={{ width: `${width}%` }} />
            </div>
          </div>
        </div>
      )}
    </div>
  )
}

function metricText(metric: AchievementMetric, value: string): string {
  return metric === 'points' ? formatDecimal(value) : value
}
