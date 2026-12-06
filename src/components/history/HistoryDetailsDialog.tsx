import { useRef, useState } from 'react'
import type { Match } from '../../types/index.ts'
import { TICKET_STATUS_LABEL, type SimulationRecord } from '../../types/history.ts'
import { formatDateTime, formatDecimal } from '../../utils/format.ts'
import { Dialog } from '../layout/Dialog.tsx'

type HistoryDetailsDialogProps = {
  record: SimulationRecord | null
  matches: Match[]
  cancelling: boolean
  onClose: () => void
  onCancel: (ticketId: number) => Promise<void>
}

export function HistoryDetailsDialog({ record, matches, cancelling, onClose, onCancel }: HistoryDetailsDialogProps) {
  const [confirming, setConfirming] = useState(false)
  const [cancelError, setCancelError] = useState<string | null>(null)
  const pendingCancel = useRef(false)

  async function confirmCancel() {
    if (!record || cancelling || pendingCancel.current) return
    pendingCancel.current = true
    setCancelError(null)
    try {
      await onCancel(record.ticketId)
      setConfirming(false)
    } catch (error) {
      setCancelError(error instanceof Error ? error.message : 'Não foi possível cancelar o bilhete.')
    } finally {
      pendingCancel.current = false
    }
  }

  return (
    <Dialog open={record !== null} title="Detalhe do bilhete" onClose={onClose}>
      {record ? (
        <div className="space-y-4">
          {confirming ? (
            <div className="space-y-3">
              <p className="text-sm leading-relaxed text-muted">
                Cancelar o bilhete {record.ticketId} devolve os créditos se as partidas ainda permitirem. A
                conta confirma a operação.
              </p>
              {cancelError ? (
                <p role="alert" className="rounded-xl border border-red-500/40 bg-red-500/10 px-3 py-2 text-sm text-red-100">
                  {cancelError}
                </p>
              ) : null}
              <button
                type="button"
                onClick={() => void confirmCancel()}
                disabled={cancelling}
                className="w-full rounded-xl border border-red-500/40 bg-red-500/10 px-4 py-3 text-sm font-semibold text-red-100 disabled:cursor-wait disabled:opacity-70"
              >
                {cancelling ? 'Cancelando...' : 'Confirmar cancelamento'}
              </button>
              <button
                type="button"
                onClick={() => {
                  setConfirming(false)
                  setCancelError(null)
                }}
                disabled={cancelling}
                className="w-full rounded-xl border border-line px-4 py-3 text-sm font-semibold text-paper hover:border-brand/50 disabled:opacity-70"
              >
                Voltar
              </button>
            </div>
          ) : (
            <>
              <ul className="space-y-2">
                {record.selections.map((selection) => {
                  const crests = crestsFor(selection, matches)
                  return (
                    <li key={selection.id} className="rounded-xl border border-line bg-ink px-3 py-2 text-sm">
                      <div className="flex items-start justify-between gap-3">
                        <span>
                          <span className="flex items-center gap-2 font-medium">
                            {crests?.home ? (
                              <img src={crests.home} alt="" className="h-5 w-5 rounded-full object-contain" />
                            ) : null}
                            {selection.homeTeamName} x {selection.awayTeamName}
                            {crests?.away ? (
                              <img src={crests.away} alt="" className="h-5 w-5 rounded-full object-contain" />
                            ) : null}
                          </span>
                          <span className="text-muted">
                            {selection.competitionName} · {selection.market}
                            {selection.bookmakerName ? ` · ${selection.bookmakerName}` : ''}
                          </span>
                        </span>
                        <span className="font-semibold tabular-nums">{formatDecimal(selection.odd)}</span>
                      </div>
                      <p className="mt-1 text-xs text-muted">
                        {TICKET_STATUS_LABEL[selection.status]}
                        {selection.kickoff ? ` · ${formatDateTime(selection.kickoff)}` : ''}
                        {selection.result ? ` · ${selection.result}` : ''}
                      </p>
                    </li>
                  )
                })}
              </ul>

              <dl className="space-y-2 text-sm">
                <Detail label="Bilhete" value={String(record.ticketId)} />
                <Detail label="Data" value={record.createdAt ? formatDateTime(record.createdAt) : '—'} />
                <Detail label="Status" value={TICKET_STATUS_LABEL[record.status]} />
                {record.settledAt ? <Detail label="Liquidação" value={formatDateTime(record.settledAt)} /> : null}
                {record.cancelledAt ? <Detail label="Cancelamento" value={formatDateTime(record.cancelledAt)} /> : null}
                <Detail label="Valor utilizado" value={formatDecimal(record.stake)} />
                <Detail label="Odd total" value={formatDecimal(record.totalOdd)} />
                <Detail label="Retorno potencial" value={formatDecimal(record.potentialReturn)} gain />
              </dl>

              {record.status === 'pendente' ? (
                <button
                  type="button"
                  onClick={() => {
                    setCancelError(null)
                    setConfirming(true)
                  }}
                  className="w-full rounded-xl border border-line px-4 py-3 text-sm font-semibold text-paper hover:border-brand/50"
                >
                  Cancelar bilhete
                </button>
              ) : null}

              <button
                type="button"
                onClick={onClose}
                className="w-full rounded-xl bg-brand px-4 py-3 text-sm font-semibold text-ink hover:bg-brand-strong"
              >
                Fechar
              </button>
            </>
          )}
        </div>
      ) : null}
    </Dialog>
  )
}

function Detail({ label, value, gain = false }: { label: string; value: string; gain?: boolean }) {
  return (
    <div className="flex justify-between gap-3">
      <dt className="text-muted">{label}</dt>
      <dd className={`text-right font-semibold tabular-nums ${gain ? 'text-gain' : ''}`}>{value}</dd>
    </div>
  )
}

function crestsFor(
  selection: SimulationRecord['selections'][number],
  matches: Match[],
): { home?: string; away?: string } | null {
  const match = matches.find((item) => item.id === String(selection.fixtureId))
  if (!match) return null
  if (match.homeTeam.name !== selection.homeTeamName || match.awayTeam.name !== selection.awayTeamName) return null
  const home = safeCrest(match.homeTeam.crest)
  const away = safeCrest(match.awayTeam.crest)
  if (!home && !away) return null
  return { ...(home ? { home } : {}), ...(away ? { away } : {}) }
}

function safeCrest(value: string | undefined): string | undefined {
  if (!value || !value.startsWith('https://')) return undefined
  return value
}
