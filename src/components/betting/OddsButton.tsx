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
      className={`flex flex-col items-center rounded-xl border px-2 py-2 transition-colors disabled:cursor-not-allowed disabled:opacity-50 ${
        selected
          ? 'border-brand bg-brand text-ink'
          : 'border-line bg-ink text-paper hover:border-brand/60 disabled:hover:border-line'
      }`}
    >
      <span
        className={`text-[10px] font-medium tracking-wide uppercase ${
          selected ? 'text-ink/70' : 'text-muted'
        }`}
      >
        {label}
      </span>
      <span className="text-sm font-semibold tabular-nums">{formatOdd(odd)}</span>
    </button>
  )
}
