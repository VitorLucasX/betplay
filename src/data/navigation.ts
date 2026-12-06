import { Award, CalendarClock, Crown, FileClock, House, LayoutDashboard, Medal, Radio, Shield, Shirt, Trophy, UserRound, type LucideIcon } from 'lucide-react'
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
  { id: 'seasons', label: 'Ranqueada', icon: Crown },
  { id: 'dashboard', label: 'Dashboard', icon: LayoutDashboard },
  { id: 'achievements', label: 'Conquistas', icon: Award },
  { id: 'history', label: 'Histórico', icon: FileClock },
  { id: 'profile', label: 'Meu perfil', icon: UserRound },
]

export const adminNavItem: NavItem = {
  id: 'admin',
  label: 'Administração',
  icon: Shield,
}

export const sectionDescriptions: Record<NavSection, string> = {
  home: 'Destaques ao vivo, próximos jogos e o quadro do dia.',
  football: 'Partidas de futebol do dia. Cotações pré-jogo quando a casa publica o mercado.',
  competitions: 'Jogos do dia agrupados por campeonato.',
  live: 'Todas as partidas rolando agora. Sem aposta ao vivo.',
  upcoming: 'Jogos do dia que ainda vão começar.',
  ranking: 'Competição entre usuários, geral e por estado. Cada seleção ganha vale a odd registrada vezes dez.',
  seasons: 'A temporada em andamento, a sua patente e a classificação. Os pontos são as seleções liquidadas nesse período.',
  dashboard: 'Seleções liquidadas, pontos e posição na competição.',
  achievements: 'Medalhas por apostas, acertos, múltiplas, pontos, sequências e temporadas.',
  history: 'Bilhetes da conta, limitados aos últimos 100 registros.',
  profile: 'Senha, estado e foto da conta.',
  admin: 'Abertura e encerramento de temporadas. A classificação fecha no encerramento.',
}
