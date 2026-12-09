import { decimalAmount, type OrderResource, type PaymentMethodResource } from '@cwa/nuxt-ecommerce/runtime'

export const APPLE_PAY_VERSION = 3
export const DEFAULT_APPLE_PAY_NETWORKS = ['visa', 'masterCard', 'amex', 'maestro']
const OPAYO_ONLY_FIELDS = ['status', 'statusDetail', 'sessionValidationToken']

export interface ApplePaySessionInstance {
  begin(): void
  abort(): void
  completeMerchantValidation(session: unknown): void
  completePayment(status: number): void
  onvalidatemerchant: ((event: { validationURL: string }) => unknown) | null
  onpaymentauthorized: ((event: { payment: { token: ApplePayToken } }) => unknown) | null
  oncancel: (() => unknown) | null
}

export interface ApplePaySessionClass {
  new (version: number, request: Record<string, unknown>): ApplePaySessionInstance
  canMakePayments(): boolean
  STATUS_SUCCESS: number
  STATUS_FAILURE: number
}

export interface ApplePayToken {
  paymentData: unknown
  paymentMethod?: { displayName?: string, network?: string, type?: string }
  transactionIdentifier?: string
}

export function applePaySession(win: Window = window): ApplePaySessionClass | undefined {
  return (win as unknown as { ApplePaySession?: ApplePaySessionClass }).ApplePaySession
}

export function applePayAvailable(): boolean {
  try {
    return applePaySession()?.canMakePayments() === true
  }
  catch {
    return false
  }
}

export function applePayRequest(order: OrderResource, method: PaymentMethodResource, merchantName: string): Record<string, unknown> {
  const config = method.publicConfig ?? {}
  const networks = Array.isArray(config.supportedNetworks) && config.supportedNetworks.length ? config.supportedNetworks : DEFAULT_APPLE_PAY_NETWORKS
  return {
    countryCode: typeof config.countryCode === 'string' && config.countryCode ? config.countryCode : 'GB',
    currencyCode: order.currency,
    supportedNetworks: networks,
    merchantCapabilities: ['supports3DS'],
    total: { label: merchantName || method.name, amount: decimalAmount(order.total, order.currency), type: 'final' },
  }
}

export function merchantSession(clientData: Record<string, unknown>): Record<string, unknown> | null {
  const session = clientData.applePaySession
  if (typeof session !== 'object' || session === null) {
    return null
  }
  return Object.fromEntries(Object.entries(session).filter(([key]) => !OPAYO_ONLY_FIELDS.includes(key)))
}

export function applePayPayload(token: ApplePayToken, clientData: Record<string, unknown>): Record<string, unknown> {
  const session = clientData.applePaySession as Record<string, unknown> | undefined
  return {
    merchantSessionKey: clientData.merchantSessionKey,
    paymentData: token.paymentData,
    ...(token.paymentMethod?.displayName ? { displayName: token.paymentMethod.displayName } : {}),
    ...(typeof session?.sessionValidationToken === 'string' ? { sessionValidationToken: session.sessionValidationToken } : {}),
  }
}
