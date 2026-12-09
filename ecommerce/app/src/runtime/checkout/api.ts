import type { ApiRequest } from '../basket/types'
import { normaliseBillingAddress } from './billing'
import type { BillingAddress, BrowserData, OrderResource, PaymentMethodResource, PaymentOutcome, PreparedPayment, StartPayment } from './types'

export function newIdempotencyKey(): string {
  return crypto.randomUUID()
}

export function orderIdOf(iri: string): string {
  return iri.split('/').filter(Boolean).pop() ?? ''
}

export function isOrderId(id: string): boolean {
  return /^[A-Za-z0-9-]{1,64}$/.test(id)
}

export function isUuid(id: string): boolean {
  return /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i.test(id)
}

export function isHttpsUrl(url: string): boolean {
  try {
    return new URL(url).protocol === 'https:'
  }
  catch {
    return false
  }
}

export function browserData(win: Window = window, now: Date = new Date()): BrowserData {
  const { navigator, screen } = win
  return {
    javascriptEnabled: true,
    javaEnabled: typeof navigator.javaEnabled === 'function' ? navigator.javaEnabled() : false,
    language: navigator.language || 'en',
    colorDepth: screen.colorDepth,
    screenHeight: screen.height,
    screenWidth: screen.width,
    timezoneOffset: now.getTimezoneOffset(),
    userAgent: navigator.userAgent,
  }
}

export function createCheckoutApi(request: ApiRequest, newKey: () => string = newIdempotencyKey) {
  return {
    placeOrder(billingAddress: BillingAddress, notes = '') {
      const trimmed = notes.trim()
      return request<OrderResource>('/checkout', {
        method: 'POST',
        body: { billingAddress: normaliseBillingAddress(billingAddress), ...(trimmed ? { notes: trimmed } : {}) },
        headers: { 'idempotency-key': newKey() },
      })
    },
    async paymentMethods(): Promise<PaymentMethodResource[]> {
      const methods = await request<{ member?: PaymentMethodResource[] }>('/payment_methods')
      return methods.member ?? []
    },
    async preparePayment(orderIri: string, method: string, extra: Record<string, unknown> = {}): Promise<Record<string, unknown>> {
      const prepared = await request<PreparedPayment>(`${orderIri}/payments/prepare`, { method: 'POST', body: { ...extra, method } })
      return prepared.clientData ?? {}
    },
    startPayment(orderIri: string, { method, payload = {}, browser = null, immediateAccessConsent = false, termsAccepted = false }: StartPayment) {
      return request<PaymentOutcome>(`${orderIri}/payments`, {
        method: 'POST',
        body: { method, payload, browser, immediateAccessConsent, termsAccepted },
        headers: { 'idempotency-key': newKey() },
      })
    },
    order(iri: string) {
      return request<OrderResource>(iri)
    },
    orderById(id: string) {
      return request<OrderResource>(`/orders/${encodeURIComponent(id)}`)
    },
    async lastBillingAddress(): Promise<BillingAddress | null> {
      const orders = await request<{ member?: OrderResource[] }>('/orders?mine=true')
      return orders.member?.find(order => order.billingAddress)?.billingAddress ?? null
    },
  }
}

export type CheckoutApi = ReturnType<typeof createCheckoutApi>
