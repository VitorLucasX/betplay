const API_ORIGIN = 'http://localhost:8000'
const API_BASE_URL = `${API_ORIGIN}/api`

export class ApiError extends Error {
  readonly fieldErrors: Readonly<Record<string, readonly string[]>>
  readonly status: number
  readonly uncertain: boolean

  constructor(
    message: string,
    fieldErrors: Record<string, readonly string[]> = {},
    status = 0,
    uncertain = false,
  ) {
    super(message)
    this.name = 'ApiError'
    this.fieldErrors = fieldErrors
    this.status = status
    this.uncertain = uncertain
  }
}

export interface AuthUser {
  id: number
  username: string
  email: string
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

export interface ApiFixture {
  id: number
  kickoff: string
  status: 'scheduled' | 'live' | 'finished' | 'cancelled'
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
  if (init.body !== undefined) headers['Content-Type'] = 'application/json'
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
      body: init.body === undefined ? undefined : JSON.stringify(init.body),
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
  return new ApiError(message, fieldErrors, status, uncertain)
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
  return isInteger(value.id) && typeof value.username === 'string' && typeof value.email === 'string'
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
    isScore(value.score)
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
