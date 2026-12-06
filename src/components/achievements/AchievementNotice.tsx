import { useEffect, useRef, useState } from 'react'
import { getAchievements, markAchievementsSeen, type AchievementMedal } from '../../services/api.ts'
import { Medal, type MedalTier } from './Medal.tsx'

const TIER_RANK: Record<MedalTier, number> = {
  bronze: 1,
  silver: 2,
  gold: 3,
  legend: 4,
}

type AchievementNoticeProps = {
  userId: number | null
  refreshKey: number
}

export function AchievementNotice({ userId, refreshKey }: AchievementNoticeProps) {
  const [toast, setToast] = useState<AchievementMedal[] | null>(null)
  const announced = useRef(new Set<string>())

  useEffect(() => {
    if (userId === null) return
    let active = true

    const pull = () => {
      getAchievements()
        .then((board) => {
          if (!active) return
          const fresh = board.unseen.filter((item) => !announced.current.has(item.code))
          if (fresh.length === 0) return
          fresh.forEach((item) => announced.current.add(item.code))
          setToast(fresh)
          void markAchievementsSeen(fresh.map((item) => item.code)).catch(() => {
            fresh.forEach((item) => announced.current.delete(item.code))
          })
        })
        .catch(() => {})
    }

    pull()
    const timer = window.setInterval(pull, 30_000)
    return () => {
      active = false
      window.clearInterval(timer)
    }
  }, [userId, refreshKey])

  useEffect(() => {
    if (toast === null) return
    const timer = window.setTimeout(() => setToast(null), 8000)
    return () => window.clearTimeout(timer)
  }, [toast])

  if (userId === null || toast === null || toast.length === 0) return null

  const featured = [...toast].sort((left, right) => TIER_RANK[right.tier] - TIER_RANK[left.tier])[0]
  const names = toast.slice(0, 3).map((item) => item.name).join(', ')
  const extra = toast.length > 3 ? ` e mais ${toast.length - 3}` : ''

  return (
    <div
      role="status"
      className="fixed bottom-24 left-1/2 z-40 flex w-[min(24rem,calc(100%-1.5rem))] -translate-x-1/2 items-center gap-3 rounded-2xl border border-brand bg-graphite p-3 shadow-2xl md:bottom-6 md:left-auto md:right-6 md:translate-x-0"
    >
      <Medal category={featured.category} tier={featured.tier} unlocked className="h-14 w-14" />
      <div className="min-w-0 flex-1">
        <p className="text-[11px] font-semibold tracking-[0.14em] text-brand uppercase">
          {toast.length === 1 ? 'Conquista desbloqueada' : `${toast.length} conquistas desbloqueadas`}
        </p>
        <p className="truncate text-sm font-semibold">{toast.length === 1 ? featured.name : `${names}${extra}`}</p>
        {toast.length === 1 ? <p className="line-clamp-2 text-xs text-muted">{featured.description}</p> : null}
      </div>
      <button type="button" onClick={() => setToast(null)} className="text-xs font-semibold text-muted hover:text-paper">
        Fechar
      </button>
    </div>
  )
}
