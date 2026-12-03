import type { ApiCompetition, ApiFixture, ApiFixtureSide } from '../services/api.ts'
import type { Competition, Match, MatchOdds, Team } from '../types/index.ts'
import { oddsByMatchId } from './odds.ts'

const fictionalOdds = Object.values(oddsByMatchId)

const teamColors = [
  ['#1f8a4c', '#b7ebc9'],
  ['#b42318', '#f5c2bc'],
  ['#1d4e89', '#c5d8f0'],
  ['#3d4454', '#d5d8e0'],
  ['#8a5a00', '#f3d48a'],
  ['#c2410c', '#f8c7a8'],
  ['#0f6b4c', '#b7ead4'],
  ['#1b4f72', '#f0d48a'],
  ['#9b1c1c', '#f0c14d'],
  ['#12355b', '#f0c14d'],
  ['#0e7490', '#c5eef2'],
  ['#5b2a86', '#e4d0f2'],
] as const

const abbreviatedWords = new Set(['fc', 'sc', 'ec', 'ac', 'cf', 'de', 'da', 'do', 'dos', 'das'])

export function boardFromApi(catalog: ApiCompetition[], fixtures: ApiFixture[]): {
  matches: Match[]
  competitions: Competition[]
} {
  const allowedIds = new Set(catalog.map((item) => String(item.id)))
  const source = (allowedIds.size === 0
    ? fixtures
    : fixtures.filter((fixture) => allowedIds.has(String(fixture.competition.id)))
  ).filter((fixture) => isOpenFixture(fixture))
  const matches = source.map((fixture) => toMatch(fixture))
  matches.sort(compareMatches)
  const competitions = catalog.length > 0
    ? catalog.map((item) => ({
        id: String(item.id),
        name: item.name,
        region: item.country || 'Internacional',
      }))
    : competitionsFromFixtures(source)

  disambiguate(competitions)
  return { matches, competitions }
}

function competitionsFromFixtures(fixtures: ApiFixture[]): Competition[] {
  const competitions: Competition[] = []
  const seen = new Set<string>()

  for (const fixture of fixtures) {
    const id = String(fixture.competition.id)
    if (seen.has(id)) continue
    seen.add(id)
    competitions.push({
      id,
      name: fixture.competition.name,
      region: fixture.competition.country || 'Internacional',
    })
  }

  return competitions
}

function disambiguate(competitions: Competition[]): void {
  const counts = new Map<string, number>()

  for (const competition of competitions) {
    counts.set(competition.name, (counts.get(competition.name) ?? 0) + 1)
  }

  for (const competition of competitions) {
    if ((counts.get(competition.name) ?? 0) > 1) {
      competition.name = `${competition.name} (${competition.region})`
    }
  }
}

export function matchSearchText(match: Match, competitionName: string): string {
  return [
    match.homeTeam.name,
    match.awayTeam.name,
    match.homeTeam.shortName,
    match.awayTeam.shortName,
    match.homeTeam.abbreviation,
    match.awayTeam.abbreviation,
    competitionName,
  ].join(' ')
}

function isOpenFixture(fixture: ApiFixture): boolean {
  if (fixture.status === 'live') return true
  if (fixture.status !== 'scheduled') return false
  const kickoff = new Date(fixture.kickoff).getTime()
  return Number.isFinite(kickoff) && kickoff > Date.now()
}

function compareMatches(left: Match, right: Match): number {
  const priority = (match: Match) => (match.status === 'live' ? 0 : 1)
  const byStatus = priority(left) - priority(right)
  if (byStatus !== 0) return byStatus
  return new Date(left.kickoff).getTime() - new Date(right.kickoff).getTime()
}

function toMatch(fixture: ApiFixture): Match {
  const base = {
    id: String(fixture.id),
    competitionId: String(fixture.competition.id),
    homeTeam: toTeam(fixture.home),
    awayTeam: toTeam(fixture.away),
    kickoff: fixture.kickoff,
    odds: fictionalOddsFor(String(fixture.id)),
    fictional: true as const,
  }

  if (fixture.status === 'live') return { ...base, status: 'live', score: fixture.score }
  if (fixture.status === 'finished') return { ...base, status: 'finished', score: fixture.score }
  if (fixture.status === 'cancelled') return { ...base, status: 'cancelled' }
  return { ...base, status: 'upcoming' }
}

function toTeam(side: ApiFixtureSide): Team {
  const colors = teamColors[Math.abs(side.id) % teamColors.length] ?? teamColors[0]
  const crest = crestUrl(side.logo)

  return {
    id: String(side.id),
    name: side.name,
    shortName: side.name,
    abbreviation: abbreviate(side.name),
    primary: colors[0],
    secondary: colors[1],
    ...(crest ? { crest } : {}),
  }
}

function crestUrl(logo: string | null | undefined): string | undefined {
  if (!logo || !logo.startsWith('https://')) return undefined
  try {
    return new URL(logo).toString()
  } catch {
    return undefined
  }
}

function abbreviate(name: string): string {
  const words = name
    .split(/[^A-Za-zÀ-ÿ0-9]+/)
    .filter((word) => word.length > 0 && !abbreviatedWords.has(word.toLocaleLowerCase('pt-BR')))
  const source = words.length > 0 ? words : name.split(/\s+/).filter(Boolean)

  if (source.length >= 2) {
    return `${source[0]?.[0] ?? ''}${source[1]?.[0] ?? ''}`.toLocaleUpperCase('pt-BR')
  }

  return (source[0] ?? 'FC').slice(0, 3).toLocaleUpperCase('pt-BR')
}

function fictionalOddsFor(id: string): MatchOdds {
  let hash = 0

  for (let index = 0; index < id.length; index += 1) {
    hash = (hash * 31 + id.charCodeAt(index)) >>> 0
  }

  return fictionalOdds[hash % fictionalOdds.length] ?? fictionalOdds[0]
}
