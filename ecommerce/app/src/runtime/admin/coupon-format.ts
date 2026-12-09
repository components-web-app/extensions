import { money, shortDate, type BadgeTone } from './format'

export interface AdminCoupon {
  '@id'?: string
  'code'?: string
  'type'?: 'percentage' | 'fixed' | string
  'value'?: number
  'minimumSubtotal'?: number
  'variants'?: string[]
  'usageLimit'?: number | null
  'usageLimitPerCustomer'?: number | null
  'startsAt'?: string | null
  'endsAt'?: string | null
}

export function couponDiscount(coupon: AdminCoupon, currency: string, locale: string): string {
  return coupon.type === 'fixed' ? `${money(coupon.value, currency, locale) ?? ''} off` : `${coupon.value ?? 0}% off`
}

export function couponWindow(coupon: AdminCoupon, locale: string): string {
  const from = shortDate(coupon.startsAt, locale)
  const until = shortDate(coupon.endsAt, locale)
  if (from && until) {
    return `${from} to ${until}`
  }
  if (from) {
    return `From ${from}`
  }
  return until ? `Until ${until}` : 'Always'
}

export function couponStatus(coupon: AdminCoupon, now: Date): { label: string, tone: BadgeTone, ended: boolean } {
  if (coupon.endsAt && new Date(coupon.endsAt).getTime() <= now.getTime()) {
    return { label: 'Ended', tone: 'neutral', ended: true }
  }
  if (coupon.startsAt && new Date(coupon.startsAt).getTime() > now.getTime()) {
    return { label: 'Scheduled', tone: 'warning', ended: false }
  }
  return { label: 'Live', tone: 'success', ended: false }
}
