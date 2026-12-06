import { formatOdd } from '../../utils/format.ts'

type OddsButtonProps = {
  label: string
  description: string
  odd: number
  selected: boolean
  disabled?: boolean
  onSelect: () => void
}

export function OddsButton({ label, description, odd, selected, disabled = false, onSelect }: OddsButtonProps) {
  return (
    <button
      type="button"
      aria-pressed={selected}
      aria-disabled={disabled}
      disabled={disabled}
      title={disabled ? 'Esta partida não está aberta para apostas.' : undefined}
      aria-label={`${description}, odd ${formatOdd(odd)}`}
      onClick={onSelect}
      className={`flex h-8 min-w-0 items-center justify-between gap-1 rounded-lg border px-2 transition-colors disabled:cursor-not-allowed disabled:opacity-45 ${
        selected
          ? 'border-brand bg-brand text-ink'
          : 'border-line bg-ink text-paper hover:border-brand/60 disabled:hover:border-line'
      }`}
    >
      <span className={`text-[11px] font-semibold ${selected ? 'text-ink/70' : 'text-muted'}`}>{label}</span>
      <span className={`text-[13px] font-bold tabular-nums ${selected ? 'text-ink' : 'text-brand'}`}>
        {formatOdd(odd)}
      </span>
    </button>
  )
}
