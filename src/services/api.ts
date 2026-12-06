import { isBrazilianState } from '../data/states.ts'
import type { LivePhase } from '../types/index.ts'

const API_ORIGIN = 'http://localhost:8000'
const API_BASE_URL = `${API_ORIGIN}/api`

export class ApiError extends Error {
  readonly fieldErrors: Readonly<Record<string, readonly string[]>>
  readonly status: number
  readonly uncertain: boolean

  readonly quotes: readonly OddsQuote[]

  constructor(
    message: string,
    fieldErrors: Record<string, readonly string[]> = {},
    status = 0,
    uncertain = false,
    quotes: readonly OddsQuote[] = [],
  ) {
    super(message)
    this.name = 'ApiError'
    this.fieldErrors = fieldErrors
    this.status = status
    this.uncertain = uncertain
    this.quotes = quotes
  }
}

export interface OddsQuote {
  fixture_id: number
  selection: MarketSelection
  odd: string
  bookmaker: string
  bookmaker_id: number
  market: string
  updated_at: string
  origin: string
}

export interface AuthUser {
  id: number
  username: string
  email: string
  state: string | null
  avatar: string | null
  is_admin: boolean
}

export interface LoginInput {
  email: string
  password: string
}

export interface RegisterInput {
  username: string
  email: string
  password: string
  passwordConfirmation: string
  state: string
}

export type TicketStatus = 'pendente' | 'ganho' | 'perdido' | 'anulado' | 'cancelado'
export type WalletEntryType =
  | 'credito_inicial'
  | 'debito_aposta'
  | 'devolucao_cancelamento'
  | 'devolucao_anulacao'
  | 'credito_aposta_ganha'
export type MarketSelection = 'home' | 'draw' | 'away'

export interface WalletSnapshot {
  balance: string
}

export interface WalletMovement {
  id: number
  type: WalletEntryType
  amount: string
  balance_after: string
  ticket_id: number | null
  created_at: string | null
}

export interface TicketSelectionInput {
  fixture_id: number
  market: 'result'
  selection: MarketSelection
  odd: string
  line: null
}

export interface ApiTicketSelection {
  id: number
  fixture_id: number
  competition: { id: number; name: string }
  home_team: string
  away_team: string
  kickoff: string | null
  market: 'result'
  selection: MarketSelection
  line: string | null
  odd: string
  bookmaker_id?: number | null
  bookmaker_name?: string | null
  odds_origin?: string | null
  odds_updated_at?: string | null
  status: TicketStatus
  result: string | null
}

export interface ApiTicket {
  id: number
  stake: string
  total_odd: string
  potential_return: string
  status: TicketStatus
  created_at: string | null
  settled_at: string | null
  cancelled_at: string | null
  selections: ApiTicketSelection[]
}

export interface ApiStatus {
  success: boolean
  message: string
}

export interface ApiCompetition {
  id: number
  name: string
  type: 'league' | 'cup' | 'other'
  country: string
  season: number | null
}

export interface ApiFixtureSide {
  id: number
  name: string
  logo?: string | null
}

export interface ApiPrematchOdds {
  origin: 'prematch'
  market: string
  bookmaker: {
    id: number
    name: string
  }
  updated_at: string
  home: string
  draw: string
  away: string
}

export interface ApiFixture {
  id: number
  kickoff: string
  status: 'scheduled' | 'live' | 'finished' | 'cancelled'
  minute?: number | null
  phase?: LivePhase | null
  clocked_at?: string | null
  betting?: 'open' | 'closed' | 'unavailable'
  odds?: ApiPrematchOdds | null
  competition: {
    id: number
    name: string
    country: string
  }
  home: ApiFixtureSide
  away: ApiFixtureSide
  score: {
    home: number | null
    away: number | null
  }
}

const FIXTURE_STATUSES: readonly ApiFixture['status'][] = ['scheduled', 'live', 'finished', 'cancelled']
const COMPETITION_TYPES: readonly ApiCompetition['type'][] = ['league', 'cup', 'other']
const TICKET_STATUSES: readonly TicketStatus[] = ['pendente', 'ganho', 'perdido', 'anulado', 'cancelado']
const ENTRY_TYPES: readonly WalletEntryType[] = [
  'credito_inicial',
  'debito_aposta',
  'devolucao_cancelamento',
  'devolucao_anulacao',
  'credito_aposta_ganha',
]
const MARKET_SELECTIONS: readonly MarketSelection[] = ['home', 'draw', 'away']

type SessionPolicy = 'ignore' | 'expire'

let sessionExpiredHandler: (() => void) | null = null
let sessionGeneration = 0

export function advanceSession(): void {
  sessionGeneration += 1
}

export function currentSessionGeneration(): number {
  return sessionGeneration
}

export function setSessionExpiredHandler(handler: () => void): () => void {
  sessionExpiredHandler = handler
  return () => {
    if (sessionExpiredHandler === handler) sessionExpiredHandler = null
  }
}

function notifySessionExpired(startedAt: number): void {
  if (startedAt !== sessionGeneration) return
  sessionGeneration += 1
  sessionExpiredHandler?.()
}

export async function getApiStatus(): Promise<ApiStatus> {
  const data = await getJson('/status')

  if (!isApiStatus(data)) {
    throw new Error('A resposta da API está em um formato inesperado.')
  }

  return data
}

export function getCompetitions(): Promise<ApiCompetition[]> {
  return getList('/competitions', isApiCompetition)
}

export function getFixtures(): Promise<ApiFixture[]> {
  return getList('/fixtures', isApiFixture)
}

export interface ApiRankingRow {
  position: number
  user_id: number
  username: string
  avatar: string | null
  state: string | null
  points: string
  hits: number
  settled: number
  you: boolean
  ranked: RankedPatent | null
}

export function getRanking(state?: string | null): Promise<ApiRankingRow[]> {
  const path = state ? `/ranking?state=${encodeURIComponent(state)}` : '/ranking'
  return getList(path, isApiRankingRow)
}

export type SeasonStatus = 'agendada' | 'em_andamento' | 'encerrada'

