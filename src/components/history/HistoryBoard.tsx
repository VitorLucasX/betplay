import { useMemo, useState } from 'react'
import { Trash } from 'lucide-react'
import type { SimulationRecord, SimulationStatus } from '../../types/history.ts'
import { formatCredits, formatDateTime, formatOdd, isSameSaoPauloDay, roundCredits } from '../../utils/format.ts'
import { Dialog } from '../layout/Dialog.tsx'
import { SectionHeading } from '../sports/SectionHeading.tsx'
import { HistoryDetailsDialog } from './HistoryDetailsDialog.tsx'

type StatusFilter = 'all' | SimulationStatus
type PeriodFilter = 'all' | 'today' | 'week' | 'month'

type HistoryBoardProps = {
  records: SimulationRecord[]
  query: string
  onClear: () => void
}

const statusFilters: { id: StatusFilter; label: string }[] = [
  { id: 'all', label: 'Todos' },
  { id: 'Pendente', label: 'Pendente' },
]

const periodFilters: { id: PeriodFilter; label: string }[] = [
  { id: 'all', label: 'Todo o período' },
  { id: 'today', label: 'Hoje' },
  { id: 'week', label: '7 dias' },
  { id: 'month', label: '30 dias' },
]

export function HistoryBoard({ records, query, onClear }: HistoryBoardProps) {
  const [status, setStatus] = useState<StatusFilter>('all')
  const [period, setPeriod] = useState<PeriodFilter>('all')
  const [selectedId, setSelectedId] = useState<string | null>(null)
  const [confirmClear, setConfirmClear] = useState(false)

  const visible = useMemo(
    () => records.filter((record) => matchesFilters(record, status, period, query)),
    [records, status, period, query],
  )

  const totalStake = roundCredits(records.reduce((sum, record) => sum + record.stake, 0))
  const selected = records.find((record) => record.id === selectedId) ?? null
  const recordLabel = records.length === 1 ? '1 registro fictício' : `${records.length} registros fictícios`

  function confirmAndClear() {
    onClear()
    setSelectedId(null)
    setConfirmClear(false)
  }

  return (
    <div className="flex flex-col gap-6">
      <section>
        <SectionHeading kicker="Registros" title="Simulações" aside={recordLabel} />
        <div className="grid gap-3 sm:grid-cols-2">
          <article className="rounded-2xl border border-line bg-graphite px-4 py-4">
            <p className="text-xs font-medium text-muted">Total de simulações</p>
            <p className="mt-1 text-2xl font-semibold tabular-nums">{records.length}</p>
          </article>
          <article className="rounded-2xl border border-line bg-graphite px-4 py-4">
            <p className="text-xs font-medium text-muted">Total de créditos utilizados</p>
            <p className="mt-1 text-2xl font-semibold tabular-nums">{formatCredits(totalStake)}</p>
          </article>
        </div>
      </section>

      <div className="flex flex-col gap-3">
        <div className="flex flex-wrap gap-2" role="group" aria-label="Filtrar por status">
          {statusFilters.map((filter) => (
            <FilterChip
              key={filter.id}
              label={filter.label}
              selected={status === filter.id}
              onClick={() => setStatus(filter.id)}
            />
          ))}
        </div>
        <div className="flex flex-wrap gap-2" role="group" aria-label="Filtrar por período">
          {periodFilters.map((filter) => (
            <FilterChip
              key={filter.id}
              label={filter.label}
              selected={period === filter.id}
              onClick={() => setPeriod(filter.id)}
            />
          ))}
        </div>
      </div>

      {visible.length === 0 ? (
        <p className="rounded-2xl border border-dashed border-line px-4 py-10 text-center text-sm text-muted">
          {records.length === 0
            ? 'Nenhuma simulação registrada.'
            : 'Nenhuma simulação encontrada para os filtros atuais.'}
        </p>
      ) : (
        <div className="overflow-hidden rounded-2xl border border-line bg-graphite">
          {visible.map((record) => (
            <button
              key={record.id}
              type="button"
              onClick={() => setSelectedId(record.id)}
              className="flex w-full flex-col gap-3 border-b border-line p-4 text-left last:border-b-0 hover:bg-white/3 sm:flex-row sm:items-center sm:justify-between"
            >
              <span>
                <span className="block text-sm font-medium">{formatDateTime(record.createdAt)}</span>
                <span className="mt-1 flex flex-wrap items-center gap-2 text-xs text-muted">
                  <span>{selectionLabel(record.selections.length)}</span>
                  <span className="rounded-full border border-brand/40 px-1.5 py-0.5 text-[10px] font-semibold tracking-wide text-brand uppercase">
                    {record.status}
                  </span>
                </span>
              </span>
              <span className="grid grid-cols-3 gap-3 text-sm sm:min-w-[280px]">
                <Metric label="Odd total" value={formatOdd(record.totalOdd)} />
                <Metric label="Utilizado" value={formatCredits(record.stake)} />
                <Metric label="Retorno" value={formatCredits(record.potentialReturn)} positive />
              </span>
            </button>
          ))}
        </div>
      )}

      <div className="flex justify-end">
        <button
          type="button"
          onClick={() => setConfirmClear(true)}
          disabled={records.length === 0}
          className="inline-flex items-center gap-2 rounded-xl border border-line px-4 py-2.5 text-sm font-semibold text-paper hover:border-brand/50 disabled:cursor-not-allowed disabled:opacity-40"
        >
          <Trash size={16} aria-hidden="true" />
          Limpar histórico
        </button>
      </div>

      <HistoryDetailsDialog record={selected} onClose={() => setSelectedId(null)} />

      <Dialog open={confirmClear} title="Limpar histórico" onClose={() => setConfirmClear(false)}>
        <p className="text-sm leading-relaxed text-muted">
          As simulações registradas serão apagadas deste navegador. O saldo de créditos fictícios não será
          alterado.
        </p>
        <div className="mt-5 flex flex-col gap-2">
          <button
            type="button"
            onClick={confirmAndClear}
            className="w-full rounded-xl border border-red-500/40 bg-red-500/10 px-4 py-3 text-sm font-semibold text-red-100"
          >
            Apagar histórico
          </button>
          <button
            type="button"
            onClick={() => setConfirmClear(false)}
            className="w-full rounded-xl border border-line px-4 py-3 text-sm font-semibold text-paper hover:border-brand/50"
          >
            Cancelar
          </button>
        </div>
      </Dialog>
    </div>
  )
}

