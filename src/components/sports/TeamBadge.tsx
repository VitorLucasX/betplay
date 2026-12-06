import { useState } from 'react'
import type { Team } from '../../types/index.ts'

type TeamBadgeProps = {
  team: Team
  size?: 'xs' | 'sm' | 'md'
}

export function TeamBadge({ team, size = 'md' }: TeamBadgeProps) {
  const sizeClass =
    size === 'xs' ? 'h-5 w-5 rounded-md text-[7px]' : size === 'sm' ? 'h-8 w-8 text-[10px]' : 'h-11 w-11 text-xs'
  const [failedCrest, setFailedCrest] = useState<string | null>(null)
  const crest = team.crest && failedCrest !== team.crest ? team.crest : null

  if (crest) {
    return (
      <span
        className={`grid shrink-0 place-items-center overflow-hidden rounded-[10px] bg-panel ring-1 ring-white/15 ${sizeClass}`}
        title={team.name}
        aria-hidden="true"
      >
        <img
          src={crest}
          alt=""
          className="h-[78%] w-[78%] object-contain"
          referrerPolicy="no-referrer"
          onError={() => setFailedCrest(crest)}
        />
      </span>
    )
  }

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
