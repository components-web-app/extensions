import type { BillingAddress, OrderLine } from '../checkout/types'

export interface Collection<T> {
  member?: T[]
  view?: { '@id'?: string, first?: string, last?: string, previous?: string, next?: string }
  totalItems?: number
}

export interface CustomerAddressResource extends BillingAddress {
  '@id': string
  'default': boolean
}

export interface DownloadResource {
  '@id': string
  order: string
  orderNumber: string
  sku: string
  title: string
  format: string
  grantedAt: string
  downloadCount: number
  lastDownloadedAt?: string | null
}

export interface DownloadLink {
  url: string
  expiresAt: string
}

export interface ReceiptResource {
  number: string
  state: string
  paidAt?: string | null
  refundedAt?: string | null
  seller: { name?: string | null, address: string[], vatNumber?: string | null }
  vatWording?: string | null
  email?: string | null
  billingAddress: Partial<BillingAddress>
  lines: OrderLine[]
  currency: string
  subtotal: number
  discount: number
  postage?: number
  total: number
  couponCode?: string | null
  payment?: { cardType?: string | null, lastFourDigits?: string | null } | null
  pdfUrl?: string | null
  refunds?: { number: string, refundedAt: string, amount: number, postage?: number, reason?: string | null, pdfUrl?: string | null }[]
}
