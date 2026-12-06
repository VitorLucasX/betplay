const creditFormat = new Intl.NumberFormat('pt-BR', {
  minimumFractionDigits: 2,
  maximumFractionDigits: 2,
})

const oddFormat = new Intl.NumberFormat('pt-BR', {
  minimumFractionDigits: 2,
  maximumFractionDigits: 2,
})

const timeFormat = new Intl.DateTimeFormat('pt-BR', {
  hour: '2-digit',
  minute: '2-digit',
  timeZone: 'America/Sao_Paulo',
})

const dayNumberFormat = new Intl.DateTimeFormat('pt-BR', {
  day: '2-digit',
  month: '2-digit',
  timeZone: 'America/Sao_Paulo',
})

const dayFormat = new Intl.DateTimeFormat('pt-BR', {
  weekday: 'short',
  day: '2-digit',
  month: 'short',
  timeZone: 'America/Sao_Paulo',
})

const dateTimeFormat = new Intl.DateTimeFormat('pt-BR', {
  day: '2-digit',
  month: 'short',
  hour: '2-digit',
  minute: '2-digit',
  timeZone: 'America/Sao_Paulo',
})

const dayKeyFormat = new Intl.DateTimeFormat('en-CA', {
  year: 'numeric',
  month: '2-digit',
  day: '2-digit',
  timeZone: 'America/Sao_Paulo',
})

export function roundCredits(value: number): number {
  return Math.round((value + Number.EPSILON) * 100) / 100
}

export function formatCredits(value: number): string {
  return creditFormat.format(value)
}

export function formatDecimal(value: string): string {
  const match = /^(\d+)\.(\d{2})$/.exec(value)
  if (!match) return value
  const whole = match[1].replace(/\B(?=(\d{3})+(?!\d))/g, '.')
  return `${whole},${match[2]}`
}

export function formatOdd(value: number): string {
  return oddFormat.format(value)
}

export function formatKickoffDay(iso: string): string {
  return dayNumberFormat.format(new Date(iso))
}

export function formatKickoffClock(iso: string): string {
  return timeFormat.format(new Date(iso))
}

export function formatKickoff(iso: string, now = new Date()): string {
  const date = new Date(iso)
  const time = timeFormat.format(date)

  if (dayKeyFormat.format(date) === dayKeyFormat.format(now)) {
    return `Hoje, ${time}`
  }

  return `${dayFormat.format(date)} · ${time}`
}

export function formatDateTime(iso: string): string {
  return dateTimeFormat.format(new Date(iso))
}

export function saoPauloDateKey(now = new Date()): string {
  return dayKeyFormat.format(now)
}

const dayLabelFormat = new Intl.DateTimeFormat('pt-BR', {
  day: '2-digit',
  month: '2-digit',
  year: 'numeric',
  timeZone: 'America/Sao_Paulo',
})

export function formatSaoPauloDay(now = new Date()): string {
  return dayLabelFormat.format(now)
}

export function formatSaoPauloWindow(daysAhead: number, now = new Date()): string {
  const start = saoPauloDateKey(now)
  const end = addCalendarDays(start, daysAhead)
  return `${formatCalendarKey(start)} a ${formatCalendarKey(end)}`
}

function addCalendarDays(key: string, days: number): string {
  const [year, month, day] = key.split('-').map(Number)
  const date = new Date(Date.UTC(year, (month ?? 1) - 1, (day ?? 1) + days))
  const nextYear = date.getUTCFullYear()
  const nextMonth = String(date.getUTCMonth() + 1).padStart(2, '0')
  const nextDay = String(date.getUTCDate()).padStart(2, '0')
  return `${nextYear}-${nextMonth}-${nextDay}`
}

function formatCalendarKey(key: string): string {
  const [year, month, day] = key.split('-')
  return `${day}/${month}/${year}`
}

export function isSameSaoPauloDay(iso: string, now = new Date()): boolean {
  const date = new Date(iso)
  if (Number.isNaN(date.getTime())) return false
  return dayKeyFormat.format(date) === dayKeyFormat.format(now)
}

export function parseCredits(value: string): number | null {
  const trimmed = value.trim()
  if (!trimmed) return null
  if (!/^\d+([.,]\d{1,2})?$/.test(trimmed)) return Number.NaN
  return Number(trimmed.replace(',', '.'))
}
