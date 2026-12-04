import { useMemo, useState } from 'react'
import type { WalletMovement } from '../../services/api.ts'
import type { Match } from '../../types/index.ts'
import { TICKET_STATUS_LABEL, TICKET_STATUSES, type SimulationRecord, type TicketStatus } from '../../types/history.ts'
import { formatDateTime, formatDecimal, isSameSaoPauloDay } from '../../utils/format.ts'
import { SectionHeading } from '../sports/SectionHeading.tsx'
import { HistoryDetailsDialog } from './HistoryDetailsDialog.tsx'

type StatusFilter = 'all' | TicketStatus
type PeriodFilter = 'all' | 'today' | 'week' | 'month'
type HistoryStatus = 'guest' | 'loading' | 'ready' | 'error'

type HistoryBoardProps = {
  records: SimulationRecord[]
  entries: WalletMovement[]
  status: HistoryStatus
  error: string | null
  entriesError: string | null
  query: string
  matches: Match[]
  cancellingId: number | null
  onCancel: (ticketId: number) => Promise<void>
}

const statusFilters: { id: StatusFilter; label: string }[] = [
  { id: 'all', label: 'Todos' },
  ...TICKET_STATUSES.map((status) => ({ id: status, label: TICKET_STATUS_LABEL[status] })),
]

const periodFilters: { id: PeriodFilter; label: string }[] = [
  { id: 'all', label: 'Todo o período' },
  { id: 'today', label: 'Hoje' },
  { id: 'week', label: '7 dias' },
  { id: 'month', label: '30 dias' },
]

const entryLabels: Record<WalletMovement['type'], string> = {
  credito_inicial: 'Crédito inicial',
  debito_aposta: 'Aposta',
  devolucao_cancelamento: 'Devolução por cancelamento',
  devolucao_anulacao: 'Devolução por anulação',
  credito_aposta_ganha: 'Aposta ganha',
}

