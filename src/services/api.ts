const API_BASE_URL = 'http://localhost:8000/api'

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

async function getList<T>(path: string, isItem: (value: unknown) => value is T): Promise<T[]> {
  const data = await getJson(path)

  if (!isRecord(data) || data.success !== true || !Array.isArray(data.data)) {
    throw new Error(readMessage(data) ?? 'A resposta da API está em um formato inesperado.')
  }

  return data.data.filter(isItem)
}

async function getJson(path: string): Promise<unknown> {
  let response: Response

  try {
    response = await fetch(`${API_BASE_URL}${path}`)
  } catch {
    throw new Error('Não foi possível conectar à API.')
  }

  let data: unknown

  try {
    data = await response.json()
  } catch {
    throw new Error('A API não retornou um JSON válido.')
  }

  if (!response.ok) {
    throw new Error(readMessage(data) ?? `A API respondeu com o status ${response.status}.`)
  }

  return data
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
