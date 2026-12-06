import { useCallback, useEffect, useRef, useState } from 'react'
import { useAuth } from './auth/useAuth.ts'
import { AuthDialog } from './components/auth/AuthDialog.tsx'
import { BetSlip } from './components/betting/BetSlip.tsx'
import { SimulationDialog } from './components/betting/SimulationDialog.tsx'
import { AchievementNotice } from './components/achievements/AchievementNotice.tsx'
import { AppShell } from './components/layout/AppShell.tsx'
import { Header } from './components/layout/Header.tsx'
import { Sidebar } from './components/layout/Sidebar.tsx'
import { useSimulationHistory } from './hooks/useSimulationHistory.ts'
import { useVirtualBalance } from './hooks/useVirtualBalance.ts'
import { useBetSlip } from './hooks/useBetSlip.ts'
import { HomePage } from './pages/HomePage.tsx'
import { ApiError, cancelTicket, getTicket } from './services/api.ts'
import type { BetSelection, NavSection } from './types/index.ts'
import { formatDecimal } from './utils/format.ts'
import { publicProfileId, publicProfilePath } from './utils/publicProfileRoute.ts'

function isRecordState(value: unknown): value is Record<string, unknown> {
  return typeof value === 'object' && value !== null
}

function isProfileHistory(value: unknown): boolean {
  return isRecordState(value) && value.betplay === 'profile'
}

function historyScroll(value: unknown): number | null {
  if (!isRecordState(value) || typeof value.rankingScroll !== 'number') return null
  return value.rankingScroll
}

