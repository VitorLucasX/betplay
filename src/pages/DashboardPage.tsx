import { useEffect, useState } from 'react'
import { AchievementSummary } from '../components/achievements/AchievementSummary.tsx'
import { PlayerDashboard } from '../components/home/PlayerDashboard.tsx'
import { getAchievements, getDashboard, type AchievementBoard, type PlayerDashboard as DashboardData } from '../services/api.ts'

type DashboardPageProps = {
  viewerId: number | null
  sessionPending: boolean
  onEnter: () => void
  onOpenHistory: () => void
  onOpenAchievements: () => void
}

type DashboardState =
  | { status: 'idle' }
  | { status: 'ready'; viewerId: number; data: DashboardData }
  | { status: 'error'; viewerId: number; message: string }

type AchievementState =
  | { status: 'idle' }
  | { status: 'ready'; viewerId: number; data: AchievementBoard }
  | { status: 'error'; viewerId: number }

export function DashboardPage({ viewerId, sessionPending, onEnter, onOpenHistory, onOpenAchievements }: DashboardPageProps) {
  const [dashboard, setDashboard] = useState<DashboardState>({ status: 'idle' })
  const [achievements, setAchievements] = useState<AchievementState>({ status: 'idle' })

  useEffect(() => {
    if (viewerId === null) return
    let active = true
    const requestedId = viewerId
    getDashboard()
      .then((data) => {
        if (!active) return
        setDashboard({ status: 'ready', viewerId: requestedId, data })
      })
      .catch((error: unknown) => {
        if (!active) return
        setDashboard({
          status: 'error',
          viewerId: requestedId,
          message: error instanceof Error ? error.message : 'Não foi possível carregar o desempenho.',
        })
      })
    return () => {
      active = false
    }
  }, [viewerId])

  useEffect(() => {
    if (viewerId === null) return
    let active = true
    const requestedId = viewerId
    getAchievements()
      .then((data) => {
        if (!active) return
        setAchievements({ status: 'ready', viewerId: requestedId, data })
      })
      .catch(() => {
        if (!active) return
        setAchievements({ status: 'error', viewerId: requestedId })
      })
    return () => {
      active = false
    }
  }, [viewerId])

  const achievementStatus = achievementMode(viewerId, achievements)

  return (
    <PlayerDashboard
      mode={dashboardMode(sessionPending, viewerId, dashboard)}
      data={dashboard.status === 'ready' && dashboard.viewerId === viewerId ? dashboard.data : null}
      message={dashboard.status === 'error' && dashboard.viewerId === viewerId ? dashboard.message : null}
      onEnter={onEnter}
      onHistory={onOpenHistory}
      achievements={
        <AchievementSummary
          status={achievementStatus}
          board={achievements.status === 'ready' && achievements.viewerId === viewerId ? achievements.data : null}
          onOpen={onOpenAchievements}
        />
      }
    />
  )
}

function achievementMode(viewerId: number | null, achievements: AchievementState): 'loading' | 'error' | 'ready' {
  if (achievements.status === 'error' && achievements.viewerId === viewerId) return 'error'
  if (achievements.status === 'ready' && achievements.viewerId === viewerId) return 'ready'
  return 'loading'
}

function dashboardMode(
  sessionPending: boolean,
  viewerId: number | null,
  dashboard: DashboardState,
): 'guest' | 'loading' | 'error' | 'ready' {
  if (sessionPending && viewerId === null) return 'loading'
  if (viewerId === null) return 'guest'
  if (dashboard.status === 'error' && dashboard.viewerId === viewerId) return 'error'
  if (dashboard.status === 'ready' && dashboard.viewerId === viewerId) return 'ready'
  return 'loading'
}
