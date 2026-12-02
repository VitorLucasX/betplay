import { useCallback, useState } from 'react'
import { BetSlip } from './components/betting/BetSlip.tsx'
import { SimulationDialog } from './components/betting/SimulationDialog.tsx'
import { AppShell } from './components/layout/AppShell.tsx'
import { Dialog } from './components/layout/Dialog.tsx'
import { Header } from './components/layout/Header.tsx'
import { Sidebar } from './components/layout/Sidebar.tsx'
import { useSimulationHistory } from './hooks/useSimulationHistory.ts'
import { initialVirtualBalance, useVirtualBalance } from './hooks/useVirtualBalance.ts'
import { useBetSlip } from './hooks/useBetSlip.ts'
import { HomePage } from './pages/HomePage.tsx'
import { createSimulationRecord } from './storage/persistence.ts'
import type { NavSection } from './types/index.ts'

export default function App() {
  const { amount: balance, debit } = useVirtualBalance(initialVirtualBalance)
  const history = useSimulationHistory()
  const slip = useBetSlip()
  const [section, setSection] = useState<NavSection>('home')
  const [query, setQuery] = useState('')
  const [competitionId, setCompetitionId] = useState('all')
  const [slipOpen, setSlipOpen] = useState(false)
  const [enterOpen, setEnterOpen] = useState(false)

  const openSlip = useCallback(() => setSlipOpen(true), [])
  const closeSlip = useCallback(() => setSlipOpen(false), [])
  const closeEnter = useCallback(() => setEnterOpen(false), [])

  function selectSection(next: NavSection) {
    setSection(next)
  }

  function simulate() {
    const receipt = slip.simulate(balance, debit)
    if (!receipt) return
    history.add(createSimulationRecord(receipt))
    setSlipOpen(false)
  }

  return (
    <>
      <AppShell
        section={section}
        slipOpen={slipOpen}
        selectionCount={slip.selections.length}
        totalOdd={slip.totalOdd}
        onOpenSlip={openSlip}
        onCloseSlip={closeSlip}
        header={
          <Header
            query={query}
            balance={balance}
            onQueryChange={setQuery}
            onEnter={() => setEnterOpen(true)}
            onHome={() => selectSection('home')}
          />
        }
        sidebar={<Sidebar section={section} onSelect={selectSection} variant="vertical" />}
        mobileNav={<Sidebar section={section} onSelect={selectSection} variant="horizontal" />}
        slip={
          <BetSlip
            selections={slip.selections}
            stakeInput={slip.stakeInput}
            totalOdd={slip.totalOdd}
            potentialReturn={slip.potentialReturn}
            balance={balance}
            error={slip.error}
            onStakeChange={slip.setStakeInput}
            onRemove={slip.remove}
            onClear={slip.clear}
            onSimulate={simulate}
            onClose={closeSlip}
          />
        }
      >
        <HomePage
          section={section}
          query={query}
          competitionId={competitionId}
          onCompetitionChange={setCompetitionId}
          selections={slip.selections}
          onToggle={slip.toggle}
          history={history.records}
          onClearHistory={history.clear}
        />
      </AppShell>

      <Dialog open={enterOpen} title="Entrar" onClose={closeEnter}>
        <p className="text-sm leading-relaxed text-muted">
          Esta versão não possui contas nem autenticação. O saldo exibido é de créditos fictícios para a
          simulação recreativa. Não há depósito, saque, pagamento ou prêmio.
        </p>
        <button
          type="button"
          onClick={closeEnter}
          className="mt-5 w-full rounded-xl bg-brand px-4 py-3 text-sm font-semibold text-ink hover:bg-brand-strong"
        >
          Entendi
        </button>
      </Dialog>

      <SimulationDialog receipt={slip.receipt} onClose={slip.dismissReceipt} />
    </>
  )
}