export default function App() {
  const auth = useAuth()
  const userId = auth.user?.id ?? null
  const wallet = useVirtualBalance(userId)
  const history = useSimulationHistory(userId)
  const slip = useBetSlip(userId)
  const [section, setSection] = useState<NavSection>(() => (publicProfileId(window.location.pathname) === null ? 'home' : 'ranking'))
  const [profileUserId, setProfileUserId] = useState<number | null>(() => publicProfileId(window.location.pathname))
  const [query, setQuery] = useState('')
  const [competitionId, setCompetitionId] = useState('all')
  const [slipOpen, setSlipOpen] = useState(false)
  const [enterOpen, setEnterOpen] = useState(false)
  const dialogOpen = enterOpen || auth.sessionLost
  const [notice, setNotice] = useState<string | null>(null)
  const [cancellingId, setCancellingId] = useState<number | null>(null)
  const cancellingRef = useRef(false)
  const userRef = useRef(userId)
  if (userRef.current !== userId) userRef.current = userId

  const openSlip = useCallback(() => setSlipOpen(true), [])
  const closeSlip = useCallback(() => setSlipOpen(false), [])
  const closeEnter = useCallback(() => {
    if (auth.sessionLost) auth.acknowledgeSessionLost()
    setEnterOpen(false)
  }, [auth])

  useEffect(() => {
    if (!notice) return
    const timer = window.setTimeout(() => setNotice(null), 4000)
    return () => window.clearTimeout(timer)
  }, [notice])

  const reloadWallet = wallet.reload
  const reloadHistory = history.reload

  useEffect(() => {
    if (section !== 'history' || userId === null) return
    void reloadHistory()
  }, [section, userId, reloadHistory])

  useEffect(() => {
    if (userId === null) return
    const timer = window.setInterval(() => {
      void reloadWallet()
      void reloadHistory()
    }, 30_000)
    return () => window.clearInterval(timer)
  }, [userId, reloadWallet, reloadHistory])

  useEffect(() => {
    const onPop = () => {
      const id = publicProfileId(window.location.pathname)
      setProfileUserId(id)
      if (id !== null) setSection('ranking')
      const scroll = historyScroll(window.history.state)
      window.requestAnimationFrame(() => {
        const main = document.querySelector('main')
        if (!main) return
        main.scrollTop = id === null && scroll !== null ? scroll : 0
      })
    }
    window.addEventListener('popstate', onPop)
    return () => window.removeEventListener('popstate', onPop)
  }, [])

  function selectSection(next: NavSection) {
    if (next === 'admin' && auth.user?.is_admin !== true) return
    setSection(next)
    if (isProfileHistory(window.history.state)) {
      window.history.back()
      return
    }
    if (publicProfileId(window.location.pathname) !== null) {
      setProfileUserId(null)
      window.history.replaceState(null, '', '/')
    }
  }

  function openPublicProfile(userId: number) {
    const path = publicProfilePath(userId)
    if (window.location.pathname !== path) {
      const main = document.querySelector('main')
      const current = isRecordState(window.history.state) ? window.history.state : {}
      window.history.replaceState({ ...current, rankingScroll: main?.scrollTop ?? 0 }, '')
      window.history.pushState({ betplay: 'profile' }, '', path)
      if (main) main.scrollTop = 0
    }
    setSection(section === 'seasons' ? section : 'ranking')
    setProfileUserId(userId)
  }

  function selectOdd(selection: BetSelection) {
    if (auth.loading) return
    if (!auth.user) {
      setEnterOpen(true)
      return
    }
    const message = slip.toggle(selection)
    if (message) setNotice(message)
  }

  function confirmBet() {
    if (auth.loading) return
    const ownerId = auth.user?.id
    if (!ownerId) {
      setEnterOpen(true)
      return
    }
    void slip.submit(async (ticket) => {
      const balance = await wallet.reload()
      await history.reload()
      history.upsert(ticket, ownerId)
      return balance
    })
  }

  async function signOut() {
    try {
      await auth.logout()
      setNotice('Você saiu da conta.')
    } catch (error) {
      setNotice(error instanceof Error ? error.message : 'Não foi possível sair.')
    }
  }

  async function cancelAccountTicket(ticketId: number) {
    const ownerId = auth.user?.id
    if (!ownerId || cancellingRef.current) return
    cancellingRef.current = true
    setCancellingId(ticketId)
    try {
      const ticket = await cancelTicket(ticketId)
      history.upsert(ticket, ownerId)
      await wallet.reload()
      await history.reload()
      if (userRef.current === ownerId) {
        setNotice('Bilhete cancelado. Os créditos voltaram para a carteira.')
      }
    } catch (error) {
      if (error instanceof ApiError && error.status === 422) {
        try {
          history.upsert(await getTicket(ticketId), ownerId)
        } catch {
          // A mensagem do cancelamento continua sendo a resposta exibida.
        }
        await wallet.reload()
        await history.reload()
      }
      throw error
    } finally {
      cancellingRef.current = false
      setCancellingId(null)
    }
  }

  const sessionPending = auth.loading
  const isAdmin = auth.user?.is_admin === true
  const activeSection = section === 'admin' && !isAdmin ? 'home' : section
  const balanceAmount =
    !sessionPending && (wallet.view.state === 'ready' || wallet.view.state === 'stale')
      ? formatDecimal(wallet.view.balance)
      : null
  const balanceLabel = balanceAmount ?? (!sessionPending && wallet.view.state === 'error' ? 'indisponível' : '—')
  const balanceState = sessionPending ? 'loading' : wallet.view.state
  const slipBalanceLabel = wallet.view.state === 'stale' && balanceAmount ? `${balanceAmount} · desatualizado` : balanceLabel

  return (
    <>
      <AppShell
        section={activeSection}
        slipOpen={slipOpen}
        selectionCount={slip.selections.length}
        totalOdd={slip.totalOdd}
        onOpenSlip={openSlip}
        onCloseSlip={closeSlip}
        header={
          <>
            <Header
              query={query}
              balanceLabel={balanceLabel}
              balanceState={balanceState}
              username={auth.user?.username ?? null}
              userId={userId}
              userState={auth.user?.state ?? null}
              isAdmin={isAdmin}
              avatar={auth.user?.avatar ?? null}
              onProfile={() => selectSection('profile')}
              searchLabel={activeSection === 'ranking' || activeSection === 'seasons' ? 'Pesquisar usuários' : 'Pesquisar times ou campeonatos'}
              searchPlaceholder={activeSection === 'ranking' || activeSection === 'seasons' ? 'Buscar usuário' : 'Buscar time ou campeonato'}
              authLoading={auth.loading}
              onQueryChange={setQuery}
              onEnter={() => setEnterOpen(true)}
              onLogout={() => void signOut()}
              onHome={() => selectSection('home')}
            />
            {notice ? (
              <p role="status" className="border-t border-line px-4 py-2 text-sm text-paper">
                {notice}
              </p>
            ) : null}
          </>
        }
        sidebar={<Sidebar section={activeSection} showAdmin={isAdmin} onSelect={selectSection} variant="vertical" />}
        mobileNav={<Sidebar section={activeSection} showAdmin={isAdmin} onSelect={selectSection} variant="horizontal" />}
        slip={
          <BetSlip
            selections={slip.selections}
            stakeInput={slip.stakeInput}
            totalOdd={slip.totalOdd}
            potentialReturn={slip.potentialReturn}
            balanceLabel={slipBalanceLabel}
            error={slip.error}
            submitting={slip.submitting}
            retrying={slip.retrying}
            locked={slip.locked}
            onStakeChange={slip.setStakeInput}
            onRemove={slip.remove}
            onClear={slip.clear}
            onSimulate={confirmBet}
            onClose={closeSlip}
          />
        }
      >
        <HomePage
          section={activeSection}
          query={query}
          competitionId={competitionId}
          onCompetitionChange={setCompetitionId}
          selections={slip.selections}
          onToggle={selectOdd}
          history={history.records}
          historyStatus={sessionPending ? 'loading' : history.status}
          historyError={history.error}
          entries={history.entries}
          entriesError={history.entriesError}
          cancellingId={cancellingId}
          onCancelTicket={(ticketId) => cancelAccountTicket(ticketId)}
          viewerId={userId}
          viewerState={auth.user?.state ?? null}
          viewerAvatar={auth.user?.avatar ?? null}
          sessionPending={auth.loading}
          onEnter={() => setEnterOpen(true)}
          onOpenRanking={() => selectSection('ranking')}
          onOpenHistory={() => selectSection('history')}
          onOpenAchievements={() => selectSection('achievements')}
          profileUserId={profileUserId}
          onOpenProfile={openPublicProfile}
          onCloseProfile={() => selectSection(section === 'seasons' ? section : 'ranking')}
        />
      </AppShell>

      <AuthDialog
        key={dialogOpen ? 'open' : 'closed'}
        open={dialogOpen}
        onClose={closeEnter}
        onLogin={auth.login}
        onRegister={auth.register}
        onSuccess={(message) => {
          setEnterOpen(false)
          setNotice(message)
        }}
      />

      <SimulationDialog receipt={slip.receipt} onClose={slip.dismissReceipt} />
      <AchievementNotice key={userId ?? 'guest'} userId={userId} refreshKey={slip.receipt?.ticketId ?? 0} />
    </>
  )
}
