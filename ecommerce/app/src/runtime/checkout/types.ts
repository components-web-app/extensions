export interface BillingAddress {
  firstName: string
  lastName: string
  address1: string
  address2?: string | null
  city: string
  postalCode?: string | null
  country: string
  state?: string | null
}

export type BillingField = keyof BillingAddress

export interface OrderLine {
  sku: string
  title: string
  format: string
  unitPrice: number
  quantity: number
  subtotal: number
  discount: number
  total: number
  componentSkus?: string[]
  position?: number
  refundedAmount?: number
}

export interface OrderRefund {
  number: number
  amount: number
  reason?: string | null
  refundedAt: string
}

export interface OrderPayment {
  status: 'new' | 'pending' | 'challenge' | 'succeeded' | 'failed' | 'refunded' | 'abandoned' | string
  kind?: PaymentMethodKind
  methodName?: string | null
  label?: string | null
  instructions?: string | null
  statusDetail?: string | null
  amount: number
  currency: string
  cardType?: string | null
  lastFourDigits?: string | null
  requestedAt?: string | null
  refundedAt?: string | null
}

export interface OrderResource {
  '@id': string
  number: string
  state: 'awaiting_payment' | 'paid' | 'cancelled' | 'refunded' | string
  email: string
  currency: string
  subtotal: number
  discount: number
  postage?: number
  total: number
  couponCode?: string | null
  billingAddress?: BillingAddress
  notes?: string | null
  lines: OrderLine[]
  payments: OrderPayment[]
  refunds?: OrderRefund[]
  refundedTotal?: number
  createdAt?: string
  paidAt?: string | null
  immediateAccessConsentRequired?: boolean
  immediateAccessConsentAt?: string | null
  termsAcceptanceRequired?: boolean
  termsAcceptedAt?: string | null
}

export interface PaymentAgreements {
  immediateAccessConsent?: boolean
  termsAccepted?: boolean
}

export type PaymentMethodKind = 'card' | 'paypal' | 'apple_pay' | 'google_pay' | 'offline' | string

export interface PaymentMethodResource {
  '@id'?: string
  code: string
  name: string
  description?: string | null
  gatewayFactory: string
  kind: PaymentMethodKind
  publicConfig: Record<string, unknown>
}

export interface PreparedPayment {
  method: string
  clientData?: Record<string, unknown>
}

export interface StartPayment extends PaymentAgreements {
  method: string
  payload?: Record<string, unknown>
  browser?: BrowserData | null
}

export interface PaymentAction {
  type: 'redirect' | 'challenge' | 'client' | string
  url?: string | null
  fields?: Record<string, string>
  data?: Record<string, unknown>
}

export interface PaymentOutcome {
  paymentId: string
  status: 'succeeded' | 'failed' | 'challenge' | 'pending' | string
  statusDetail?: string | null
  action?: PaymentAction | null
}

export interface BrowserData {
  javascriptEnabled: boolean
  javaEnabled: boolean
  language: string
  colorDepth: number
  screenHeight: number
  screenWidth: number
  timezoneOffset: number
  userAgent: string
}
