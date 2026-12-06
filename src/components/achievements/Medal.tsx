import { useId } from 'react'

export type MedalTier = 'bronze' | 'silver' | 'gold' | 'legend'
export type AchievementCategory =
  | 'primeiros-passos'
  | 'experiencia'
  | 'acertos'
  | 'multiplas'
  | 'pontuacao'
  | 'sequencias'
  | 'temporadas'

const METAL: Record<MedalTier, [string, string]> = {
  bronze: ['#f0b56a', '#8a4e22'],
  silver: ['#f7f9fc', '#7f8da0'],
  gold: ['#ffe7a3', '#c8881b'],
  legend: ['#ffb15a', '#6d4dff'],
}

type MedalProps = {
  category: AchievementCategory
  tier: MedalTier
  unlocked: boolean
  className?: string
}

export function Medal({ category, tier, unlocked, className = 'h-14 w-14' }: MedalProps) {
  const rawId = useId().replace(/:/g, '')
  const [light, dark] = unlocked ? METAL[tier] : ['#3c4454', '#222833']
  const ribbon = unlocked ? '#ff7a1a' : '#313846'
  const ink = unlocked ? '#1a1208' : '#96a2b5'

  return (
    <svg viewBox="0 0 72 72" className={`${className} shrink-0`} aria-hidden="true">
      <defs>
        <linearGradient id={rawId} x1="18" y1="16" x2="58" y2="66">
          <stop offset="0" stopColor={light} />
          <stop offset="1" stopColor={dark} />
        </linearGradient>
      </defs>
      <path d="M24 4h8l4 14-8 8z" fill={ribbon} />
      <path d="M48 4h-8l-4 14 8 8z" fill={unlocked ? '#c4841d' : '#242a36'} />
      <circle cx="36" cy="44" r="24" fill={`url(#${rawId})`} />
      <circle cx="36" cy="44" r="18.5" fill="none" stroke={unlocked ? '#fff7' : '#ffffff22'} strokeWidth="1.6" />
      <Glyph category={category} ink={ink} />
    </svg>
  )
}

function Glyph({ category, ink }: { category: AchievementCategory; ink: string }) {
  switch (category) {
    case 'primeiros-passos':
      return (
        <path d="M31 34h3v16h-3zm3 0h11l-2.2 4.2L45 42.4H34z" fill={ink} />
      )
    case 'experiencia':
      return <path d="M36 34l10 4v6c0 6-4 10-10 12-6-2-10-6-10-12v-6z" fill={ink} />
    case 'acertos':
      return <path d="M28 45l6 6 12-14" fill="none" stroke={ink} strokeWidth="3" strokeLinecap="round" strokeLinejoin="round" />
    case 'multiplas':
      return (
        <>
          <rect x="28" y="36" width="12" height="16" rx="2" fill={ink} opacity="0.55" />
          <rect x="34" y="40" width="12" height="16" rx="2" fill={ink} />
        </>
      )
    case 'pontuacao':
      return <polygon points="36,34 39,41 46,42 41,47 42,54 36,50 30,54 31,47 26,42 33,41" fill={ink} />
    case 'sequencias':
      return <path d="M30 38h14M28 44h16M30 50h14" fill="none" stroke={ink} strokeWidth="3" strokeLinecap="round" />
    case 'temporadas':
      return (
        <>
          <path d="M31 35h10v6c0 3.2-2 5.5-5 5.5S31 44.2 31 41z" fill={ink} />
          <path d="M31 36.5c-3 0-4 2.4-4 4.2 0 1.6 1.2 2.6 2.6 2.6M41 36.5c3 0 4 2.4 4 4.2 0 1.6-1.2 2.6-2.6 2.6" fill="none" stroke={ink} strokeWidth="1.6" />
          <path d="M36 46.5v3.5M32 53h8" fill="none" stroke={ink} strokeWidth="2" strokeLinecap="round" />
        </>
      )
  }
}