export interface SeasonPerson {
  user_id: number | null
  username: string
  avatar: string | null
  state: string | null
  points: string
  position: number
}

export interface SeasonSummary {
  id: number
  name: string
  description: string | null
  starts_at: string
  ends_at: string
  status: SeasonStatus
  frozen: boolean
  champions: SeasonPerson[]
  runners_up: SeasonPerson[]
  third_place: SeasonPerson[]
}

export interface SeasonStanding {
  position: number
  user_id: number | null
  username: string
  avatar: string | null
  state: string | null
  points: string
  hits: number
  settled: number
  rate: string | null
  you: boolean
  ranked: RankedPatent | null
}

export interface SeasonIndex {
  current: SeasonSummary | null
  upcoming: SeasonSummary | null
  history: SeasonSummary[]
}

export interface SeasonDetail {
  season: SeasonSummary
  state: string | null
  ranking: SeasonStanding[]
}

export async function getSeasons(): Promise<SeasonIndex> {
  const { response, data } = await request('/seasons')
  if (!response.ok) throw apiError(data, response.status)
  if (!isSeasonIndexResponse(data)) throw new ApiError('A resposta da API está em um formato inesperado.')
  return data.data
}

export interface AdminSeasonCatalog {
  scheduled: SeasonSummary[]
  current: SeasonSummary[]
  closed: SeasonSummary[]
}

export interface AdminSeasonInput {
  name: string
  description: string
  startsAt: string
  endsAt: string
}

export async function getAdminSeasons(): Promise<AdminSeasonCatalog> {
  const { response, data } = await request('/admin/seasons', { session: 'expire' })
  if (!response.ok) throw apiError(data, response.status)
  if (!isAdminSeasonCatalog(data)) throw new ApiError('A resposta da API está em um formato inesperado.')
  return data.data
}

export async function createAdminSeason(input: AdminSeasonInput): Promise<void> {
  const description = input.description.trim()
  const { response, data } = await request('/admin/seasons', {
    method: 'POST',
    csrf: true,
    session: 'expire',
    body: {
      name: input.name.trim(),
      description: description === '' ? null : description,
      starts_at: input.startsAt,
      ends_at: input.endsAt,
    },
  })
  if (!response.ok) throw apiError(data, response.status)
}

export async function closeAdminSeason(id: number): Promise<void> {
  const { response, data } = await request(`/admin/seasons/${id}/close`, {
    method: 'POST',
    csrf: true,
    session: 'expire',
  })
  if (!response.ok) throw apiError(data, response.status)
}

export type RankedMovement = 'placed' | 'promoted' | 'stayed' | 'relegated'

export interface RankedPatent {
  tier: number
  patent: string
  division: number | null
  label: string
}

export interface RankedSeasonWindow {
  id: number
  name: string
  role: 'off' | 'placement' | 'ladder'
  starts_at: string
  ends_at: string
  status: SeasonStatus
  frozen: boolean
}

export interface RankedProjection {
  movement: RankedMovement
  from_tier: number
  to_tier: number
  from_label: string
  to_label: string
}

export interface RankedDivisionRow {
  position: number
  user_id: number
  username: string
  avatar: string | null
  state: string | null
  points: string
  hits: number
  settled: number
  you: boolean
  projection: RankedMovement
  tier_after: number
  tier_after_label: string
}

export interface RankedDivision {
  tier: number
  patent: string
  division: number | null
  label: string
  cohort_size: number
  projected: boolean
  rows: RankedDivisionRow[]
}

export interface RankedChampion {
  user_id: number | null
  username: string
  avatar: string | null
  state: string | null
  points: string
}

export interface RankedHistoryEntry {
  season_id: number
  name: string
  role: string
  starts_at: string | null
  ends_at: string | null
  tier_before: number | null
  tier_after: number
  patent_before: string | null
  patent_after: string
  movement: RankedMovement
  division_position: number
  cohort_size: number
  points: string
  hits: number
  settled: number
  division_champion: boolean
  champions: RankedChampion[]
}

export interface RankedBoard {
  patent: RankedPatent | null
  season: RankedSeasonWindow | null
  points: string | null
  hits: number | null
  settled: number | null
  position: number | null
  division: RankedDivision | null
  projection: RankedProjection | null
  notice: string | null
  history: RankedHistoryEntry[]
}

export async function getRanked(): Promise<RankedBoard> {
  const { response, data } = await request('/ranked', { session: 'expire' })
  if (!response.ok) throw apiError(data, response.status)
  if (!isRankedResponse(data)) throw new ApiError('A resposta da API está em um formato inesperado.')
  return data.data
}

export async function getSeason(id: number, state?: string | null): Promise<SeasonDetail> {
  const path = state ? `/seasons/${id}?state=${encodeURIComponent(state)}` : `/seasons/${id}`
  const { response, data } = await request(path)
  if (response.status === 404) throw new ApiError('Temporada não encontrada.', {}, 404)
  if (!response.ok) throw apiError(data, response.status)
  if (!isSeasonDetailResponse(data)) throw new ApiError('A resposta da API está em um formato inesperado.')
  return data.data
}

export interface DashboardSelectionStats {
  settled: number
  hits: number
  misses: number
  voids: number
  rate: string | null
}

export interface DashboardPoint {
  period: string
  points: string
  hits: number
  cumulative: string
}

export interface DashboardSelection {
  id: number
  home_team: string
  away_team: string
  kickoff: string | null
  counted_at: string
  status: 'ganho' | 'perdido' | 'anulado'
  result: string | null
  odd: string
  points: string
}

export interface PlayerDashboard {
  selections: DashboardSelectionStats
  points: string
  position: {
    general: number | null
    state: number | null
    state_code: string | null
  }
  series: {
    grain: 'day' | 'week' | 'month'
    points: DashboardPoint[]
  }
  recent: DashboardSelection[]
}

export async function getDashboard(): Promise<PlayerDashboard> {
  const { response, data } = await request('/me/dashboard', { session: 'expire' })
  if (!response.ok) throw apiError(data, response.status)
  if (!isDashboardResponse(data)) throw new ApiError('A resposta da API está em um formato inesperado.')
  return data.data
}