export function HistoryBoard({
  records,
  entries,
  status,
  error,
  entriesError,
  query,
  matches,
  cancellingId,
  onCancel,
}: HistoryBoardProps) {
  const [filter, setFilter] = useState<StatusFilter>('all')
  const [period, setPeriod] = useState<PeriodFilter>('all')
  const [selectedId, setSelectedId] = useState<number | null>(null)

  const visible = useMemo(
    () => records.filter((record) => matchesFilters(record, filter, period, query)),
    [records, filter, period, query],
  )
  const selected = records.find((record) => record.ticketId === selectedId) ?? null
  const recordLabel = records.length === 100 ? 'Últimos 100 bilhetes' : `${records.length} bilhetes`

  if (status === 'guest') {
    return (
      <p className="rounded-2xl border border-dashed border-line px-4 py-10 text-center text-sm text-muted">
        Entre na conta para ver os bilhetes e as movimentações.
      </p>
    )
  }

  if (status === 'loading' && records.length === 0) {
    return (
      <p className="rounded-2xl border border-dashed border-line px-4 py-10 text-center text-sm text-muted">
        Carregando bilhetes da conta...
      </p>
    )
  }

  return (
    <div className="flex flex-col gap-6">
      <section>
        <SectionHeading kicker="Conta" title="Bilhetes" aside={recordLabel} />
        <p className="mb-3 text-xs text-muted">Histórico dos últimos 100 bilhetes da conta.</p>
        {error ? (
          <p role="alert" className="mb-3 rounded-2xl border border-dashed border-line px-4 py-3 text-sm text-muted">
            {records.length === 0 ? error : `Não foi possível atualizar os bilhetes. ${error}`}
          </p>
        ) : null}
        <div className="grid gap-3 sm:grid-cols-2">
          <article className="rounded-2xl border border-line bg-graphite px-4 py-4">
            <p className="text-xs font-medium text-muted">Bilhetes carregados</p>
            <p className="mt-1 text-2xl font-semibold tabular-nums">{records.length}</p>
          </article>
          <article className="rounded-2xl border border-line bg-graphite px-4 py-4">
            <p className="text-xs font-medium text-muted">Créditos utilizados</p>
            <p className="mt-1 text-2xl font-semibold tabular-nums">{formatDecimal(sumMoney(records.map((record) => record.stake)))}</p>
          </article>
        </div>
      </section>

      <div className="flex flex-col gap-3">
        <div className="flex flex-wrap gap-2" role="group" aria-label="Filtrar por status">
          {statusFilters.map((item) => (
            <FilterChip key={item.id} label={item.label} selected={filter === item.id} onClick={() => setFilter(item.id)} />
          ))}
        </div>
        <div className="flex flex-wrap gap-2" role="group" aria-label="Filtrar por período">
          {periodFilters.map((item) => (
            <FilterChip key={item.id} label={item.label} selected={period === item.id} onClick={() => setPeriod(item.id)} />
          ))}
        </div>
      </div>

      {visible.length === 0 ? (
        <p className="rounded-2xl border border-dashed border-line px-4 py-10 text-center text-sm text-muted">
          {error && records.length === 0
            ? 'Os bilhetes não puderam ser carregados.'
            : records.length === 0
              ? 'Nenhum bilhete na conta.'
              : 'Nenhum bilhete encontrado para os filtros atuais.'}
        </p>
      ) : (
        <div className="overflow-hidden rounded-2xl border border-line bg-graphite">
          {visible.map((record) => (
            <button
              key={record.ticketId}
              type="button"
              onClick={() => setSelectedId(record.ticketId)}
              className="flex w-full flex-col gap-3 border-b border-line p-4 text-left last:border-b-0 hover:bg-white/3 sm:flex-row sm:items-center sm:justify-between"
            >
              <span>
                <span className="block text-sm font-medium">
                  {record.createdAt ? formatDateTime(record.createdAt) : 'Bilhete sem data'}
                </span>
                <span className="mt-1 flex flex-wrap items-center gap-2 text-xs text-muted">
                  <span>{selectionLabel(record.selections.length)}</span>
                  <span className="rounded-full border border-brand/40 px-1.5 py-0.5 text-[10px] font-semibold tracking-wide text-brand uppercase">
                    {TICKET_STATUS_LABEL[record.status]}
                  </span>
                </span>
              </span>
              <span className="grid grid-cols-3 gap-3 text-sm sm:min-w-[280px]">
                <Metric label="Odd total" value={formatDecimal(record.totalOdd)} />
                <Metric label="Utilizado" value={formatDecimal(record.stake)} />
                <Metric label="Retorno" value={formatDecimal(record.potentialReturn)} positive />
              </span>
            </button>
          ))}
        </div>
      )}

      <section>
        <SectionHeading kicker="Carteira" title="Movimentações" aside="Últimos 100 lançamentos" />
        {entriesError ? (
          <p role="alert" className="mb-3 rounded-2xl border border-dashed border-line px-4 py-3 text-sm text-muted">
            {entries.length === 0 ? entriesError : `Não foi possível atualizar as movimentações. ${entriesError}`}
          </p>
        ) : null}
        {entries.length === 0 ? (
          <p className="rounded-2xl border border-dashed border-line px-4 py-10 text-center text-sm text-muted">
            {entriesError ? 'As movimentações não puderam ser carregadas.' : 'Nenhuma movimentação na conta.'}
          </p>
        ) : (
          <div className="overflow-hidden rounded-2xl border border-line bg-graphite">
            {entries.map((entry) => {
              const debit = entry.type === 'debito_aposta'
              return (
                <div key={entry.id} className="flex items-center justify-between gap-3 border-b border-line px-4 py-3 last:border-b-0">
                  <span>
                    <span className="block text-sm font-medium">{entryLabels[entry.type]}</span>
                    <span className="text-xs text-muted">
                      {entry.created_at ? formatDateTime(entry.created_at) : 'Sem data'}
                      {entry.ticket_id ? ` · Bilhete ${entry.ticket_id}` : ''}
                    </span>
                  </span>
                  <span className="text-right">
                    <span className={`block text-sm font-semibold tabular-nums ${debit ? '' : 'text-gain'}`}>
                      {debit ? '−' : '+'} {formatDecimal(entry.amount)}
                    </span>
                    <span className="text-xs text-muted tabular-nums">Saldo {formatDecimal(entry.balance_after)}</span>
                  </span>
                </div>
              )
            })}
          </div>
        )}
      </section>

      <HistoryDetailsDialog
        key={selected?.ticketId ?? 'fechado'}
        record={selected}
        matches={matches}
        cancelling={cancellingId === selected?.ticketId}
        onClose={() => setSelectedId(null)}
        onCancel={onCancel}
      />
    </div>
  )
}

function FilterChip({ label, selected, onClick }: { label: string; selected: boolean; onClick: () => void }) {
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

function matchesFilters(record: SimulationRecord, status: StatusFilter, period: PeriodFilter, query: string, now = new Date()): boolean {
  if (status !== 'all' && record.status !== status) return false
  if (!matchesPeriod(record.createdAt, period, now)) return false
  const normalized = query.trim().toLocaleLowerCase('pt-BR')
  if (!normalized) return true
  const haystack = record.selections
    .flatMap((selection) => [selection.homeTeamName, selection.awayTeamName, selection.competitionName, selection.market])
    .join(' ')
    .toLocaleLowerCase('pt-BR')
  return haystack.includes(normalized)
}

function matchesPeriod(iso: string | null, period: PeriodFilter, now: Date): boolean {
  if (period === 'all') return true
  if (!iso) return false
  if (period === 'today') return isSameSaoPauloDay(iso, now)
  const days = period === 'week' ? 7 : 30
  const time = new Date(iso).getTime()
  return time >= now.getTime() - days * 24 * 60 * 60 * 1000
}

function sumMoney(values: string[]): string {
  let cents = 0
  for (const value of values) {
    const match = /^(\d+)\.(\d{2})$/.exec(value)
    if (!match) continue
    cents += Number(match[1]) * 100 + Number(match[2])
  }
  const whole = Math.floor(cents / 100)
  const fraction = String(cents % 100).padStart(2, '0')
  return `${whole}.${fraction}`
}
