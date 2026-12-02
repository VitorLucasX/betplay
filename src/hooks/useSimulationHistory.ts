import { useRef, useState } from 'react'
import { readHistory, writeHistory } from '../storage/persistence.ts'
import type { SimulationRecord } from '../types/history.ts'

export function useSimulationHistory() {
  const [records, setRecords] = useState<SimulationRecord[]>(() => readHistory())
  const recordsRef = useRef(records)

  function add(record: SimulationRecord) {
    const next = [record, ...recordsRef.current.filter((item) => item.id !== record.id)]
    recordsRef.current = next
    writeHistory(next)
    setRecords(next)
  }

  function clear() {
    recordsRef.current = []
    writeHistory([])
    setRecords([])
  }

  return { records, add, clear }
}