export interface PublicProfile {
  id: number
  username: string
  avatar: string | null
  state: string | null
  points: string
  position: PlayerDashboard['position']
  selections: DashboardSelectionStats
  recent: DashboardSelection[]
  ranked: RankedPatent | null
}

export async function getPublicProfile(userId: number): Promise<PublicProfile> {
  const { response, data } = await request(`/users/${userId}/profile`)
  if (response.status === 404) throw new ApiError('Jogador não encontrado.', {}, 404)
  if (!response.ok) throw apiError(data, response.status)
  if (!isPublicProfileResponse(data)) throw new ApiError('A resposta da API está em um formato inesperado.')
  return data.data
}

export type AchievementCategory =
  | 'primeiros-passos'
  | 'experiencia'
  | 'acertos'
  | 'multiplas'
  | 'pontuacao'
  | 'sequencias'
  | 'temporadas'

export type MedalTier = 'bronze' | 'silver' | 'gold' | 'legend'

export type AchievementMetric =
  | 'tickets'
  | 'hits'
  | 'settled'
  | 'greens'
  | 'multiples'
  | 'points'
  | 'streak'
  | 'season_titles'
  | 'season_podium'
  | 'season_entries'

export interface AchievementItem {
  code: string
  name: string
  description: string
  criterion: string
  category: AchievementCategory
  tier: MedalTier
  metric: AchievementMetric
  current: string
  target: string
  progress: string
  unlocked_at: string | null
}

export interface AchievementMedal {
  code: string
  name: string
  description: string
  category: AchievementCategory
  tier: MedalTier
  unlocked_at: string
}

export interface AchievementBoard {
  unlocked: number
  total: number
  percent: string
  next: Omit<AchievementItem, 'unlocked_at'> | null
  unseen: AchievementMedal[]
  categories: Array<{
    id: AchievementCategory
    label: string
    achievements: AchievementItem[]
  }>
}

export interface PublicAchievements {
  unlocked: number
  total: number
  percent: string
  medals: Array<AchievementMedal & { criterion: string }>
}

export async function getAchievements(): Promise<AchievementBoard> {
  const { response, data } = await request('/me/achievements', { session: 'expire' })
  if (!response.ok) throw apiError(data, response.status)
  if (!isAchievementBoard(data)) throw new ApiError('A resposta da API está em um formato inesperado.')
  return data.data
}

export async function markAchievementsSeen(codes: string[]): Promise<void> {
  const { response, data } = await request('/me/achievements/seen', {
    method: 'POST',
    csrf: true,
    session: 'expire',
    body: { codes },
  })
  if (!response.ok) throw apiError(data, response.status)
}

export async function getPublicAchievements(userId: number): Promise<PublicAchievements> {
  const { response, data } = await request(`/users/${userId}/achievements`)
  if (response.status === 404) throw new ApiError('Jogador não encontrado.', {}, 404)
  if (!response.ok) throw apiError(data, response.status)
  if (!isPublicAchievements(data)) throw new ApiError('A resposta da API está em um formato inesperado.')
  return data.data
}

export async function getCurrentUser(): Promise<AuthUser | null> {
  const { response, data } = await request('/user')
  if (response.status === 401) return null
  if (!response.ok) throw new ApiError(readMessage(data) ?? 'Não foi possível consultar a sessão.')
  if (!isAuthUser(data)) throw new ApiError('A resposta da API está em um formato inesperado.')
  return data
}

export async function registerAccount(input: RegisterInput): Promise<AuthUser> {
  const { response, data } = await request('/register', {
    method: 'POST',
    csrf: true,
    body: {
      username: input.username,
      email: input.email,
      password: input.password,
      password_confirmation: input.passwordConfirmation,
      state: input.state,
    },
  })
  if (!response.ok) throw apiError(data, response.status)
  if (!isAuthUser(data)) throw new ApiError('A resposta da API está em um formato inesperado.')
  return data
}

export async function loginAccount(input: LoginInput): Promise<AuthUser> {
  const { response, data } = await request('/login', {
    method: 'POST',
    csrf: true,
    body: input,
  })
  if (!response.ok) throw apiError(data, response.status)
  if (!isAuthUser(data)) throw new ApiError('A resposta da API está em um formato inesperado.')
  return data
}

export function avatarPhotoUrl(userId: number): string {
  return `${API_ORIGIN}/api/users/${userId}/avatar`
}

export async function updateAccountState(state: string): Promise<AuthUser> {
  const { response, data } = await request('/user', { method: 'PATCH', csrf: true, session: 'expire', body: { state } })
  if (!response.ok) throw apiError(data, response.status)
  if (!isAuthUser(data)) throw new ApiError('A resposta da API está em um formato inesperado.')
  return data
}

export async function updateAccountPassword(input: {
  currentPassword: string
  password: string
  passwordConfirmation: string
}): Promise<AuthUser> {
  const { response, data } = await request('/user/password', {
    method: 'PATCH',
    csrf: true,
    session: 'expire',
    body: {
      current_password: input.currentPassword,
      password: input.password,
      password_confirmation: input.passwordConfirmation,
    },
  })
  if (!response.ok) throw apiError(data, response.status)
  if (!isAuthUser(data)) throw new ApiError('A resposta da API está em um formato inesperado.')
  return data
}

export async function updateAccountAvatar(avatar: string | null): Promise<AuthUser> {
  const { response, data } = await request('/user/avatar', {
    method: 'PATCH',
    csrf: true,
    session: 'expire',
    body: { avatar },
  })
  if (!response.ok) throw apiError(data, response.status)
  if (!isAuthUser(data)) throw new ApiError('A resposta da API está em um formato inesperado.')
  return data
}

export async function updateAccountPhoto(photo: File): Promise<AuthUser> {
  const form = new FormData()
  form.set('photo', photo)
  const { response, data } = await request('/user/avatar', {
    method: 'POST',
    csrf: true,
    session: 'expire',
    form,
  })
  if (!response.ok) throw apiError(data, response.status)
  if (!isAuthUser(data)) throw new ApiError('A resposta da API está em um formato inesperado.')
  return data
}

