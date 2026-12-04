import { Trash, Ticket, X } from 'lucide-react'
import type { BetSelection } from '../../types/index.ts'
import { formatCredits, formatOdd } from '../../utils/format.ts'

type BetSlipProps = {
  selections: BetSelection[]
  stakeInput: string
  totalOdd: number
  potentialReturn: number | null
  balanceLabel: string
  error: string | null
  submitting: boolean
  retrying: boolean
  locked: boolean
  onStakeChange: (value: string) => void
  onRemove: (matchId: string) => void
  onClear: () => void
  onSimulate: () => void
  onClose: () => void
}

export function BetSlip({
  selections,
  stakeInput,
  totalOdd,
  potentialReturn,
  balanceLabel,
  error,
  submitting,
  retrying,
  locked,
  onStakeChange,
  onRemove,
  onClear,
  onSimulate,
  onClose,
}: BetSlipProps) {
  const selectionLabel =
    selections.length === 0 ? 'Nenhuma seleção' : selections.length === 1 ? '1 seleção' : `${selections.length} seleções`
  const clearDisabled = selections.length === 0 && stakeInput.trim() === ''

  return (
    <div className="flex h-full min-h-0 flex-col bg-graphite">
      <div className="min-h-0 flex-1 overflow-y-auto p-4">
        <div className="mb-4 flex items-start justify-between gap-3">
          <div>
            <p className="text-[11px] font-semibold tracking-[0.16em] text-brand uppercase">Simulação</p>
            <h2 className="text-lg font-semibold">Bilhete</h2>
            <p className="text-xs text-muted">{selectionLabel}</p>
          </div>
          <button
            type="button"
            onClick={onClose}
            aria-label="Fechar bilhete"
            className="rounded-lg p-1 text-muted hover:bg-panel hover:text-paper lg:hidden"
          >
            <X size={18} />
          </button>
        </div>

        <p className="mb-4 text-sm text-muted">
          Saldo disponível{' '}
          <span className="font-semibold text-paper tabular-nums">{balanceLabel}</span>
        </p>

        {selections.length === 0 ? (
          <div className="rounded-xl border border-dashed border-line px-3 py-8 text-center">
            <Ticket className="mx-auto mb-2 text-muted" size={22} aria-hidden="true" />
            <p className="text-sm text-muted">Escolha uma odd para montar o bilhete.</p>
          </div>
        ) : (
          <ul className="space-y-2">
            {selections.map((selection) => (
              <li key={selection.matchId} className="rounded-xl border border-line bg-ink px-3 py-2.5">
                <div className="flex items-start justify-between gap-2">
                  <div className="min-w-0">
                    <p className="text-sm font-medium">{selection.matchLabel}</p>
                    <p className="text-xs text-muted">{selection.competitionName} · Fictício</p>
                    <p className="mt-1 text-sm">{selection.outcomeLabel}</p>
                  </div>
                  <div className="flex items-center gap-1">
                    <span className="text-sm font-semibold text-brand tabular-nums">
                      {formatOdd(selection.odd)}
                    </span>
                    <button
                      type="button"
                      aria-label={`Remover ${selection.matchLabel}`}
                      onClick={() => onRemove(selection.matchId)}
                      className="rounded-lg p-1 text-muted hover:bg-panel hover:text-paper"
                    >
                      <X size={16} />
                    </button>
                  </div>
                </div>
              </li>
            ))}
          </ul>
        )}

        <p className="mt-4 text-xs leading-relaxed text-muted">
          Cada partida aceita uma seleção. Tocar na mesma odd remove; tocar em outra substitui.
        </p>
      </div>

      <div className="shrink-0 space-y-3 border-t border-line p-4">
        <label htmlFor="stake" className="block">
          <span className="mb-1.5 block text-xs font-medium tracking-wide text-muted uppercase">
            Créditos fictícios
          </span>
          <input
            id="stake"
            value={stakeInput}
            disabled={locked}
            onChange={(event) => onStakeChange(event.target.value)}
            onKeyDown={(event) => {
              if (event.key === 'Enter' && !submitting) onSimulate()
            }}
            inputMode="decimal"
            autoComplete="off"
            maxLength={10}
            placeholder="0,00"
            aria-invalid={error !== null}
            aria-describedby={error ? 'slip-error' : undefined}
            className="w-full rounded-xl border border-line bg-ink px-3 py-3 text-lg font-semibold text-paper tabular-nums outline-none placeholder:text-muted disabled:opacity-70"
          />
        </label>
        <p className="text-xs text-muted">Créditos virtuais da conta. Nada será cobrado.</p>

        <dl className="space-y-2 text-sm">
          <div className="flex items-center justify-between gap-3">
            <dt className="text-muted">Odd total</dt>
            <dd className="font-semibold tabular-nums">{totalOdd > 0 ? formatOdd(totalOdd) : '—'}</dd>
          </div>
          <div className="flex items-center justify-between gap-3">
            <dt className="text-muted">Retorno potencial</dt>
            <dd
              className={
                potentialReturn !== null
                  ? 'font-semibold text-gain tabular-nums'
                  : 'font-semibold text-muted tabular-nums'
              }
            >
              {potentialReturn !== null ? formatCredits(potentialReturn) : '—'}
            </dd>
          </div>
        </dl>
        <p className="text-xs leading-relaxed text-muted">
          Estimativa do cupom. A odd, o retorno e o saldo oficiais são os confirmados na conta.
        </p>

        {error ? (
          <p id="slip-error" role="alert" className="rounded-xl border border-red-500/40 bg-red-500/10 px-3 py-2 text-sm text-red-100">
            {error}
          </p>
        ) : null}

        <button
          type="button"
          onClick={onSimulate}
          disabled={submitting}
          aria-busy={submitting}
          className="w-full rounded-xl bg-brand px-4 py-3 text-sm font-semibold text-ink hover:bg-brand-strong disabled:cursor-wait disabled:opacity-70"
        >
          {submitting ? 'Enviando...' : retrying ? 'Tentar novamente' : 'Simular aposta'}
        </button>
        <button
          type="button"
          onClick={onClear}
          disabled={clearDisabled}
          className="inline-flex w-full items-center justify-center gap-2 rounded-xl border border-line px-4 py-3 text-sm font-semibold text-paper hover:border-brand/50 disabled:cursor-not-allowed disabled:opacity-40"
        >
          <Trash size={16} aria-hidden="true" />
          Limpar bilhete
        </button>
      </div>
    </div>
  )
}
