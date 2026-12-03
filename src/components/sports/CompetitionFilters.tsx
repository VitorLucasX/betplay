import type { Competition } from '../../types/index.ts'

type CompetitionFiltersProps = {
  competitions: Competition[]
  selectedId: string
  total: number
  counts: Record<string, number>
  onSelect: (id: string) => void
}

export function CompetitionFilters({
  competitions,
  selectedId,
  total,
  counts,
  onSelect,
}: CompetitionFiltersProps) {
  return (
    <div className="flex flex-wrap gap-2" role="group" aria-label="Filtrar por campeonato">
      <FilterChip label="Todos" count={total} selected={selectedId === 'all'} onClick={() => onSelect('all')} />
      {competitions.map((competition) => (
        <FilterChip
          key={competition.id}
          label={competition.name}
          count={counts[competition.id] ?? 0}
          selected={selectedId === competition.id}
          onClick={() => onSelect(competition.id)}
        />
      ))}
    </div>
  )
}

function FilterChip({
  label,
  count,
  selected,
  onClick,
}: {
  label: string
  count: number
  selected: boolean
  onClick: () => void
}) {
  return (
    <button
      type="button"
      aria-pressed={selected}
      aria-label={`${label}, ${count} ${count === 1 ? 'partida' : 'partidas'}`}
      onClick={onClick}
      className={`rounded-full border px-3 py-1.5 text-sm ${
        selected ? 'border-brand bg-brand text-ink' : 'border-line bg-panel text-paper hover:border-brand/50'
      }`}
    >
      {label}
      <span className={`ml-2 tabular-nums ${selected ? 'text-ink/70' : 'text-muted'}`}>{count}</span>
    </button>
  )
}
