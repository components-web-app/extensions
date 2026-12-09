import { formatMoney } from '../utils/money'
import { displayState, formatShortDate, orderStateLabel } from '../utils/order'

export type BadgeTone = 'neutral' | 'accent' | 'success' | 'warning' | 'danger'

const STATE_TONES: Record<string, BadgeTone> = {
  awaiting_payment: 'warning',
  paid: 'success',
  cancelled: 'neutral',
  refunded: 'danger',
  partly_refunded: 'warning',
}

export const ORDER_STATES = ['awaiting_payment', 'paid', 'cancelled', 'refunded']

export function orderStateTone(state: string | undefined): BadgeTone {
  return (state && STATE_TONES[state]) || 'neutral'
}

export { displayState, orderStateLabel }

export function money(minor: unknown, currency: unknown, locale: string): string | undefined {
  return typeof minor === 'number' ? formatMoney(minor, typeof currency === 'string' && currency ? currency : 'GBP', locale) : undefined
}

export function shortDate(value: unknown, locale: string): string | undefined {
  return (typeof value === 'string' && formatShortDate(value, locale)) || undefined
}

export function words(value: unknown): string | undefined {
  if (typeof value !== 'string' || !value) {
    return undefined
  }
  const text = value.replace(/_/g, ' ')
  return text.charAt(0).toUpperCase() + text.slice(1)
}

export function fullName(address: { firstName?: string | null, lastName?: string | null } | null | undefined): string {
  return [address?.firstName, address?.lastName].filter(Boolean).join(' ')
}

export function currencySymbol(currency: unknown, locale: string): string | undefined {
  if (typeof currency !== 'string' || !currency) {
    return undefined
  }
  try {
    return new Intl.NumberFormat(locale, { style: 'currency', currency }).formatToParts(0).find(part => part.type === 'currency')?.value
  }
  catch {
    return currency
  }
}
