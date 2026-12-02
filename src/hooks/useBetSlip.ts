import { useMemo, useState } from 'react'
import type { BetSelection, SimulationReceipt } from '../types/index.ts'
import { formatCredits, parseCredits, roundCredits } from '../utils/format.ts'

export function useBetSlip() {
  const [selections, setSelections] = useState<BetSelection[]>([])
  const [stakeInput, setStakeInputState] = useState('')
  const [error, setError] = useState<string | null>(null)
  const [receipt, setReceipt] = useState<SimulationReceipt | null>(null)

  const totalOdd = useMemo(() => {
    if (selections.length === 0) return 0
    const product = selections.reduce((total, selection) => total * selection.odd, 1)
    return roundCredits(product)
  }, [selections])

  const potentialReturn = useMemo(() => {
    const stake = parseCredits(stakeInput)
    if (stake === null || Number.isNaN(stake) || stake <= 0 || totalOdd <= 0) return null
    return roundCredits(roundCredits(stake) * totalOdd)
  }, [stakeInput, totalOdd])

  function setStakeInput(value: string) {
    setStakeInputState(value)
    setError(null)
  }

  function toggle(next: BetSelection) {
    setError(null)
    setSelections((current) => {
      const existing = current.find((item) => item.matchId === next.matchId)
      if (!existing) return [...current, next]
      if (existing.outcome === next.outcome) {
        return current.filter((item) => item.matchId !== next.matchId)
      }
      return current.map((item) => (item.matchId === next.matchId ? next : item))
    })
  }

  function remove(matchId: string) {
    setError(null)
    setSelections((current) => current.filter((item) => item.matchId !== matchId))
  }

  function clear() {
    setSelections([])
    setStakeInputState('')
    setError(null)
  }

  function dismissReceipt() {
    setReceipt(null)
  }

  function simulate(balance: number, onDebit: (amount: number) => void): SimulationReceipt | null {
    if (selections.length === 0) {
      setError('Adicione ao menos uma seleção ao bilhete.')
      return null
    }

    const stake = parseCredits(stakeInput)
    if (stake === null) {
      setError('Informe quantos créditos fictícios deseja usar.')
      return null
    }
    if (Number.isNaN(stake)) {
      setError('Use um valor válido, como 25 ou 25,50.')
      return null
    }
    if (stake <= 0) {
      setError('O valor precisa ser maior que zero.')
      return null
    }

    const normalizedStake = roundCredits(stake)
    const available = roundCredits(balance)
    if (normalizedStake > available) {
      setError(`Saldo insuficiente. Você tem ${formatCredits(available)} créditos fictícios.`)
      return null
    }

    const snapshot = [...selections]
    const receipt: SimulationReceipt = {
      createdAt: new Date().toISOString(),
      selections: snapshot,
      stake: normalizedStake,
      totalOdd,
      potentialReturn: roundCredits(normalizedStake * totalOdd),
      balanceAfter: roundCredits(available - normalizedStake),
    }
    onDebit(normalizedStake)
    setReceipt(receipt)
    setSelections([])
    setStakeInputState('')
    setError(null)
    return receipt
  }

  return {
    selections,
    stakeInput,
    setStakeInput,
    error,
    totalOdd,
    potentialReturn,
    receipt,
    toggle,
    remove,
    clear,
    simulate,
    dismissReceipt,
  }
}
