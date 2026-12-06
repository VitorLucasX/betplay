import type { ApiCompetition, ApiFixture, ApiFixtureSide, ApiPrematchOdds } from '../services/api.ts'
import type { Competition, LivePhase, MarketState, Match, MatchOdds, Team } from '../types/index.ts'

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

const MAX_LIVE_MATCHES = 4

export function boardFromApi(catalog: ApiCompetition[], fixtures: ApiFixture[]): {
  matches: Match[]
  competitions: Competition[]
  highlights: Match[]
  liveMatches: Match[]
  liveCompetitions: Competition[]
  namedCompetitions: Competition[]
} {
  const allowedIds = new Set(catalog.map((item) => String(item.id)))
  const allowedSource = fixtures.filter((fixture) => {
    if (!isBoardFixture(fixture)) return false
    if (allowedIds.size === 0) return true
    return allowedIds.has(String(fixture.competition.id))
  })
  const foreignSource = fixtures.filter((fixture) => {
    if (fixture.status !== 'live' || !isBoardFixture(fixture)) return false
    if (allowedIds.size === 0) return false
    return !allowedIds.has(String(fixture.competition.id))
  })
  const matches = allowedSource.map((fixture) => toMatch(fixture))
  const foreign = foreignSource.map((fixture) => toMatch(fixture))
  matches.sort(compareMatches)
  foreign.sort(compareMatches)
  const ourLive = matches.filter((match) => match.status === 'live')
  const liveMatches = ourLive.length > 0 ? ourLive : foreign
  const highlights = ourLive.length > 0 ? ourLive : foreign.slice(0, MAX_LIVE_MATCHES)
  const competitions = catalog.length > 0
    ? catalogCompetitions(catalog)
    : competitionsFromFixtures(allowedSource)
  const liveSource = ourLive.length > 0
    ? allowedSource.filter((fixture) => fixture.status === 'live')
    : foreignSource
  const liveCompetitions = competitionsFromFixtures(liveSource)
  const namedCompetitions = mergeCompetitions(
    competitions,
    competitionsFromFixtures([...allowedSource, ...foreignSource]),
  )

  disambiguate(competitions)
  disambiguate(liveCompetitions)
  disambiguate(namedCompetitions)
  return { matches, competitions, highlights, liveMatches, liveCompetitions, namedCompetitions }
}

function catalogCompetitions(catalog: ApiCompetition[]): Competition[] {
  return catalog.map((item) => ({
    id: String(item.id),
    name: item.name,
    region: item.country || 'Internacional',
  }))
}

function mergeCompetitions(base: Competition[], extra: Competition[]): Competition[] {
  const merged = base.map((competition) => ({ ...competition }))
  const seen = new Set(merged.map((competition) => competition.id))

  for (const competition of extra) {
    if (seen.has(competition.id)) continue
    seen.add(competition.id)
    merged.push(competition)
  }

  return merged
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

function isBoardFixture(fixture: ApiFixture): boolean {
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

function isLivePhase(phase: LivePhase | null | undefined): phase is LivePhase {
  return phase === 'play' || phase === 'break' || phase === 'penalties' || phase === 'interrupted'
}

function toMatch(fixture: ApiFixture): Match {
  const presentation = presentOdds(fixture)
  const base = {
    id: String(fixture.id),
    competitionId: String(fixture.competition.id),
    homeTeam: toTeam(fixture.home),
    awayTeam: toTeam(fixture.away),
    kickoff: fixture.kickoff,
    odds: presentation.odds,
    market: presentation.market,
  }

  if (fixture.status === 'live') {
    return {
      ...base,
      status: 'live',
      score: fixture.score,
      ...(typeof fixture.minute === 'number' ? { minute: fixture.minute } : {}),
      ...(isLivePhase(fixture.phase) ? { phase: fixture.phase } : {}),
      ...(typeof fixture.clocked_at === 'string' && fixture.clocked_at !== '' ? { clockedAt: fixture.clocked_at } : {}),
    }
  }
  if (fixture.status === 'finished') return { ...base, status: 'finished', score: fixture.score }
  if (fixture.status === 'cancelled') return { ...base, status: 'cancelled' }
  return { ...base, status: 'upcoming' }
}

function presentOdds(fixture: ApiFixture): { odds: MatchOdds | null; market: MarketState } {
  const kickoff = new Date(fixture.kickoff).getTime()
  const started = Number.isFinite(kickoff) && kickoff <= Date.now()
  const closed = fixture.betting === 'closed'
    || fixture.status === 'live'
    || fixture.status === 'finished'
    || fixture.status === 'cancelled'
    || (fixture.status === 'scheduled' && started)

  if (closed) return { odds: null, market: 'closed' }

  const odds = parseOdds(fixture.odds)
  if (odds && (fixture.betting === 'open' || fixture.betting === undefined)) {
    return { odds, market: 'open' }
  }

  return { odds: null, market: 'unavailable' }
}

function parseOdds(odds: ApiPrematchOdds | null | undefined): MatchOdds | null {
  if (!odds) return null
  const home = Number(odds.home)
  const draw = Number(odds.draw)
  const away = Number(odds.away)
  if (![home, draw, away].every((price) => Number.isFinite(price) && price > 1)) return null

  return {
    home,
    draw,
    away,
    bookmaker: odds.bookmaker.name,
    updatedAt: odds.updated_at,
    market: odds.market,
    origin: 'prematch',
  }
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
