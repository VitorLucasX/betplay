import { CalendarClock, FileClock, House, Medal, Radio, Shirt, Trophy, type LucideIcon } from 'lucide-react'
import type { NavSection } from '../types/index.ts'

export interface NavItem {
  id: NavSection
  label: string
  icon: LucideIcon
}

export const navItems: NavItem[] = [
  { id: 'home', label: 'Início', icon: House },
  { id: 'football', label: 'Futebol', icon: Shirt },
  { id: 'competitions', label: 'Campeonatos', icon: Trophy },
  { id: 'live', label: 'Ao vivo', icon: Radio },
  { id: 'upcoming', label: 'Próximas partidas', icon: CalendarClock },
  { id: 'ranking', label: 'Ranking', icon: Medal },
  { id: 'history', label: 'Histórico', icon: FileClock },
]

export const sectionDescriptions: Record<NavSection, string> = {
  home: 'Destaques ao vivo, próximos jogos e o quadro do dia.',
  football: 'Partidas de futebol do dia, com odds fictícias.',
  competitions: 'Jogos do dia agrupados por campeonato.',
  live: 'Partidas em andamento neste momento.',
  upcoming: 'Jogos do dia que ainda vão começar.',
  ranking: 'Classificação demonstrativa, sem relação com resultados reais.',
  history: 'Bilhetes da conta, limitados aos últimos 100 registros.',
}
