const STATE_LABELS: Record<string, string> = {
  awaiting_payment: 'Awaiting payment',
  paid: 'Paid',
  cancelled: 'Cancelled',
  refunded: 'Refunded',
  partly_refunded: 'Partly refunded',
}

export function displayState(order: object): string {
  const { state, refundedTotal } = order as { state?: string, refundedTotal?: number }
  return state === 'paid' && refundedTotal ? 'partly_refunded' : state ?? ''
}

export function orderStateLabel(state: string): string {
  const words = state.replace(/_/g, ' ')
  return STATE_LABELS[state] ?? words.charAt(0).toUpperCase() + words.slice(1)
}

export function formatDate(value: string | null | undefined, locale: string): string {
  const date = value ? new Date(value) : null
  if (!date || Number.isNaN(date.getTime())) {
    return ''
  }
  return new Intl.DateTimeFormat(locale, { dateStyle: 'long' }).format(date)
}

export function formatShortDate(value: string | null | undefined, locale: string): string {
  const date = value ? new Date(value) : null
  if (!date || Number.isNaN(date.getTime())) {
    return ''
  }
  return new Intl.DateTimeFormat(locale, { day: '2-digit', month: '2-digit', year: 'numeric' }).format(date)
}

export function formatDateTime(value: string | null | undefined, locale: string): string {
  const date = value ? new Date(value) : null
  return date && !Number.isNaN(date.getTime()) ? new Intl.DateTimeFormat(locale, { dateStyle: 'medium', timeStyle: 'short' }).format(date) : ''
}

export function paymentDescription(payment: { methodName?: string | null, cardType?: string | null, lastFourDigits?: string | null }): string {
  return [...new Set([payment.methodName, cardDescription(payment)].filter(Boolean))].join(', ')
}

export function pageNumber(iri: string | null | undefined): number | null {
  const match = iri ? /[?&]page=(\d+)/.exec(iri) : null
  return match ? Number(match[1]) : null
}

export function cardDescription(payment: { cardType?: string | null, lastFourDigits?: string | null } | null | undefined): string | null {
  if (!payment?.cardType && !payment?.lastFourDigits) {
    return null
  }
  return [payment.cardType, payment.lastFourDigits ? `ending ${payment.lastFourDigits}` : null].filter(Boolean).join(' ')
}
