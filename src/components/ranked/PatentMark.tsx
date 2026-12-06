import { Circle, Crown, Gem, Medal, Shield, Star, Trophy, type LucideIcon } from 'lucide-react'

const RANKS: Record<string, { icon: LucideIcon; color: string }> = {
  Desafiante: { icon: Crown, color: '#f5c451' },
  'Grão-Mestre': { icon: Gem, color: '#c084fc' },
  Mestre: { icon: Star, color: '#8b9cf7' },
  Diamante: { icon: Gem, color: '#67e8f9' },
  Esmeralda: { icon: Gem, color: '#3ddc84' },
  Platina: { icon: Shield, color: '#93c5fd' },
  Ouro: { icon: Trophy, color: '#f0b429' },
  Prata: { icon: Medal, color: '#d5dbe3' },
  Bronze: { icon: Shield, color: '#e08a4b' },
  Ferro: { icon: Circle, color: '#9aa3af' },
}

const SIZE = {
  sm: { icon: 'size-3.5', text: 'text-xs' },
  md: { icon: 'size-4', text: 'text-sm' },
  lg: { icon: 'size-8', text: 'text-3xl' },
} as const

export function PatentMark({
  patent,
  label,
  size = 'sm',
}: {
  patent?: string | null
  label: string | null
  size?: keyof typeof SIZE
}) {
  if (label === null || label === '' || label === 'Sem patente') {
    return <span className="shrink-0 text-xs font-medium text-muted">Sem patente</span>
  }

  const rank = RANKS[patent && patent in RANKS ? patent : rankName(label)]
  const look = SIZE[size]

  if (!rank) {
    return <span className={`shrink-0 font-medium text-muted ${look.text}`}>{label}</span>
  }

  const Icon = rank.icon

  return (
    <span className={`inline-flex shrink-0 items-center gap-1 font-semibold ${look.text}`} style={{ color: rank.color }}>
      <Icon className={look.icon} aria-hidden="true" />
      {label}
    </span>
  )
}

function rankName(label: string): string {
  if (label.startsWith('Grão-Mestre')) return 'Grão-Mestre'
  return label.split(' ')[0] ?? ''
}
