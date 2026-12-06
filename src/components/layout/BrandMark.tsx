import { Play } from 'lucide-react'

type BrandMarkProps = {
  size?: 'sm' | 'lg'
}

export function BrandMark({ size = 'sm' }: BrandMarkProps) {
  const large = size === 'lg'

  return (
    <span className="inline-flex items-center gap-2.5">
      <span
        className={`grid place-items-center rounded-lg bg-brand text-ink ${large ? 'h-12 w-12' : 'h-9 w-9'}`}
      >
        <Play size={large ? 22 : 16} fill="currentColor" aria-hidden="true" />
      </span>
      <span className={`font-extrabold tracking-[0.08em] ${large ? 'text-2xl' : 'text-[15px]'}`}>
        BET <span className="text-brand">PLAY</span>
      </span>
    </span>
  )
}
