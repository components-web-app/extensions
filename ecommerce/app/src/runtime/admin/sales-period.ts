export type PeriodKind = 'month' | 'quarter' | 'year' | 'custom'

export interface Period {
  kind: PeriodKind
  from: string
  to: string
}

type Query = Record<string, unknown>

export const PERIOD_KEYS = ['period', 'month', 'quarter', 'year', 'from', 'to']

const DAY = 86_400_000

function pad(value: number) {
  return String(value).padStart(2, '0')
}

function day(date: Date) {
  return `${date.getUTCFullYear()}-${pad(date.getUTCMonth() + 1)}-${pad(date.getUTCDate())}`
}

function parse(value: string) {
  const [year, month, date] = value.split('-').map(Number)
  return new Date(Date.UTC(year!, month! - 1, date ?? 1))
}

function months(year: number, month: number, count: number, kind: PeriodKind): Period {
  return { kind, from: day(new Date(Date.UTC(year, month, 1))), to: day(new Date(Date.UTC(year, month + count, 0))) }
}

function text(value: unknown) {
  return typeof value === 'string' ? value : undefined
}

function isDay(value: string | undefined): value is string {
  return !!value && /^\d{4}-\d{2}-\d{2}$/.test(value) && day(parse(value)) === value
}

function today(now: Date) {
  return new Date(Date.UTC(now.getFullYear(), now.getMonth(), now.getDate()))
}

export function periodAround(kind: PeriodKind, date: string, to?: string): Period {
  const at = parse(date)
  const year = at.getUTCFullYear()
  const month = at.getUTCMonth()
  if (kind === 'quarter') {
    return months(year, month - (month % 3), 3, kind)
  }
  if (kind === 'year') {
    return months(year, 0, 12, kind)
  }
  if (kind === 'custom') {
    return { kind, from: date, to: to ?? date }
  }
  return months(year, month, 1, kind)
}

export function periodFromQuery(query: Query, now: Date): Period {
  const kind = text(query.period)
  if (kind === 'quarter') {
    const match = text(query.quarter)?.match(/^(\d{4})-Q([1-4])$/)
    if (match) {
      return months(Number(match[1]), (Number(match[2]) - 1) * 3, 3, 'quarter')
    }
  }
  if (kind === 'year') {
    const year = text(query.year)
    if (year && /^\d{4}$/.test(year)) {
      return months(Number(year), 0, 12, 'year')
    }
  }
  if (kind === 'custom') {
    const from = text(query.from)
    const to = text(query.to)
    if (isDay(from) && isDay(to) && from <= to) {
      return { kind: 'custom', from, to }
    }
  }
  const month = text(query.month)
  if (month && /^\d{4}-(0[1-9]|1[0-2])$/.test(month)) {
    return periodAround('month', `${month}-01`)
  }
  return months(now.getFullYear(), now.getMonth() - 1, 1, 'month')
}

export function periodQuery(period: Period): Record<string, string> {
  const year = period.from.slice(0, 4)
  switch (period.kind) {
    case 'quarter':
      return { period: 'quarter', quarter: `${year}-Q${Math.floor(parse(period.from).getUTCMonth() / 3) + 1}` }
    case 'year':
      return { period: 'year', year }
    case 'custom':
      return { period: 'custom', from: period.from, to: period.to }
    default:
      return { month: period.from.slice(0, 7) }
  }
}

export function reportQuery(period: Period): string {
  return period.kind === 'month' ? `month=${period.from.slice(0, 7)}` : `from=${period.from}&to=${period.to}`
}

export function fileSuffix(period: Period): string {
  switch (period.kind) {
    case 'month':
      return period.from.slice(0, 7)
    case 'custom':
      return `${period.from}-to-${period.to}`
    default:
      return periodQuery(period)[period.kind]!
  }
}

export function shiftPeriod(period: Period, step: -1 | 1): Period {
  if (period.kind === 'custom') {
    const length = (parse(period.to).getTime() - parse(period.from).getTime()) / DAY + 1
    return { kind: 'custom', from: day(new Date(parse(period.from).getTime() + step * length * DAY)), to: day(new Date(parse(period.to).getTime() + step * length * DAY)) }
  }
  const from = parse(period.from)
  const count = { month: 1, quarter: 3, year: 12 }[period.kind]
  return months(from.getUTCFullYear(), from.getUTCMonth() + step * count, count, period.kind)
}

export function isFuture(period: Period, now: Date): boolean {
  return parse(period.from) > today(now)
}

export function periodLabel(period: Period, locale: string): string {
  const from = parse(period.from)
  switch (period.kind) {
    case 'month':
      return from.toLocaleDateString(locale, { month: 'long', year: 'numeric', timeZone: 'UTC' })
    case 'quarter':
      return `Q${Math.floor(from.getUTCMonth() / 3) + 1} ${from.getUTCFullYear()}`
    case 'year':
      return String(from.getUTCFullYear())
    default: {
      const format = new Intl.DateTimeFormat(locale, { day: 'numeric', month: 'short', year: 'numeric', timeZone: 'UTC' })
      return `${format.format(from)} – ${format.format(parse(period.to))}`
    }
  }
}

export function pointLabel(point: string, locale: string): string {
  const date = parse(point)
  return point.length > 7
    ? date.toLocaleDateString(locale, { day: 'numeric', month: 'short', timeZone: 'UTC' })
    : date.toLocaleDateString(locale, { month: 'short', year: 'numeric', timeZone: 'UTC' })
}