function FilterChip({
  label,
  selected,
  onClick,
}: {
  label: string
  selected: boolean
  onClick: () => void
}) {
  return (
    <button
      type="button"
      aria-pressed={selected}
      onClick={onClick}
      className={`rounded-full border px-3 py-1.5 text-sm ${
        selected ? 'border-brand bg-brand text-ink' : 'border-line bg-panel text-paper hover:border-brand/50'
      }`}
    >
      {label}
    </button>
  )
}

function Metric({ label, value, positive = false }: { label: string; value: string; positive?: boolean }) {
  return (
    <span>
      <span className="block text-[10px] font-medium tracking-wide text-muted uppercase">{label}</span>
      <span className={`font-semibold tabular-nums ${positive ? 'text-gain' : ''}`}>{value}</span>
    </span>
  )
}

function selectionLabel(count: number): string {
  return count === 1 ? '1 seleção' : `${count} seleções`
}

function matchesFilters(
  record: SimulationRecord,
  status: StatusFilter,
  period: PeriodFilter,
  query: string,
  now = new Date(),
): boolean {
  if (status !== 'all' && record.status !== status) return false
  if (!matchesPeriod(record.createdAt, period, now)) return false

  const normalized = query.trim().toLocaleLowerCase('pt-BR')
  if (!normalized) return true

  const haystack = record.selections
    .flatMap((selection) => [
      selection.homeTeamName,
      selection.awayTeamName,
      selection.competitionName,
      selection.market,
    ])
    .join(' ')
    .toLocaleLowerCase('pt-BR')

  return haystack.includes(normalized)
}

function matchesPeriod(iso: string, period: PeriodFilter, now: Date): boolean {
  if (period === 'all') return true
  if (period === 'today') return isSameSaoPauloDay(iso, now)
  const days = period === 'week' ? 7 : 30
  const time = new Date(iso).getTime()
  return time >= now.getTime() - days * 24 * 60 * 60 * 1000
}