export async function logoutAccount(): Promise<void> {
  const { response, data } = await request('/logout', { method: 'POST', csrf: true, session: 'ignore' })
  if (response.status === 401 || response.status === 419 || response.status === 204) return
  if (!response.ok) throw apiError(data, response.status)
}

export async function getWallet(): Promise<WalletSnapshot> {
  const { response, data } = await request('/wallet', { session: 'expire' })
  if (!response.ok) throw apiError(data, response.status)
  if (!isWalletSnapshot(data)) throw unexpectedResponse(response.status)
  return data
}

export async function getWalletEntries(): Promise<WalletMovement[]> {
  const { response, data } = await request('/wallet/entries', { session: 'expire' })
  if (!response.ok) throw apiError(data, response.status)
  return readList(data, response.status, isWalletMovement)
}

export async function getTickets(): Promise<ApiTicket[]> {
  const { response, data } = await request('/tickets', { session: 'expire' })
  if (!response.ok) throw apiError(data, response.status)
  return readList(data, response.status, isApiTicket)
}

export async function getTicket(id: number): Promise<ApiTicket> {
  const { response, data } = await request(`/tickets/${id}`, { session: 'expire' })
  if (!response.ok) throw apiError(data, response.status)
  if (!isApiTicket(data)) throw unexpectedResponse(response.status)
  return data
}

export async function placeTicket(
  stake: string,
  selections: readonly TicketSelectionInput[],
  idempotencyKey: string,
): Promise<ApiTicket> {
  const { response, data } = await request('/tickets', {
    method: 'POST',
    csrf: true,
    session: 'expire',
    idempotencyKey,
    timeoutMs: 20_000,
    body: { stake, selections },
  })
  if (!response.ok) throw apiError(data, response.status)
  if ((response.status !== 200 && response.status !== 201) || !isApiTicket(data)) {
    throw new ApiError('A resposta da API está em um formato inesperado.', {}, response.status, true)
  }
  return data
}

export async function cancelTicket(id: number): Promise<ApiTicket> {
  const { response, data } = await request(`/tickets/${id}/cancel`, {
    method: 'POST',
    csrf: true,
    session: 'expire',
    timeoutMs: 20_000,
  })
  if (!response.ok) throw apiError(data, response.status)
  if (!isApiTicket(data)) throw new ApiError('A resposta da API está em um formato inesperado.', {}, response.status, true)
  return data
}

async function getList<T>(path: string, isItem: (value: unknown) => value is T): Promise<T[]> {
  const data = await getJson(path)

  if (!isRecord(data) || data.success !== true || !Array.isArray(data.data)) {
    throw new Error(readMessage(data) ?? 'A resposta da API está em um formato inesperado.')
  }

  return data.data.filter(isItem)
}

async function getJson(path: string): Promise<unknown> {
  const { response, data } = await request(path)
  if (!response.ok) {
    throw new ApiError(readMessage(data) ?? `A API respondeu com o status ${response.status}.`)
  }
  return data
}

async function request(
  path: string,
  init: {
    method?: string
    body?: unknown
    form?: FormData
    csrf?: boolean
    session?: SessionPolicy
    idempotencyKey?: string
    timeoutMs?: number
  } = {},
  csrfAttempt = 0,
): Promise<{ response: Response; data: unknown }> {
  const startedAt = sessionGeneration
  if (init.csrf) await ensureCsrfCookie()

  const headers: Record<string, string> = { Accept: 'application/json' }
  if (init.form === undefined && init.body !== undefined) headers['Content-Type'] = 'application/json'
  if (init.idempotencyKey) headers['Idempotency-Key'] = init.idempotencyKey
  if (init.csrf) {
    const token = readXsrfToken()
    if (!token) throw new ApiError('Não foi possível preparar a sessão. Tente novamente.', {}, 0, true)
    headers['X-XSRF-TOKEN'] = token
  }

  let response: Response
  try {
    response = await fetch(`${API_BASE_URL}${path}`, {
      method: init.method ?? 'GET',
      credentials: 'include',
      headers,
      body: init.form ?? (init.body === undefined ? undefined : JSON.stringify(init.body)),
      signal: init.timeoutMs ? AbortSignal.timeout(init.timeoutMs) : undefined,
    })
  } catch (error) {
    if (error instanceof ApiError) throw error
    const timedOut = error instanceof DOMException && error.name === 'TimeoutError'
    throw new ApiError(
      timedOut ? 'A API demorou demais para responder.' : 'Não foi possível conectar à API.',
      {},
      0,
      true,
    )
  }

  if (response.status === 419 && init.csrf && csrfAttempt === 0 && startedAt === sessionGeneration) {
    return request(path, init, 1)
  }

  if ((response.status === 401 || response.status === 419) && init.session === 'expire') {
    notifySessionExpired(startedAt)
  }

  if (response.status === 204) return { response, data: null }

  let data: unknown
  try {
    data = await response.json()
  } catch {
    throw new ApiError('A API não retornou um JSON válido.', {}, response.status, response.ok)
  }

  return { response, data }
}

async function ensureCsrfCookie(): Promise<void> {
  try {
    await fetch(`${API_ORIGIN}/sanctum/csrf-cookie`, {
      credentials: 'include',
      headers: { Accept: 'application/json' },
    })
  } catch {
    throw new ApiError('Não foi possível conectar à API.', {}, 0, true)
  }
}

function readXsrfToken(): string | null {
  const prefix = 'XSRF-TOKEN='
  const cookie = document.cookie.split('; ').find((item) => item.startsWith(prefix))
  if (!cookie) return null
  const value = decodeURIComponent(cookie.slice(prefix.length))
  return value || null
}

