import type { Team } from '../../types/index.ts'

type TeamBadgeProps = {
  team: Team
  size?: 'sm' | 'md'
}

export function TeamBadge({ team, size = 'md' }: TeamBadgeProps) {
  const sizeClass = size === 'sm' ? 'h-8 w-8 text-[10px]' : 'h-11 w-11 text-xs'

  return (
    <span
      className={`relative grid shrink-0 place-items-center overflow-hidden rounded-[10px] font-bold tracking-wide text-white ring-1 ring-white/15 ${sizeClass}`}
      style={{ backgroundColor: team.primary }}
      title={team.name}
      aria-hidden="true"
    >
      <span className="absolute inset-x-0 bottom-0 h-[32%]" style={{ backgroundColor: team.secondary }} />
      <span className="relative z-10 -translate-y-0.5 drop-shadow-[0_1px_1px_rgba(0,0,0,0.55)]">
        {team.abbreviation}
      </span>
    </span>
  )
}
