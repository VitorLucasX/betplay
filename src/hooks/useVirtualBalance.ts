import { useRef, useState } from 'react'
import { readBalance, writeBalance } from '../storage/persistence.ts'
import { roundCredits } from '../utils/format.ts'

export const initialVirtualBalance = 2500

export function useVirtualBalance(initialAmount: number) {
  const [amount, setAmount] = useState(() => readBalance(initialAmount))
  const amountRef = useRef(amount)

  function debit(value: number) {
    const next = roundCredits(amountRef.current - value)
    amountRef.current = next
    writeBalance(next)
    setAmount(next)
  }

  return { amount, debit }
}