function apiError(data: unknown, status: number): ApiError {
  const fieldErrors: Record<string, string[]> = {}
  if (isRecord(data) && isRecord(data.errors)) {
    for (const [field, value] of Object.entries(data.errors)) {
      if (!Array.isArray(value)) continue
      const messages = value.filter((item): item is string => typeof item === 'string' && item.trim() !== '')
      if (messages.length > 0) fieldErrors[field] = messages
    }
  }

  const fields = Object.values(fieldErrors)
  const message = fields[0]?.[0] ?? readMessage(data) ?? fallbackMessage(status)
  const uncertain = status === 0 || status === 401 || status === 419 || status === 429 || status === 502 || status === 503
  return new ApiError(message, fieldErrors, status, uncertain, readQuotes(data))
}

function readQuotes(data: unknown): OddsQuote[] {
  if (!isRecord(data) || !Array.isArray(data.odds)) return []
  const quotes: OddsQuote[] = []

  for (const item of data.odds) {
    if (!isRecord(item) || !isInteger(item.fixture_id) || !isMoney(item.odd)) continue
    if (typeof item.selection !== 'string' || !MARKET_SELECTIONS.includes(item.selection as MarketSelection)) continue
    quotes.push({
      fixture_id: item.fixture_id,
      selection: item.selection as MarketSelection,
      odd: item.odd,
      bookmaker: typeof item.bookmaker === 'string' ? item.bookmaker : '',
      bookmaker_id: isInteger(item.bookmaker_id) ? item.bookmaker_id : 0,
      market: typeof item.market === 'string' ? item.market : '',
      updated_at: typeof item.updated_at === 'string' ? item.updated_at : '',
      origin: typeof item.origin === 'string' ? item.origin : '',
    })
  }

  return quotes
}

function unexpectedResponse(status: number): ApiError {
  return new ApiError('A resposta da API está em um formato inesperado.', {}, status, false)
}

function fallbackMessage(status: number): string {
  if (status === 401 || status === 419) return 'Sua sessão expirou. Entre novamente.'
  if (status === 409) return 'Esta tentativa conflitou com outro bilhete.'
  if (status === 422) return 'Não foi possível concluir a operação.'
  if (status === 429) return 'O serviço está limitando consultas. Tente novamente em instantes.'
  if (status === 502 || status === 503) return 'O serviço está indisponível no momento.'
  return `A API respondeu com o status ${status}.`
}

function readList<T>(data: unknown, status: number, isItem: (value: unknown) => value is T): T[] {
  if (!isRecord(data) || !Array.isArray(data.data)) throw unexpectedResponse(status)
  return data.data.map((item) => {
    if (!isItem(item)) throw unexpectedResponse(status)
    return item
  })
}

function isAuthUser(value: unknown): value is AuthUser {
  if (!isRecord(value)) return false
  return (
    isInteger(value.id) &&
    typeof value.username === 'string' &&
    typeof value.email === 'string' &&
    (value.state === null || isBrazilianState(value.state)) &&
    isAvatar(value.avatar) &&
    typeof value.is_admin === 'boolean'
  )
}

function isApiStatus(value: unknown): value is ApiStatus {
  if (!isRecord(value)) return false
  return typeof value.success === 'boolean' && typeof value.message === 'string'
}

function isApiCompetition(value: unknown): value is ApiCompetition {
  if (!isRecord(value)) return false
  return (
    isInteger(value.id) &&
    typeof value.name === 'string' &&
    typeof value.type === 'string' &&
    COMPETITION_TYPES.includes(value.type as ApiCompetition['type']) &&
    typeof value.country === 'string' &&
    (value.season === null || isInteger(value.season))
  )
}

function isApiFixture(value: unknown): value is ApiFixture {
  if (!isRecord(value)) return false
  return (
    isInteger(value.id) &&
    typeof value.kickoff === 'string' &&
    typeof value.status === 'string' &&
    FIXTURE_STATUSES.includes(value.status as ApiFixture['status']) &&
    isFixtureCompetition(value.competition) &&
    isFixtureSide(value.home) &&
    isFixtureSide(value.away) &&
    isScore(value.score) &&
    (value.minute === undefined || value.minute === null || (isInteger(value.minute) && value.minute >= 0)) &&
    (value.phase === undefined || value.phase === null || isLivePhase(value.phase)) &&
    (value.clocked_at === undefined || value.clocked_at === null || typeof value.clocked_at === 'string') &&
    (value.betting === undefined || value.betting === 'open' || value.betting === 'closed' || value.betting === 'unavailable') &&
    (value.odds === undefined || value.odds === null || isApiPrematchOdds(value.odds))
  )
}

function isLivePhase(value: unknown): value is LivePhase {
  return value === 'play' || value === 'break' || value === 'penalties' || value === 'interrupted'
}

function isApiPrematchOdds(value: unknown): value is ApiPrematchOdds {
  if (!isRecord(value) || !isRecord(value.bookmaker)) return false
  return (
    value.origin === 'prematch' &&
    typeof value.market === 'string' &&
    typeof value.updated_at === 'string' &&
    isInteger(value.bookmaker.id) &&
    typeof value.bookmaker.name === 'string' &&
    isMoney(value.home) &&
    isMoney(value.draw) &&
    isMoney(value.away)
  )
}

function isFixtureCompetition(value: unknown): value is ApiFixture['competition'] {
  if (!isRecord(value)) return false
  return isInteger(value.id) && typeof value.name === 'string' && typeof value.country === 'string'
}

function isFixtureSide(value: unknown): value is ApiFixtureSide {
  if (!isRecord(value)) return false
  const logo = value.logo
  const logoOk = logo === undefined || logo === null || typeof logo === 'string'
  return isInteger(value.id) && typeof value.name === 'string' && logoOk
}

function isScore(value: unknown): value is ApiFixture['score'] {
  if (!isRecord(value)) return false
  return isNullableInteger(value.home) && isNullableInteger(value.away)
}

function readMessage(value: unknown): string | null {
  if (!isRecord(value) || typeof value.message !== 'string') return null
  const message = value.message.trim()
  return message || null
}

function isRecord(value: unknown): value is Record<string, unknown> {
  return typeof value === 'object' && value !== null
}

