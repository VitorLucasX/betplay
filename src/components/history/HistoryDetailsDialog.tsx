import type { SimulationRecord } from '../../types/history.ts'
import { formatCredits, formatDateTime, formatOdd } from '../../utils/format.ts'
import { Dialog } from '../layout/Dialog.tsx'

type HistoryDetailsDialogProps = {
  record: SimulationRecord | null
  onClose: () => void
}

export function HistoryDetailsDialog({ record, onClose }: HistoryDetailsDialogProps) {
  return (
    <Dialog open={record !== null} title="Detalhes da simulação" onClose={onClose}>
      {record ? (
        <div className="space-y-4">
          <ul className="space-y-2">
            {record.selections.map((selection) => (
              <li
                key={selection.matchId}
                className="flex items-start justify-between gap-3 rounded-xl border border-line bg-ink px-3 py-2 text-sm"
              >
                <span>
                  <span className="block font-medium">
                    {selection.homeTeamName} x {selection.awayTeamName}
                  </span>
                  <span className="text-muted">
                    {selection.competitionName} · {selection.market} · Fictício
                  </span>
                </span>
                <span className="font-semibold tabular-nums">{formatOdd(selection.odd)}</span>
              </li>
            ))}
          </ul>

          <dl className="space-y-2 text-sm">
            <div className="flex justify-between gap-3">
              <dt className="text-muted">Data da simulação</dt>
              <dd className="text-right font-semibold">{formatDateTime(record.createdAt)}</dd>
            </div>
            <div className="flex justify-between gap-3">
              <dt className="text-muted">Status</dt>
              <dd className="font-semibold">{record.status}</dd>
            </div>
            <div className="flex justify-between gap-3">
              <dt className="text-muted">Valor utilizado</dt>
              <dd className="font-semibold tabular-nums">{formatCredits(record.stake)}</dd>
            </div>
            <div className="flex justify-between gap-3">
              <dt className="text-muted">Odd total</dt>
              <dd className="font-semibold tabular-nums">{formatOdd(record.totalOdd)}</dd>
            </div>
            <div className="flex justify-between gap-3">
              <dt className="text-muted">Retorno potencial</dt>
              <dd className="font-semibold text-gain tabular-nums">{formatCredits(record.potentialReturn)}</dd>
            </div>
          </dl>

          <p className="text-xs text-muted">Identificador {record.id}</p>

          <button
            type="button"
            onClick={onClose}
            className="w-full rounded-xl bg-brand px-4 py-3 text-sm font-semibold text-ink hover:bg-brand-strong"
          >
            Fechar
          </button>
        </div>
      ) : null}
    </Dialog>
  )
}
