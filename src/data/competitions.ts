import type { Competition } from '../types/index.ts'

export const competitionIds = {
  nacional: 'liga-nacional',
  capitais: 'copa-das-capitais',
  cerrado: 'taca-do-cerrado',
  litoral: 'serie-litoral',
} as const

export const competitions: Competition[] = [
  { id: competitionIds.nacional, name: 'Liga Nacional', region: 'Brasil' },
  { id: competitionIds.capitais, name: 'Copa das Capitais', region: 'Brasil' },
  { id: competitionIds.cerrado, name: 'Taça do Cerrado', region: 'Regional' },
  { id: competitionIds.litoral, name: 'Série Litoral', region: 'Regional' },
]

export function competitionById(id: string): Competition | undefined {
  return competitions.find((competition) => competition.id === id)
}