function isRankedMovement(value: unknown): value is RankedMovement {
  return value === 'placed' || value === 'promoted' || value === 'stayed' || value === 'relegated'
}

function isRankedPatent(value: unknown): value is RankedPatent {
  if (!isRecord(value)) return false
  return (
    isInteger(value.tier) &&
    typeof value.patent === 'string' &&
    isNullableInteger(value.division) &&
    typeof value.label === 'string'
  )
}

function isRankedSeasonWindow(value: unknown): value is RankedSeasonWindow {
  if (!isRecord(value)) return false
  return (
    isInteger(value.id) &&
    typeof value.name === 'string' &&
    (value.role === 'off' || value.role === 'placement' || value.role === 'ladder') &&
    typeof value.starts_at === 'string' &&
    typeof value.ends_at === 'string' &&
    (value.status === 'agendada' || value.status === 'em_andamento' || value.status === 'encerrada') &&
    typeof value.frozen === 'boolean'
  )
}

function isRankedProjection(value: unknown): value is RankedProjection {
  if (!isRecord(value)) return false
  return (
    isRankedMovement(value.movement) &&
    isInteger(value.from_tier) &&
    isInteger(value.to_tier) &&
    typeof value.from_label === 'string' &&
    typeof value.to_label === 'string'
  )
}

function isRankedDivisionRow(value: unknown): value is RankedDivisionRow {
  if (!isRecord(value)) return false
  return (
    isInteger(value.position) &&
    isInteger(value.user_id) &&
    typeof value.username === 'string' &&
    isAvatar(value.avatar) &&
    isNullableText(value.state) &&
    isMoney(value.points) &&
    isInteger(value.hits) &&
    isInteger(value.settled) &&
    typeof value.you === 'boolean' &&
    isRankedMovement(value.projection) &&
    isInteger(value.tier_after) &&
    typeof value.tier_after_label === 'string'
  )
}

function isRankedDivision(value: unknown): value is RankedDivision {
  if (!isRecord(value)) return false
  return (
    isInteger(value.tier) &&
    typeof value.patent === 'string' &&
    isNullableInteger(value.division) &&
    typeof value.label === 'string' &&
    isInteger(value.cohort_size) &&
    typeof value.projected === 'boolean' &&
    Array.isArray(value.rows) &&
    value.rows.every(isRankedDivisionRow)
  )
}

function isRankedChampion(value: unknown): value is RankedChampion {
  if (!isRecord(value)) return false
  return (
    isNullableInteger(value.user_id) &&
    typeof value.username === 'string' &&
    isAvatar(value.avatar) &&
    isNullableText(value.state) &&
    isMoney(value.points)
  )
}

function isRankedHistoryEntry(value: unknown): value is RankedHistoryEntry {
  if (!isRecord(value)) return false
  return (
    isInteger(value.season_id) &&
    typeof value.name === 'string' &&
    typeof value.role === 'string' &&
    (value.starts_at === null || typeof value.starts_at === 'string') &&
    (value.ends_at === null || typeof value.ends_at === 'string') &&
    isNullableInteger(value.tier_before) &&
    isInteger(value.tier_after) &&
    isNullableText(value.patent_before) &&
    typeof value.patent_after === 'string' &&
    isRankedMovement(value.movement) &&
    isInteger(value.division_position) &&
    isInteger(value.cohort_size) &&
    isMoney(value.points) &&
    isInteger(value.hits) &&
    isInteger(value.settled) &&
    typeof value.division_champion === 'boolean' &&
    Array.isArray(value.champions) &&
    value.champions.every(isRankedChampion)
  )
}

function isRankedResponse(value: unknown): value is { success: true; data: RankedBoard } {
  if (!isRecord(value) || value.success !== true || !isRecord(value.data)) return false
  const data = value.data
  const pointsOk = data.points === null || isMoney(data.points)
  const countOk = (count: unknown): boolean => count === null || isInteger(count)
  return (
    (data.patent === null || isRankedPatent(data.patent)) &&
    (data.season === null || isRankedSeasonWindow(data.season)) &&
    pointsOk &&
    countOk(data.hits) &&
    countOk(data.settled) &&
    isNullableInteger(data.position) &&
    (data.division === null || isRankedDivision(data.division)) &&
    (data.projection === null || isRankedProjection(data.projection)) &&
    isNullableText(data.notice) &&
    Array.isArray(data.history) &&
    data.history.every(isRankedHistoryEntry)
  )
}

function isSeasonIndexResponse(value: unknown): value is { success: true; data: SeasonIndex } {
  if (!isRecord(value) || value.success !== true || !isRecord(value.data)) return false
  const data = value.data
  return (
    (data.current === null || isSeasonSummary(data.current)) &&
    (data.upcoming === null || isSeasonSummary(data.upcoming)) &&
    Array.isArray(data.history) &&
    data.history.every(isSeasonSummary)
  )
}

function isAdminSeasonCatalog(value: unknown): value is { success: true; data: AdminSeasonCatalog } {
  if (!isRecord(value) || value.success !== true || !isRecord(value.data)) return false
  const data = value.data
  return (
    Array.isArray(data.scheduled) &&
    data.scheduled.every(isSeasonSummary) &&
    Array.isArray(data.current) &&
    data.current.every(isSeasonSummary) &&
    Array.isArray(data.closed) &&
    data.closed.every(isSeasonSummary)
  )
}

function isSeasonDetailResponse(value: unknown): value is { success: true; data: SeasonDetail } {
  if (!isRecord(value) || value.success !== true || !isRecord(value.data)) return false
  const data = value.data
  return (
    isSeasonSummary(data.season) &&
    (data.state === null || isBrazilianState(data.state)) &&
    Array.isArray(data.ranking) &&
    data.ranking.every(isSeasonStanding)
  )
}

