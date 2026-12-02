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
  home: 'Destaques ao vivo, próximos jogos e o quadro de partidas fictícias.',
  football: 'Partidas demonstrativas de futebol com odds fictícias.',
  competitions: 'Jogos agrupados pelos campeonatos da simulação.',
  live: 'Partidas fictícias em andamento neste momento.',
  upcoming: 'Jogos fictícios que ainda vão começar.',
  ranking: 'Classificação demonstrativa, sem relação com resultados reais.',
  history: 'Simulações fictícias registradas neste navegador.',
}
