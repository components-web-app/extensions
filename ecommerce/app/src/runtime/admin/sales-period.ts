import type { CwaPeriod, useCwaPeriods } from '#imports'

type Query = Record<string, unknown>
type Periods = ReturnType<typeof useCwaPeriods>

export const PERIOD_KEYS = ['period', 'month', 'quarter', 'year', 'from', 'to']

function text(value: unknown) {
  return typeof value === 'string' ? value : ''
}

function isDay(value: string) {
  const date = /^[1-9]\d{3}-\d{2}-\d{2}$/.test(value) ? new Date(`${value}T00:00:00Z`) : undefined
  return !!date && !Number.isNaN(date.getTime()) && date.toISOString().startsWith(value)
}

function quarterOf(period: CwaPeriod) {
  return `${period.from.slice(0, 4)}-Q${Math.ceil(Number(period.from.slice(5, 7)) / 3)}`
}

function chosenPeriod(query: Query, periods: Periods): CwaPeriod | undefined {
  const from = text(query.from)
  const to = text(query.to)
  switch (query.period) {
    case 'day':
    case 'week':
      return isDay(from) ? periods.around(query.period, from) : undefined
    case 'quarter': {
      const [, year, quarter] = /^([1-9]\d{3})-Q([1-4])$/.exec(text(query.quarter)) ?? []
      return year ? periods.around('quarter', `${year}-${String(Number(quarter) * 3).padStart(2, '0')}-01`) : undefined
    }
    case 'year':
      return isDay(`${text(query.year)}-01-01`) ? periods.around('year', `${text(query.year)}-01-01`) : undefined
    case 'custom':
      return isDay(from) && isDay(to) && from <= to ? { unit: 'custom', from, to } : undefined
    default:
      return isDay(`${text(query.month)}-01`) ? periods.around('month', `${text(query.month)}-01`) : undefined
  }
}

export function periodFromQuery(query: Query, periods: Periods): CwaPeriod {
  return chosenPeriod(query, periods) ?? periods.previous(periods.around('month'))
}

export function periodQuery(period: CwaPeriod): Record<string, string> {
  switch (period.unit) {
    case 'month':
      return { month: period.from.slice(0, 7) }
    case 'quarter':
      return { period: 'quarter', quarter: quarterOf(period) }
    case 'year':
      return { period: 'year', year: period.from.slice(0, 4) }
    case 'custom':
      return { period: 'custom', from: period.from, to: period.to }
    default:
      return { period: period.unit, from: period.from }
  }
}

export function reportQuery(period: CwaPeriod): string {
  return period.unit === 'month' ? `month=${period.from.slice(0, 7)}` : `from=${period.from}&to=${period.to}`
}

export function fileSuffix(period: CwaPeriod): string {
  switch (period.unit) {
    case 'day':
      return period.from
    case 'month':
      return period.from.slice(0, 7)
    case 'quarter':
      return quarterOf(period)
    case 'year':
      return period.from.slice(0, 4)
    default:
      return `${period.from}-to-${period.to}`
  }
}

export function pointLabel(point: string, locale: string): string {
  const day = point.length > 7
  return new Date(`${day ? point : `${point}-01`}T00:00:00Z`)
    .toLocaleDateString(locale, { ...(day ? { day: 'numeric' } : { year: 'numeric' }), month: 'short', timeZone: 'UTC' })
}