function isSeasonSummary(value: unknown): value is SeasonSummary {
  if (!isRecord(value)) return false
  return (
    isInteger(value.id) &&
    value.id >= 1 &&
    typeof value.name === 'string' &&
    value.name.length > 0 &&
    (value.description === null || typeof value.description === 'string') &&
    typeof value.starts_at === 'string' &&
    typeof value.ends_at === 'string' &&
    isSeasonStatus(value.status) &&
    typeof value.frozen === 'boolean' &&
    Array.isArray(value.champions) &&
    value.champions.every(isSeasonPerson) &&
    Array.isArray(value.runners_up) &&
    value.runners_up.every(isSeasonPerson) &&
    Array.isArray(value.third_place) &&
    value.third_place.every(isSeasonPerson)
  )
}

function isSeasonStanding(value: unknown): value is SeasonStanding {
  if (!isRecord(value)) return false
  return (
    isInteger(value.position) &&
    value.position >= 1 &&
    isSeasonUserId(value.user_id) &&
    typeof value.username === 'string' &&
    value.username.length > 0 &&
    isAvatar(value.avatar) &&
    (value.state === null || isBrazilianState(value.state)) &&
    isMoney(value.points) &&
    isInteger(value.hits) &&
    value.hits >= 0 &&
    isInteger(value.settled) &&
    value.settled >= 0 &&
    (value.rate === null || isMoney(value.rate)) &&
    typeof value.you === 'boolean' &&
    (value.ranked === null || isRankedPatent(value.ranked))
  )
}

function isSeasonPerson(value: unknown): value is SeasonPerson {
  if (!isRecord(value)) return false
  return (
    isSeasonUserId(value.user_id) &&
    typeof value.username === 'string' &&
    value.username.length > 0 &&
    isAvatar(value.avatar) &&
    (value.state === null || isBrazilianState(value.state)) &&
    isMoney(value.points) &&
    isInteger(value.position) &&
    value.position >= 1 &&
    value.position <= 3
  )
}

function isSeasonUserId(value: unknown): value is number | null {
  return value === null || (isInteger(value) && value >= 1)
}

function isSeasonStatus(value: unknown): value is SeasonStatus {
  return value === 'agendada' || value === 'em_andamento' || value === 'encerrada'
}

function isApiRankingRow(value: unknown): value is ApiRankingRow {
  if (!isRecord(value)) return false
  return (
    isInteger(value.position) &&
    value.position >= 1 &&
    isInteger(value.user_id) &&
    value.user_id >= 1 &&
    typeof value.username === 'string' &&
    value.username.length > 0 &&
    isAvatar(value.avatar) &&
    (value.state === null || isBrazilianState(value.state)) &&
    isMoney(value.points) &&
    isInteger(value.hits) &&
    value.hits >= 0 &&
    isInteger(value.settled) &&
    value.settled >= 0 &&
    typeof value.you === 'boolean' &&
    (value.ranked === null || isRankedPatent(value.ranked))
  )
}

function isDashboardResponse(value: unknown): value is { success: true; data: PlayerDashboard } {
  if (!isRecord(value) || value.success !== true || !isRecord(value.data)) return false
  const data = value.data
  return (
    isSelectionStats(data.selections) &&
    isMoney(data.points) &&
    isDashboardPosition(data.position) &&
    isDashboardSeries(data.series) &&
    Array.isArray(data.recent) &&
    data.recent.every(isDashboardSelection)
  )
}

function isSelectionStats(value: unknown): value is DashboardSelectionStats {
  if (!isRecord(value)) return false
  return (
    isInteger(value.settled) &&
    value.settled >= 0 &&
    isInteger(value.hits) &&
    value.hits >= 0 &&
    isInteger(value.misses) &&
    value.misses >= 0 &&
    isInteger(value.voids) &&
    value.voids >= 0 &&
    (value.rate === null || isMoney(value.rate))
  )
}

function isDashboardPosition(value: unknown): value is PlayerDashboard['position'] {
  if (!isRecord(value)) return false
  return (
    isNullableInteger(value.general) &&
    (value.general === null || value.general >= 1) &&
    isNullableInteger(value.state) &&
    (value.state === null || value.state >= 1) &&
    (value.state_code === null || typeof value.state_code === 'string')
  )
}

function isDashboardSeries(value: unknown): value is PlayerDashboard['series'] {
  if (!isRecord(value) || !Array.isArray(value.points)) return false
  if (value.grain !== 'day' && value.grain !== 'week' && value.grain !== 'month') return false
  return value.points.every(isDashboardPoint)
}

function isDashboardPoint(value: unknown): value is DashboardPoint {
  if (!isRecord(value)) return false
  return (
    typeof value.period === 'string' &&
    isMoney(value.points) &&
    isInteger(value.hits) &&
    value.hits >= 0 &&
    isMoney(value.cumulative)
  )
}

function isDashboardSelection(value: unknown): value is DashboardSelection {
  if (!isRecord(value)) return false
  return (
    isInteger(value.id) &&
    typeof value.home_team === 'string' &&
    typeof value.away_team === 'string' &&
    (value.kickoff === null || typeof value.kickoff === 'string') &&
    typeof value.counted_at === 'string' &&
    (value.status === 'ganho' || value.status === 'perdido' || value.status === 'anulado') &&
    (value.result === null || typeof value.result === 'string') &&
    isMoney(value.odd) &&
    isMoney(value.points)
  )
}

function isPublicProfileResponse(value: unknown): value is { success: true; data: PublicProfile } {
  if (!isRecord(value) || value.success !== true || !isRecord(value.data)) return false
  const data = value.data
  return (
    isInteger(data.id) &&
    data.id >= 1 &&
    typeof data.username === 'string' &&
    data.username.length > 0 &&
    isAvatar(data.avatar) &&
    (data.state === null || isBrazilianState(data.state)) &&
    isMoney(data.points) &&
    isDashboardPosition(data.position) &&
    data.position.state_code === data.state &&
    isSelectionStats(data.selections) &&
    Array.isArray(data.recent) &&
    data.recent.every(isDashboardSelection) &&
    (data.ranked === null || isRankedPatent(data.ranked))
  )
}

function isAvatar(value: unknown): value is string | null {
  return value === null || value === 'photo' || (typeof value === 'string' && /^a[1-8]$/.test(value))
}

