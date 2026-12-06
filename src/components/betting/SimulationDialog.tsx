import { Check } from 'lucide-react'
import type { SimulationReceipt } from '../../types/index.ts'
import { formatDateTime, formatDecimal } from '../../utils/format.ts'
import { Dialog } from '../layout/Dialog.tsx'

type SimulationDialogProps = {
  receipt: SimulationReceipt | null
  onClose: () => void
}

export function SimulationDialog({ receipt, onClose }: SimulationDialogProps) {
  return (
    <Dialog open={receipt !== null} title="Aposta registrada" onClose={onClose}>
      {receipt ? (
        <div className="space-y-4">
          <div className="flex items-start gap-3">
            <span className="grid h-10 w-10 shrink-0 place-items-center rounded-full bg-gain/15 text-gain">
              <Check size={20} aria-hidden="true" />
            </span>
            <p className="text-sm leading-relaxed text-muted">
              {receipt.balanceAfter
                ? 'A aposta foi registrada na conta. O saldo abaixo é o da carteira.'
                : 'A aposta foi registrada na conta, mas o saldo não pôde ser atualizado agora.'}{' '}
              {receipt.createdAt ? `Registrada em ${formatDateTime(receipt.createdAt)}.` : null}
            </p>
          </div>

          <ul className="space-y-2">
            {receipt.selections.map((selection) => (
              <li
                key={selection.fixtureId}
                className="flex items-start justify-between gap-3 rounded-xl border border-line bg-ink px-3 py-2 text-sm"
              >
                <span>
                  <span className="block font-medium">{selection.matchLabel}</span>
                  <span className="text-muted">
                    {selection.outcomeLabel} · {selection.bookmaker ?? 'Pré-jogo'}
                  </span>
                </span>
                <span className="font-semibold tabular-nums">{formatDecimal(selection.odd)}</span>
              </li>
            ))}
          </ul>

          <dl className="space-y-2 text-sm">
            <div className="flex justify-between gap-3">
              <dt className="text-muted">Créditos utilizados</dt>
              <dd className="font-semibold tabular-nums">{formatDecimal(receipt.stake)}</dd>
            </div>
            <div className="flex justify-between gap-3">
              <dt className="text-muted">Odd total</dt>
              <dd className="font-semibold tabular-nums">{formatDecimal(receipt.totalOdd)}</dd>
            </div>
            <div className="flex justify-between gap-3">
              <dt className="text-muted">Retorno potencial</dt>
              <dd className="font-semibold text-gain tabular-nums">{formatDecimal(receipt.potentialReturn)}</dd>
            </div>
            <div className="flex justify-between gap-3">
              <dt className="text-muted">Saldo da conta</dt>
              <dd className="font-semibold tabular-nums">
                {receipt.balanceAfter ? formatDecimal(receipt.balanceAfter) : 'indisponível'}
              </dd>
            </div>
          </dl>

          <p className="text-xs text-muted">Bilhete {receipt.ticketId}</p>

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
