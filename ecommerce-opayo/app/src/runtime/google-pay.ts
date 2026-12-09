import { decimalAmount, loadScript, type OrderResource, type PaymentMethodResource } from '@cwa/nuxt-ecommerce/runtime'

export const GOOGLE_PAY_SCRIPT = 'https://pay.google.com/gp/p/js/pay.js'
export const OPAYO_GOOGLE_PAY_GATEWAY = 'opayoelavon'
export const DEFAULT_GOOGLE_PAY_NETWORKS = ['AMEX', 'MASTERCARD', 'VISA']
const AUTH_METHODS = ['PAN_ONLY', 'CRYPTOGRAM_3DS']

export type GooglePayEnvironment = 'TEST' | 'PRODUCTION'

export interface GooglePaymentData {
  paymentMethodData?: { tokenizationData?: { token?: string } }
}

export interface GooglePaymentsClient {
  isReadyToPay(request: Record<string, unknown>): Promise<{ result?: boolean }>
  createButton(options: { onClick: () => void, buttonType?: string, buttonColor?: string, buttonSizeMode?: string, buttonLocale?: string }): HTMLElement
  loadPaymentData(request: Record<string, unknown>): Promise<GooglePaymentData>
}

interface GoogleApi {
  payments?: { api?: { PaymentsClient?: new (options: { environment: GooglePayEnvironment }) => GooglePaymentsClient } }
}

const clients = new Map<GooglePayEnvironment, Promise<GooglePaymentsClient>>()

export function resetGooglePay() {
  clients.clear()
}

export function googlePayEnvironment(method: PaymentMethodResource): GooglePayEnvironment {
  return method.publicConfig?.environment === 'PRODUCTION' ? 'PRODUCTION' : 'TEST'
}

export function googlePayClient(environment: GooglePayEnvironment): Promise<GooglePaymentsClient> {
  let client = clients.get(environment)
  if (!client) {
    client = loadScript(GOOGLE_PAY_SCRIPT, 'Google Pay could not be loaded.').then(() => {
      const PaymentsClient = (window as unknown as { google?: GoogleApi }).google?.payments?.api?.PaymentsClient
      if (typeof PaymentsClient !== 'function') {
        throw new Error('Google Pay could not be loaded.')
      }
      return new PaymentsClient({ environment })
    })
    client.catch(() => clients.delete(environment))
    clients.set(environment, client)
  }
  return client
}

function baseCardMethod(method: PaymentMethodResource) {
  const networks = method.publicConfig?.allowedCardNetworks
  return {
    type: 'CARD',
    parameters: {
      allowedAuthMethods: AUTH_METHODS,
      allowedCardNetworks: Array.isArray(networks) && networks.length ? networks : DEFAULT_GOOGLE_PAY_NETWORKS,
    },
  }
}

function gatewayMerchantId(method: PaymentMethodResource): string {
  const id = method.publicConfig?.gatewayMerchantId
  return typeof id === 'string' ? id : ''
}

export async function googlePayAvailable(method: PaymentMethodResource): Promise<boolean> {
  if (!gatewayMerchantId(method)) {
    return false
  }
  try {
    const client = await googlePayClient(googlePayEnvironment(method))
    const ready = await client.isReadyToPay({ apiVersion: 2, apiVersionMinor: 0, allowedPaymentMethods: [baseCardMethod(method)] })
    return ready.result === true
  }
  catch {
    return false
  }
}

export function googlePaymentDataRequest(order: OrderResource, method: PaymentMethodResource, merchantName: string): Record<string, unknown> {
  const config = method.publicConfig ?? {}
  return {
    apiVersion: 2,
    apiVersionMinor: 0,
    allowedPaymentMethods: [{
      ...baseCardMethod(method),
      tokenizationSpecification: { type: 'PAYMENT_GATEWAY', parameters: { gateway: OPAYO_GOOGLE_PAY_GATEWAY, gatewayMerchantId: gatewayMerchantId(method) } },
    }],
    transactionInfo: {
      totalPriceStatus: 'FINAL',
      totalPrice: decimalAmount(order.total, order.currency),
      currencyCode: order.currency,
      countryCode: typeof config.countryCode === 'string' && config.countryCode ? config.countryCode : 'GB',
    },
    merchantInfo: {
      merchantName: merchantName || method.name,
      ...(typeof config.merchantId === 'string' && config.merchantId ? { merchantId: config.merchantId } : {}),
    },
  }
}

export function googlePayPayload(data: GooglePaymentData, clientData: Record<string, unknown>): Record<string, unknown> | null {
  const token = data.paymentMethodData?.tokenizationData?.token
  return typeof token === 'string' && token ? { merchantSessionKey: clientData.merchantSessionKey, token } : null
}