function isInteger(value: unknown): value is number {
  return typeof value === 'number' && Number.isInteger(value)
}

function isNullableInteger(value: unknown): value is number | null {
  return value === null || isInteger(value)
}

function isMoney(value: unknown): value is string {
  return typeof value === 'string' && /^\d+\.\d{2}$/.test(value)
}

function isNullableText(value: unknown): value is string | null {
  return value === null || typeof value === 'string'
}

function isTicketStatus(value: unknown): value is TicketStatus {
  return typeof value === 'string' && TICKET_STATUSES.includes(value as TicketStatus)
}

function isWalletSnapshot(value: unknown): value is WalletSnapshot {
  return isRecord(value) && isMoney(value.balance)
}

function isWalletMovement(value: unknown): value is WalletMovement {
  if (!isRecord(value)) return false
  return (
    isInteger(value.id) &&
    typeof value.type === 'string' &&
    ENTRY_TYPES.includes(value.type as WalletEntryType) &&
    isMoney(value.amount) &&
    isMoney(value.balance_after) &&
    (value.ticket_id === null || isInteger(value.ticket_id)) &&
    isNullableText(value.created_at)
  )
}

function isApiTicket(value: unknown): value is ApiTicket {
  if (!isRecord(value)) return false
  return (
    isInteger(value.id) &&
    isMoney(value.stake) &&
    isMoney(value.total_odd) &&
    isMoney(value.potential_return) &&
    isTicketStatus(value.status) &&
    isNullableText(value.created_at) &&
    isNullableText(value.settled_at) &&
    isNullableText(value.cancelled_at) &&
    Array.isArray(value.selections) &&
    value.selections.every(isApiTicketSelection)
  )
}

const ACHIEVEMENT_CATEGORIES = ['primeiros-passos', 'experiencia', 'acertos', 'multiplas', 'pontuacao', 'sequencias', 'temporadas']
const MEDAL_TIERS = ['bronze', 'silver', 'gold', 'legend']
const ACHIEVEMENT_METRICS = ['tickets', 'hits', 'settled', 'greens', 'multiples', 'points', 'streak', 'season_titles', 'season_podium', 'season_entries']

function isAchievementBoard(value: unknown): value is { success: true; data: AchievementBoard } {
  if (!isRecord(value) || value.success !== true || !isRecord(value.data)) return false
  const data = value.data
  return (
    isInteger(data.unlocked) &&
    data.unlocked >= 0 &&
    isInteger(data.total) &&
    data.total >= 0 &&
    isMoney(data.percent) &&
    (data.next === null || isAchievementItem(data.next)) &&
    Array.isArray(data.unseen) &&
    data.unseen.every(isAchievementMedal) &&
    Array.isArray(data.categories) &&
    data.categories.every(isAchievementCategory)
  )
}

function isPublicAchievements(value: unknown): value is { success: true; data: PublicAchievements } {
  if (!isRecord(value) || value.success !== true || !isRecord(value.data)) return false
  const data = value.data
  return (
    isInteger(data.unlocked) &&
    data.unlocked >= 0 &&
    isInteger(data.total) &&
    data.total >= 0 &&
    isMoney(data.percent) &&
    Array.isArray(data.medals) &&
    data.medals.every((medal) => isAchievementMedal(medal) && isRecord(medal) && typeof medal.criterion === 'string')
  )
}

function isAchievementCategory(value: unknown): boolean {
  if (!isRecord(value)) return false
  return (
    isAchievementCategoryId(value.id) &&
    typeof value.label === 'string' &&
    Array.isArray(value.achievements) &&
    value.achievements.every(isAchievementItem)
  )
}

function isAchievementItem(value: unknown): value is AchievementItem {
  if (!isRecord(value)) return false
  return (
    typeof value.code === 'string' &&
    value.code.length > 0 &&
    typeof value.name === 'string' &&
    typeof value.description === 'string' &&
    typeof value.criterion === 'string' &&
    isAchievementCategoryId(value.category) &&
    isMedalTier(value.tier) &&
    isAchievementMetric(value.metric) &&
    isCountOrMoney(value.current) &&
    isCountOrMoney(value.target) &&
    isMoney(value.progress) &&
    (value.unlocked_at === undefined || value.unlocked_at === null || typeof value.unlocked_at === 'string')
  )
}

function isAchievementMedal(value: unknown): value is AchievementMedal {
  if (!isRecord(value)) return false
  return (
    typeof value.code === 'string' &&
    value.code.length > 0 &&
    typeof value.name === 'string' &&
    typeof value.description === 'string' &&
    isAchievementCategoryId(value.category) &&
    isMedalTier(value.tier) &&
    typeof value.unlocked_at === 'string'
  )
}

function isAchievementCategoryId(value: unknown): value is AchievementCategory {
  return typeof value === 'string' && ACHIEVEMENT_CATEGORIES.includes(value)
}

function isMedalTier(value: unknown): value is MedalTier {
  return typeof value === 'string' && MEDAL_TIERS.includes(value)
}

function isAchievementMetric(value: unknown): value is AchievementMetric {
  return typeof value === 'string' && ACHIEVEMENT_METRICS.includes(value)
}

function isCountOrMoney(value: unknown): value is string {
  return typeof value === 'string' && /^\d+(\.\d{2})?$/.test(value)
}

function isApiTicketSelection(value: unknown): value is ApiTicketSelection {
  if (!isRecord(value) || !isRecord(value.competition)) return false
  return (
    isInteger(value.id) &&
    isInteger(value.fixture_id) &&
    isInteger(value.competition.id) &&
    typeof value.competition.name === 'string' &&
    typeof value.home_team === 'string' &&
    typeof value.away_team === 'string' &&
    isNullableText(value.kickoff) &&
    value.market === 'result' &&
    typeof value.selection === 'string' &&
    MARKET_SELECTIONS.includes(value.selection as MarketSelection) &&
    (value.line === null || isMoney(value.line)) &&
    isMoney(value.odd) &&
    isTicketStatus(value.status) &&
    isNullableText(value.result)
  )
}
